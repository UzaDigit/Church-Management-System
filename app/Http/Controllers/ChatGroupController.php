<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\MessageReport;
use App\Models\Notice;
use App\Models\Participant;
use App\Models\Setting;
use App\Models\User;
use App\Services\Chat;
use App\Support\Choices;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Groups, reports and the rules of the chat. An administrator does everything; a group leader only what says so, and only in their own group. */
class ChatGroupController extends Controller
{
    public function __construct(private Chat $chat) {}

    /** For administrators. It has no messages: only the ones people reported. */
    public function index(Request $request)
    {
        return [
            'groups' => Conversation::where('type', 'group')->withCount('users')->orderBy('name')->get()->map(fn ($c) => $c->only(['id', 'name', 'description', 'purpose', 'is_announcement_only', 'may_ask', 'shows_history'])
                + ['picture' => $c->picture(), 'members' => $c->users_count, 'archived' => $c->archived_at !== null, 'people' => Participant::where('conversation_id', $c->id)->get(['user_id', 'role'])->map->only(['user_id', 'role'])]),
            'reports' => MessageReport::openFor($request->user())->with(['user:id,name', 'about:id,name,status', 'reviewer:id,name', 'message:id,file_key,deleted_at,conversation_id', 'message.conversation:id,type'])->orderByRaw("case when status = 'open' then 0 else 1 end")->latest('id')->limit(100)->get()
                ->map(fn ($r) => $r->only(['id', 'reason', 'note', 'copy', 'status', 'action', 'message_id', 'about_id']) + ['by' => $r->user?->name, 'about' => $r->about?->name, 'reviewer' => $r->reviewer?->name, 'at' => $r->created_at->format('Y-m-d H:i'),
                    'file' => (bool) $r->message?->file_key, 'gone' => ! $r->message || $r->message->deleted_at !== null, 'group' => $r->message?->conversation?->type === 'group']),
            'setting' => Chat::setting(),
        ];
    }

    /** A new group (administrators), or changes. A group leader changes the picture, the description and who may write. */
    public function save(Request $request, ?Conversation $conversation = null)
    {
        $me = $request->user();
        $new = ! $conversation?->exists;
        $all = $me->isAdmin();
        abort_unless($all || (! $new && $this->chat->leads($me, $conversation)), 403);
        $new || abort_unless($conversation->type === 'group', 404);
        $data = $request->validate(($all ? [
            'name' => 'required|string|max:100', 'purpose' => ['required', Rule::in(Choices::open('groups', $conversation?->purpose))], 'shows_history' => 'required|boolean',
        ] : []) + ['description' => 'nullable|string|max:600', 'is_announcement_only' => 'required|boolean', 'may_ask' => 'required|boolean', 'image' => 'nullable|string|max:300000', 'no_image' => 'nullable|boolean']);
        $row = collect($data)->except(['image', 'no_image'])->all();
        if ($data['image'] ?? null) {
            $row += ['avatar' => Picture::jpeg($data['image']) ?? $this->refuse('image', __('This picture cannot be used. Choose another one.')), 'avatar_version' => now()->getTimestampMs()];
        } elseif ($data['no_image'] ?? false) {
            $row += ['avatar' => null, 'avatar_version' => null];
        }
        if ($new) {
            $conversation = Conversation::create($row + ['type' => 'group', 'created_by' => $me->id]);
            $this->chat->system($conversation, 'The group was created', 'Kikundi kimeanzishwa');
            AuditEntry::record('Created a chat group', $conversation->name);
        } else {
            $only = $conversation->is_announcement_only;
            $conversation->update($row);
            if ($only !== $conversation->is_announcement_only) {
                $conversation->is_announcement_only ? $this->chat->system($conversation, 'Only leaders write here now', 'Sasa viongozi pekee ndio wanaoandika hapa') : $this->chat->system($conversation, 'Everyone may write here now', 'Sasa kila mtu anaweza kuandika hapa');
            }
            $all && AuditEntry::record('Changed a chat group', $conversation->name);
        }
        $this->chat->refreshFor($conversation);

        return ['message' => __('Saved'), 'id' => $conversation->id];
    }

    public function archive(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->type === 'group', 404);
        $on = $request->validate(['on' => 'required|boolean'])['on'];
        $conversation->update(['archived_at' => $on ? now() : null]);
        AuditEntry::record($on ? 'Closed a chat group' : 'Opened a chat group again', $conversation->name);
        $this->chat->refreshFor($conversation);

        return ['message' => $on ? __('The group is closed. Its members can still read it.') : __('It is open again.')];
    }

    /** The group, its messages and their files. There is no way back. */
    public function destroy(Conversation $conversation)
    {
        abort_unless($conversation->type === 'group', 404);
        $people = $conversation->people();
        // A reported message must stay until somebody has looked at it.
        abort_if(MessageReport::where('status', 'open')->whereIn('message_id', ChatMessage::where('conversation_id', $conversation->id)->select('id'))->exists(), 409, __('A message of this group was reported. Look at the report first.'));
        Chat::dropFiles(ChatMessage::where('conversation_id', $conversation->id)->whereNotNull('file_key')->pluck('file_key'));
        $conversation->delete();
        AuditEntry::record('Deleted a chat group', $conversation->name);
        app(\App\Services\Realtime::class)->send($people, 'conversation', ['id' => $conversation->id]);

        return ['message' => __('The group was deleted.')];
    }

    // ---------------------------------------------------------------- members

    /** One or many. The screen has the filters: department, role, region, centre. */
    public function add(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->type === 'group', 404);
        $data = $request->validate(['ids' => 'required|array|min:1|max:2000', 'ids.*' => 'integer', 'leader' => 'nullable|boolean']);
        $new = $this->put($conversation, $data['ids'], ($data['leader'] ?? false) ? 'leader' : 'member');

        return ['message' => $new->count() === 1 ? __('One person was added.') : __(':n people were added.', ['n' => $new->count()])];
    }

    private function put(Conversation $c, array $ids, string $role = 'member')
    {
        $here = Participant::where('conversation_id', $c->id)->pluck('user_id');
        $new = User::active()->whereIn('id', $ids)->whereNotIn('id', $here)->get(['id', 'name']);
        if ($new->isEmpty()) {
            return $new;
        }
        $last = (int) $c->last_message_id;
        $row = fn ($u) => ['conversation_id' => $c->id, 'user_id' => $u->id, 'role' => $role, 'from_message_id' => $c->shows_history ? 0 : $last, 'last_read_message_id' => $last, 'last_delivered_message_id' => $last, 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        foreach ($new->chunk(500) as $some) {
            DB::table('conversation_participants')->insertOrIgnore($some->map($row)->values()->all());
        }
        DB::table('chat_requests')->where('conversation_id', $c->id)->whereIn('user_id', $new->pluck('id'))->delete();
        [$en, $sw] = $new->count() > 3 ? [$new->count().' people were added', 'Watu '.$new->count().' wameongezwa'] : [$new->pluck('name')->join(', ', ' and ').($new->count() > 1 ? ' were' : ' was').' added', $new->pluck('name')->join(', ', ' na ').($new->count() > 1 ? ' wameongezwa' : ' ameongezwa')];
        $this->chat->system($c, $en, $sw);
        $as = $role === 'leader' ? [' as a leader', ' kama kiongozi'] : ['', ''];
        Notice::send($new->pluck('id'), "You were added to the chat group {$c->name}{$as[0]}.", "Umeongezwa kwenye kikundi cha mazungumzo {$c->name}{$as[1]}.", 'chat', 'chat_group');
        $this->chat->refreshFor($c);

        return $new;
    }

    /** Administrators, and the leaders of the group, except another leader or an administrator. */
    private function member(Request $request, Conversation $c, User $user): Participant
    {
        abort_unless($c->type === 'group', 404);
        $me = $request->user();
        abort_unless($this->chat->leads($me, $c), 403);
        $p = Participant::where('conversation_id', $c->id)->where('user_id', $user->id)->firstOrFail();
        abort_if(! $me->isAdmin() && ($p->leads() || $user->isAdmin()), 403, __('Only an administrator can do this to a leader.'));

        return $p;
    }

    public function remove(Request $request, Conversation $conversation, User $member)
    {
        $this->member($request, $conversation, $member)->delete();
        $this->chat->system($conversation, "{$member->name} was removed", "{$member->name} ameondolewa");
        Notice::send($member->id, "You were removed from the chat group {$conversation->name}.", "Umeondolewa kwenye kikundi cha mazungumzo {$conversation->name}.", 'chat', 'chat_group');
        $this->chat->refreshFor($conversation, [$member->id]);

        return ['message' => __('Removed')];
    }

    /** May read, not write, for some time. */
    public function silence(Request $request, Conversation $conversation, User $member)
    {
        $p = $this->member($request, $conversation, $member);
        $for = $request->validate(['for' => 'required|in:off,day,week,always'])['for'];
        $p->update(['silenced_until' => ['off' => null, 'day' => now()->addDay(), 'week' => now()->addWeek(), 'always' => now()->addYears(50)][$for]]);
        $this->chat->refreshFor($conversation);

        return ['message' => $for === 'off' ? __('This person may write again.') : __('This person can read but not write.')];
    }

    /** Only administrators choose the leaders of a group. */
    public function lead(Request $request, Conversation $conversation, User $member)
    {
        $p = $this->member($request, $conversation, $member);
        $on = $request->validate(['on' => 'required|boolean'])['on'];
        $p->update(['role' => $on ? 'leader' : 'member', 'silenced_until' => null]);
        AuditEntry::record($on ? 'Made a leader of a chat group' : 'No longer a leader of a chat group', $member->name.', '.$conversation->name);
        Notice::send($member->id, $on ? "You are now a leader of the chat group {$conversation->name}." : "You no longer lead the chat group {$conversation->name}.", $on ? "Sasa wewe ni kiongozi wa kikundi cha mazungumzo {$conversation->name}." : "Huongozi tena kikundi cha mazungumzo {$conversation->name}.", 'chat', 'chat_group');
        $this->chat->refreshFor($conversation);

        return ['message' => __('Saved')];
    }

    public function answer(Request $request, Conversation $conversation, User $member)
    {
        abort_unless($conversation->type === 'group' && $this->chat->leads($request->user(), $conversation), 403);
        $yes = $request->validate(['yes' => 'required|boolean'])['yes'];
        abort_unless(DB::table('chat_requests')->where('conversation_id', $conversation->id)->where('user_id', $member->id)->delete(), 404);
        if ($yes) {
            $this->put($conversation, [$member->id]);
        } else {
            Notice::send($member->id, "Your request to join {$conversation->name} was not accepted.", "Ombi lako la kujiunga na {$conversation->name} halikukubaliwa.", 'chat', 'chat_group');
            $this->chat->refreshFor($conversation);
        }

        return ['message' => $yes ? __('One person was added.') : __('The request was declined.')];
    }

    // ---------------------------------------------------------------- to everyone, reports, rules

    /** The place for announcements to all of KDTC. The first time, everybody is put in it. */
    public function announcements(Request $request)
    {
        abort_unless(Chat::setting()['all'] === 'members' || $request->user()->may('announce'), 403);
        $c = $this->chat->announcements();
        $this->chat->joinAnnouncements(User::active()->pluck('id')->all());

        return ['id' => $c->id];
    }

    public function review(Request $request, MessageReport $report)
    {
        $me = $request->user();
        abort_unless(MessageReport::openFor($me)->whereKey($report->id)->exists(), 403);
        abort_if($report->status !== 'open', 409, __('Another administrator has already looked at it.'));
        $action = $request->validate(['action' => 'required|in:none,delete,warn,remove'])['action'];
        $message = $report->message;
        $c = $message?->conversation;
        abort_if($action === 'remove' && $c?->type !== 'group', 422);
        // One decision for everyone who reported the same message.
        $same = $message ? MessageReport::where('message_id', $message->id)->where('status', 'open') : MessageReport::whereKey($report->id);
        $told = (clone $same)->pluck('user_id')->all();
        $same->update(['status' => 'done', 'action' => $action, 'reviewed_by' => $me->id, 'reviewed_at' => now()]);
        if ($action !== 'none' && $message && (! $message->deleted_at || $message->file_key)) {
            ChatController::erase($message);
            $this->chat->changed($message);
        } elseif ($message?->deleted_at && $message->file_key) {
            ChatController::erase($message);   // its writer had deleted it; the file waited for this decision
        }
        if ($action === 'remove' && $report->about_id && Participant::where('conversation_id', $c->id)->where('user_id', $report->about_id)->delete()) {
            $this->chat->system($c, $report->about->name.' was removed', $report->about->name.' ameondolewa');
            $this->chat->refreshFor($c, [$report->about_id]);
        }
        if ($action !== 'none' && $report->about_id) {
            [$en, $sw] = ['delete' => ['A message you wrote in the chat was removed because it does not fit KDTC.', 'Ujumbe ulioandika kwenye mazungumzo umeondolewa kwa sababu haufai KDTC.'],
                'warn' => ['A warning from the administrators: a message you wrote in the chat was removed. Please write with respect. If it happens again, your account may be suspended.', 'Onyo kutoka kwa wasimamizi: ujumbe ulioandika kwenye mazungumzo umeondolewa. Tafadhali andika kwa heshima. Ikitokea tena, akaunti yako inaweza kusimamishwa.'],
                'remove' => ["You were removed from the chat group {$c?->name} because of a message you wrote.", "Umeondolewa kwenye kikundi {$c?->name} kwa sababu ya ujumbe ulioandika."]][$action];
            Notice::send($report->about_id, $en, $sw, 'chat', 'chat_group');
        }
        Notice::send($told, 'The administrators looked at the message you reported. Thank you.', 'Wasimamizi wameangalia ujumbe ulioripoti. Asante.', 'chat', 'chat_group');
        AuditEntry::record('Decided a chat report', $report->about?->name, ['action' => $action]);

        return ['message' => __('Saved')];
    }

    public function setting(Request $request)
    {
        $data = $request->validate(['private' => 'required|in:all,leaders', 'all' => 'required|in:members,leaders', 'young' => 'required|in:leaders,all', 'filter' => 'required|in:off,mask,refuse', 'words' => 'present|array|max:300', 'words.*' => 'string|min:2|max:40',
            'edit' => 'required|integer|min:0|max:1440', 'delete' => 'required|integer|min:0|max:10080', 'alert' => 'required|integer|min:0|max:1440']);
        $data['words'] = collect($data['words'])->map(fn ($w) => mb_strtolower(trim($w)))->filter()->unique()->values()->all();
        Setting::updateOrCreate(['key' => 'chat'], ['value' => array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, $data)]);
        AuditEntry::record('Changed the rules of the chat');

        return ['message' => __('Saved')];
    }
}
