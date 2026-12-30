<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\MessageReaction;
use App\Models\MessageReport;
use App\Models\Notice;
use App\Models\Participant;
use App\Models\User;
use App\Services\Chat;
use App\Services\FileStorage;
use App\Services\LinkPreview;
use App\Services\Realtime;
use App\Services\WebPush;
use App\Support\Choices;
use App\Support\Operating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The chat, for everyone in it. Every method first asks for the person's own place in the conversation (Chat::place), so nobody reads another's. */
class ChatController extends Controller
{
    private const PAGE = 40;

    public function __construct(private Chat $chat, private FileStorage $storage, private Realtime $live) {}

    // ---------------------------------------------------------------- lists

    public function index(Request $request)
    {
        $me = $request->user();
        Chat::saw($me);
        $this->chat->joinAnnouncements([$me->id]);
        // The list on this phone has them all now.
        $this->received($request);
        $mine = $this->conversations($me);
        $asked = DB::table('chat_requests')->where('user_id', $me->id)->pluck('conversation_id')->flip();

        return [
            'conversations' => $mine,
            'join' => Conversation::where('type', 'group')->where('may_ask', true)->whereNull('archived_at')->whereNotIn('id', $mine->pluck('id'))->withCount('users')->orderBy('name')->get()
                ->map(fn ($c) => $c->only(['id', 'name', 'description', 'purpose']) + ['picture' => $c->picture(), 'members' => $c->users_count, 'asked' => isset($asked[$c->id])]),
            'me' => ['hours' => $me->chat_hours, 'open' => $me->chat_open, 'photo' => $me->chat_photo, 'has_photo' => (bool) $me->photo_version, 'leads' => $me->role !== 'member'],
            'blocked' => User::whereIn('id', DB::table('chat_blocks')->where('user_id', $me->id)->select('blocked_id'))->orderBy('name')->get(['id', 'name']),
            'live' => $this->live->ready(), 'all' => Chat::setting()['all'] === 'members' || $me->may('announce'),
            'files' => $this->storage->ready() ? ['image' => Operating::get('chat_image'), 'voice' => Operating::get('chat_voice'), 'file' => Operating::get('chat_file'), 'types' => array_keys(config('kdtc.chat.file'))] : null,
            'edit' => Chat::setting()['edit'], 'delete' => Chat::setting()['delete'],
        ];
    }

    private function conversations(User $me)
    {
        $places = Participant::with('conversation')->where('user_id', $me->id)->get()->keyBy('conversation_id');
        $unread = $this->chat->unread($me);
        $last = ChatMessage::with('user:id,name')->whereIn('id', $places->pluck('conversation.last_message_id')->filter())->get()->keyBy('id');
        $others = Participant::with('user.department')->whereIn('conversation_id', $places->filter(fn ($p) => $p->conversation->type === 'direct')->keys())->where('user_id', '!=', $me->id)->get()->keyBy('conversation_id');
        $blocks = DB::table('chat_blocks')->where('user_id', $me->id)->pluck('blocked_id')->flip();

        return $places->map(function (Participant $p) use ($unread, $last, $others, $blocks, $me) {
            $c = $p->conversation;
            $o = $others->get($c->id);
            $m = $last->get($c->last_message_id);
            if ($c->type === 'direct' && ! $m && $c->created_by !== $me->id) {
                return null;   // somebody opened it and has written nothing yet
            }

            return ['id' => $c->id, 'type' => $c->type, 'name' => $c->type === 'direct' ? $o?->user->name : $c->name, 'purpose' => $c->purpose, 'person' => $o ? $this->person($o->user) + ['blocked' => isset($blocks[$o->user_id])] : null,
                'picture' => $c->type === 'direct' ? $this->photo($o?->user) : $c->picture(), 'last' => $m && $m->id > $p->from_message_id ? $m->short() : null, 'at' => ($m?->created_at ?? $c->created_at)->timestamp,
                'unread' => $unread[$c->id] ?? 0, 'muted' => $p->isMuted(), 'role' => $p->role, 'closed' => $c->archived_at !== null, 'read' => $o?->last_read_message_id ?? 0, 'delivered' => $o?->last_delivered_message_id ?? 0];
        })->filter()->sortByDesc('at')->values();
    }

    private function photo(?User $u): ?string { return $u && $u->chat_photo && $u->photo_version ? "/api/chat/people/{$u->id}/photo?v={$u->photo_version}" : null; }

    private function person(User $u): array
    {
        $category = $u->leadership();

        return ['id' => $u->id, 'name' => $u->name, 'leader' => $u->role !== 'member', 'role_sw' => $category?->name_sw, 'role_en' => $category?->name_en, 'department_id' => $u->department_id, 'photo' => $this->photo($u),
            'active' => $u->isActive(), 'seen' => $u->last_seen?->timestamp] + ($u->role !== 'member' ? ['hours' => $u->chat_hours, 'open' => $u->chat_open] : []);
    }

    /** The directory. Phone numbers are never in it. */
    public function people(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:80', 'leaders' => 'nullable|boolean', 'page' => 'nullable|integer|min:1|max:500']);
        $rows = $this->chat->directory($request->user())->with('department')->when($data['leaders'] ?? false, fn ($q) => $q->where('role', '!=', 'member'))
            ->when($data['q'] ?? null, fn ($q, $w) => $q->whereRaw('lower(name) like ? escape ?', ['%'.$this->like($w).'%', '!']))->orderBy('name')->simplePaginate(30);

        return ['people' => collect($rows->items())->map(fn ($u) => $this->person($u)), 'more' => $rows->hasMorePages()];
    }

    private function like(string $text): string { return mb_strtolower(preg_replace('/([%_!])/', '!$1', $text)); }

    public function direct(Request $request)
    {
        $other = User::findOrFail($request->validate(['user_id' => 'required|integer'])['user_id']);
        $me = $request->user();
        abort_unless($this->chat->mayTalk($me, $other), 403, __('You cannot write to this person.'));

        return ['id' => $this->chat->direct($me, $other)->id];
    }

    // ---------------------------------------------------------------- one conversation

    public function show(Request $request, Conversation $conversation)
    {
        $me = $request->user();
        $p = $this->chat->place($me, $conversation);
        Chat::saw($me);
        $leads = $this->chat->leads($me, $conversation, $p);
        $row = $conversation->only(['id', 'type', 'name', 'description', 'purpose', 'is_announcement_only', 'may_ask', 'shows_history']) + [
            'picture' => $conversation->picture(), 'leads' => $leads, 'admin' => $me->isAdmin(), 'role' => $p->role, 'muted' => $p->isMuted(), 'closed' => $conversation->archived_at !== null, 'why_not' => $this->chat->whyNot($p),
            'pinned' => ChatMessage::full()->where('conversation_id', $conversation->id)->where('id', '>', $p->from_message_id)->whereNotNull('pinned_at')->whereNull('deleted_at')->latest('pinned_at')->limit(20)->get()->map->present(),
        ];
        if ($conversation->type === 'group') {
            $row['members'] = Participant::with('user.department')->where('conversation_id', $conversation->id)->get()->filter(fn ($x) => $x->user->isActive())
                ->map(fn ($x) => ['role' => $x->role, 'read' => $x->last_read_message_id, 'silenced' => $leads && $x->isSilenced()] + $this->person($x->user))->sortBy([['role', 'asc'], ['name', 'asc']])->values();
            $row['requests'] = $leads ? DB::table('chat_requests as r')->join('users as u', 'u.id', 'r.user_id')->where('r.conversation_id', $conversation->id)->where('u.status', 'active')->orderBy('r.id')->get(['u.id', 'u.name']) : [];
        } elseif ($conversation->type === 'direct' && ($o = $this->chat->other($conversation, $me))) {
            $there = Participant::where('conversation_id', $conversation->id)->where('user_id', $o->id)->first();
            $row['person'] = $this->person($o) + ['blocked' => DB::table('chat_blocks')->where('user_id', $me->id)->where('blocked_id', $o->id)->exists()];
            $row += ['read' => $there?->last_read_message_id ?? 0, 'delivered' => $there?->last_delivered_message_id ?? 0];
            $row['name'] = $o->name;
            $row['picture'] = $this->photo($o);
        }

        return ['conversation' => $row] + $this->page($request, $p);
    }

    /** Forty at a time: the newest, the ones before a message, or the ones around it. */
    public function messages(Request $request, Conversation $conversation) { return $this->page($request, $this->chat->place($request->user(), $conversation)); }

    private function page(Request $request, Participant $p): array
    {
        $at = $request->validate(['before' => 'nullable|integer', 'after' => 'nullable|integer', 'around' => 'nullable|integer']);
        $all = fn () => ChatMessage::full()->where('conversation_id', $p->conversation_id)->where('id', '>', $p->from_message_id);
        if ($at['after'] ?? null) {
            $rows = $all()->where('id', '>', $at['after'])->orderBy('id')->limit(self::PAGE + 1)->get();

            return ['messages' => $rows->take(self::PAGE)->values()->map->present(), 'newer' => $rows->count() > self::PAGE];
        }
        if ($at['around'] ?? null) {
            $old = $all()->where('id', '<=', $at['around'])->orderByDesc('id')->limit(21)->get();
            $new = $all()->where('id', '>', $at['around'])->orderBy('id')->limit(21)->get();

            return ['messages' => $old->take(20)->reverse()->concat($new->take(20))->values()->map->present(), 'older' => $old->count() > 20, 'newer' => $new->count() > 20];
        }
        $rows = $all()->when($at['before'] ?? null, fn ($q, $id) => $q->where('id', '<', $id))->orderByDesc('id')->limit(self::PAGE + 1)->get();

        return ['messages' => $rows->take(self::PAGE)->reverse()->values()->map->present(), 'older' => $rows->count() > self::PAGE] + (isset($at['before']) ? [] : ['newer' => false]);
    }

    /** What changed since a moment: for a phone that lost its connection, or a server without the live one. */
    public function changes(Request $request)
    {
        $me = $request->user();
        Chat::saw($me);
        $since = now()->setTimestamp((int) $request->validate(['since' => 'required|integer|min:1'])['since'] - 2);
        $places = Participant::where('user_id', $me->id)->get();
        $rows = ChatMessage::full()->whereIn('conversation_id', $places->pluck('conversation_id'))->where('updated_at', '>=', $since)->orderBy('id')->limit(200)->get();
        $from = $places->pluck('from_message_id', 'conversation_id');

        return [
            'now' => now()->timestamp, 'full' => $rows->count() === 200, 'messages' => $rows->filter(fn ($m) => $m->id > $from[$m->conversation_id])->values()->map->present(),
            'reads' => Participant::whereIn('conversation_id', $places->pluck('conversation_id'))->whereHas('conversation', fn ($q) => $q->where('type', 'direct'))->where('user_id', '!=', $me->id)->where('updated_at', '>=', $since)
                ->get()->map(fn ($p) => ['c' => $p->conversation_id, 'user_id' => $p->user_id, 'read' => $p->last_read_message_id, 'delivered' => $p->last_delivered_message_id]),
            'moved' => $places->filter(fn ($p) => $p->created_at >= $since)->isNotEmpty(),
        ];
    }

    public function read(Request $request, Conversation $conversation)
    {
        $me = $request->user();
        $p = $this->chat->place($me, $conversation);
        $to = min((int) $request->validate(['up_to' => 'required|integer|min:0'])['up_to'], (int) $conversation->last_message_id);
        $before = $p->last_read_message_id;
        if ($to > $before) {
            $p->update(['last_read_message_id' => $to, 'last_delivered_message_id' => max($to, $p->last_delivered_message_id)]);
            // Only those who wrote what was read now want to know.
            $writers = ChatMessage::where('conversation_id', $conversation->id)->whereBetween('id', [$before + 1, $to])->whereNotNull('user_id')->distinct()->pluck('user_id')->push($me->id)->all();
            $conversation->type === 'announcement' ? $this->live->send([$me->id], 'read', ['c' => $conversation->id, 'user_id' => $me->id, 'read' => $to]) : $this->live->send($writers, 'read', ['c' => $conversation->id, 'user_id' => $me->id, 'read' => $to]);
        }

        return ['badge' => $this->chat->badge($me)];
    }

    /** The messages reached this phone. Two grey ticks for whoever wrote them; only in private chats. */
    public function received(Request $request)
    {
        $me = $request->user();
        $rows = Participant::with('conversation')->where('user_id', $me->id)->whereHas('conversation', fn ($q) => $q->where('type', 'direct')->whereColumn('last_message_id', '>', 'conversation_participants.last_delivered_message_id'))->get();
        foreach ($rows as $p) {
            $p->update(['last_delivered_message_id' => $p->conversation->last_message_id]);
            $this->live->send($p->conversation->people(), 'delivered', ['c' => $p->conversation_id, 'user_id' => $me->id, 'delivered' => $p->last_delivered_message_id]);
        }

        return ['ok' => true];
    }

    // ---------------------------------------------------------------- writing

    /** Step 1 for a file: a signed address the browser sends it to. */
    public function upload(Request $request, Conversation $conversation)
    {
        $this->mayWrite($request->user(), $conversation);
        abort_unless($this->storage->ready(), 409, __('Uploading files is not set up yet.'));
        $data = $request->validate(['kind' => 'required|in:image,voice,file', 'name' => 'required|string|max:200', 'size' => 'required|integer|min:1']);
        $extension = strtolower(pathinfo($data['name'], PATHINFO_EXTENSION));
        $type = config("kdtc.chat.{$data['kind']}")[$extension] ?? $this->refuse('file', __('This kind of file cannot be uploaded.'));
        $max = Operating::get("chat_{$data['kind']}");
        if ($data['size'] > $max * 1048576) {
            $this->refuse('file', __('This file is too big. The limit is :max MB.', ['max' => $max]));
        }
        $key = 'chat/'.Str::uuid().'.'.$extension;

        return ['url' => $this->storage->sign('PUT', $key, 3600, [], ['content-type' => $type]), 'type' => $type,
            'ticket' => Crypt::encrypt(['key' => $key, 'name' => $data['name'], 'size' => (int) $data['size'], 'kind' => $data['kind'], 'user' => $request->user()->id, 'c' => $conversation->id])];
    }

    private function mayWrite(User $me, Conversation $c): Participant
    {
        $p = $this->chat->place($me, $c);
        ($why = $this->chat->whyNot($p)) && abort(403, $why);

        return $p;
    }

    public function store(Request $request, Conversation $conversation)
    {
        $me = $request->user();
        $p = $this->mayWrite($me, $conversation);
        $data = $request->validate([
            'text' => 'nullable|required_without:ticket|string|max:4000', 'ticket' => 'nullable|string|max:4000', 'client_id' => 'nullable|string|max:40', 'reply_to' => 'nullable|integer', 'announcement' => 'nullable|boolean',
            'mentions' => 'nullable|array|max:50', 'mentions.*' => 'integer', 'seconds' => 'nullable|integer|min:0|max:3600', 'width' => 'nullable|integer|min:1|max:20000', 'height' => 'nullable|integer|min:1|max:20000',
        ]);
        if (($data['client_id'] ?? null) && ($same = ChatMessage::full()->where('user_id', $me->id)->where('client_id', $data['client_id'])->first())) {
            return ['message' => null, 'sent' => $same->present()];   // the answer was lost on the way, not the message
        }
        $row = ['content' => $this->words($data['text'] ?? null), 'client_id' => $data['client_id'] ?? null];
        if ($data['reply_to'] ?? null) {
            $row['reply_to_id'] = ChatMessage::where('conversation_id', $conversation->id)->where('id', '>', $p->from_message_id)->whereKey($data['reply_to'])->value('id');
        }
        if ($conversation->type === 'group' && ($data['mentions'] ?? [])) {
            $row['mentions'] = Participant::where('conversation_id', $conversation->id)->whereIn('user_id', $data['mentions'])->where('user_id', '!=', $me->id)->pluck('user_id')->all() ?: null;
        }
        $row['is_announcement'] = ($data['announcement'] ?? false) && ($this->chat->leads($me, $conversation, $p) || ($conversation->type === 'announcement' && $me->may('announce')));
        if ($data['ticket'] ?? null) {
            $file = rescue(fn () => Crypt::decrypt($data['ticket']), null, false);
            abort_unless($file && $file['user'] === $me->id && ($file['c'] ?? null) === $conversation->id && ! ChatMessage::where('file_key', $file['key'])->exists(), 422, __('The upload did not finish. Try again.'));
            if ($this->storage->size($file['key']) !== $file['size']) {
                $this->storage->delete($file['key']);
                $this->refuse('file', __('The upload did not finish. Try again.'));
            }
            $row = ['type' => $file['kind'], 'file_key' => $file['key'], 'file_name' => $file['name'], 'file_size' => $file['size'], 'data' => array_filter(collect($data)->only(['seconds', 'width', 'height'])->all()) ?: null] + $row;
        }
        try {
            $message = $this->chat->write($conversation, $me, $row);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return ['message' => null, 'sent' => ChatMessage::full()->where('user_id', $me->id)->where('client_id', $row['client_id'])->firstOrFail()->present()];
        }
        $this->preview($message);

        return ['message' => null, 'sent' => $message->present()];
    }

    private function words(?string $text): ?string
    {
        $text = $text === null ? null : trim($text);
        if (filled($text) && ($clean = Chat::clean($text)) === null) {
            $this->refuse('text', __('This message has a word that is not allowed here.'));
        }

        return filled($text) ? $clean : null;
    }

    /** The title of a linked page, fetched after the answer. */
    private function preview(ChatMessage $m): void
    {
        if (! ($url = LinkPreview::first($m->content)) || app()->runningUnitTests()) {
            return;
        }
        app()->terminating(function () use ($m, $url) {
            $link = rescue(fn () => app(LinkPreview::class)->read($url), report: false);
            if ($link && ChatMessage::whereKey($m->id)->whereNull('deleted_at')->where('content', $m->content)->update(['link' => json_encode($link)])) {
                $this->chat->changed($m->fresh());
            }
        });
    }

    /** The message, when this person is in its conversation and may see it. */
    private function mine(Request $request, ChatMessage $m, bool $whole = true): Participant
    {
        $p = $this->chat->place($request->user(), $m->conversation);
        abort_if($m->id <= $p->from_message_id || ($whole && ($m->deleted_at || $m->type === 'system')), 404);

        return $p;
    }

    public function update(Request $request, ChatMessage $message)
    {
        $this->mine($request, $message);
        $this->mayWrite($request->user(), $message->conversation);
        abort_unless($message->user_id === $request->user()->id && $message->type === 'text', 403);
        $limit = Chat::setting()['edit'];
        abort_if($message->created_at->lt(now()->subMinutes($limit)), 409, __('A message can be changed only in the first :n minutes.', ['n' => $limit]));
        $text = $this->words($request->validate(['text' => 'required|string|max:4000'])['text']);
        if ($text !== $message->content) {
            $message->update(['content' => $text, 'edited_at' => now(), 'link' => null]);
            $this->chat->changed($message);
            $this->preview($message);
        }

        return ['message' => null];
    }

    /** One's own in the first hour, or any message of a group by its leaders. */
    public function destroy(Request $request, ChatMessage $message)
    {
        $p = $this->mine($request, $message);
        $me = $request->user();
        $own = $message->user_id === $me->id;
        abort_unless($own || ($message->conversation->type !== 'direct' && $this->chat->leads($me, $message->conversation, $p)), 403);
        $limit = Chat::setting()['delete'];
        abort_if($own && ! $this->chat->leads($me, $message->conversation, $p) && $message->created_at->lt(now()->subMinutes($limit)), 409, __('A message can be deleted only in the first :n minutes.', ['n' => $limit]));
        self::erase($message);
        $this->chat->changed($message);

        return ['message' => null];
    }

    /** The words go. A file stays only while a report about it waits. */
    public static function erase(ChatMessage $m): void
    {
        $waits = MessageReport::where('message_id', $m->id)->where('status', 'open')->exists();
        $waits || Chat::dropFiles(collect([$m->file_key]));
        $m->update(['content' => null, 'link' => null, 'mentions' => null, 'pinned_at' => null, 'deleted_at' => now()] + ($waits ? [] : ['file_key' => null, 'file_name' => null]));
        MessageReaction::where('message_id', $m->id)->delete();
    }

    public function react(Request $request, ChatMessage $message)
    {
        $this->mine($request, $message);
        abort_if($message->conversation->type === 'direct' && $this->chat->whyNot($this->chat->place($request->user(), $message->conversation)), 403);
        $which = $request->validate(['reaction' => ['nullable', Rule::in(ChatMessage::REACTIONS)]])['reaction'] ?? null;
        $key = ['message_id' => $message->id, 'user_id' => $request->user()->id];
        $which ? MessageReaction::updateOrCreate($key, ['reaction' => $which]) : MessageReaction::where($key)->delete();
        $message->touch();
        $this->chat->changed($message);

        return ['message' => null];
    }

    public function pin(Request $request, ChatMessage $message)
    {
        $p = $this->mine($request, $message);
        abort_unless($message->conversation->type !== 'direct' && $this->chat->leads($request->user(), $message->conversation, $p), 403);
        $message->update(['pinned_at' => $request->validate(['on' => 'required|boolean'])['on'] ? now() : null]);
        $this->chat->changed($message);

        return ['message' => null];
    }

    /** Sends the person to the private file. The address works for an hour. */
    public function file(Request $request, ChatMessage $message)
    {
        abort_unless($message->file_key && $this->storage->ready(), 404);
        // An administrator may open a file that was reported, and no other.
        if (! ($request->user()->isAdmin() && MessageReport::openFor($request->user())->where('message_id', $message->id)->where('status', 'open')->exists())) {
            $this->mine($request, $message);
        }
        $extension = pathinfo($message->file_key, PATHINFO_EXTENSION);
        $type = config("kdtc.chat.{$message->type}.$extension", 'application/octet-stream');
        $shown = $message->type !== 'file' || $type === 'application/pdf';
        $name = Str::ascii(preg_replace('/[^\pL\pN ._()-]/u', '', $message->file_name)) ?: "kdtc.$extension";

        return redirect()->away($this->storage->sign('GET', $message->file_key, 3600, ['response-content-type' => $type, 'response-content-disposition' => ($shown && ! $request->boolean('save') ? 'inline' : 'attachment')."; filename=\"$name\""]))
            ->header('Cache-Control', 'private, max-age=3000');
    }

    // ---------------------------------------------------------------- search, and one's own choices

    public function search(Request $request)
    {
        $data = $request->validate(['q' => 'required|string|min:2|max:80', 'in' => 'nullable|integer']);
        $me = $request->user();
        $rows = ChatMessage::with('user:id,name')->join('conversation_participants as p', fn ($j) => $j->on('p.conversation_id', 'chat_messages.conversation_id')->on('chat_messages.id', '>', 'p.from_message_id'))
            ->where('p.user_id', $me->id)->when($data['in'] ?? null, fn ($q, $c) => $q->where('chat_messages.conversation_id', $c))->whereNull('chat_messages.deleted_at')
            ->where(fn ($q) => $q->whereRaw('lower(chat_messages.content) like ? escape ?', ['%'.$this->like($data['q']).'%', '!'])->orWhereRaw('lower(chat_messages.file_name) like ? escape ?', ['%'.$this->like($data['q']).'%', '!']))
            ->orderByDesc('chat_messages.id')->limit(40)->get('chat_messages.*');

        return ['found' => $rows->map(fn ($m) => ['c' => $m->conversation_id, 'file' => $m->file_name] + $m->short())];
    }

    public function mute(Request $request, Conversation $conversation)
    {
        $p = $this->chat->place($request->user(), $conversation);
        $for = $request->validate(['for' => 'required|in:off,hour,night,always'])['for'];
        $p->update(['muted_until' => ['off' => null, 'hour' => now()->addHour(), 'night' => now()->addHours(8), 'always' => now()->addYears(50)][$for]]);

        return ['message' => $for === 'off' ? __('Alerts are on again.') : __('Alerts are off for this chat.')];
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['hours' => 'nullable|string|max:120', 'open' => 'required|boolean', 'photo' => 'required|boolean']);
        $request->user()->update(['chat_hours' => $data['hours'] ?? null, 'chat_open' => $data['open'], 'chat_photo' => $data['photo']]);

        return ['message' => __('Saved')];
    }

    public function block(Request $request, User $member)
    {
        $me = $request->user();
        abort_if($member->id === $me->id, 422);
        $on = $request->validate(['on' => 'required|boolean'])['on'];
        $key = ['user_id' => $me->id, 'blocked_id' => $member->id];
        $on ? DB::table('chat_blocks')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]) : DB::table('chat_blocks')->where($key)->delete();

        return ['message' => $on ? __('Blocked. This person cannot write to you alone.') : __('Unblocked.')];
    }

    public function report(Request $request, ChatMessage $message)
    {
        $p = $this->mine($request, $message);
        $me = $request->user();
        abort_if($message->user_id === $me->id, 422);
        $data = $request->validate(['reason' => ['required', Rule::in(Choices::open('reports'))], 'note' => 'nullable|string|max:500', 'context' => 'nullable|boolean']);
        $copy = fn (ChatMessage $m) => ['id' => $m->id, 'name' => $m->user?->name, 'type' => $m->type, 'text' => $m->content, 'file' => $m->file_name, 'at' => $m->created_at->timestamp];
        $before = ($data['context'] ?? false) ? ChatMessage::with('user:id,name')->where('conversation_id', $message->conversation_id)->where('id', '<', $message->id)->where('id', '>', $p->from_message_id)->where('type', '!=', 'system')->whereNull('deleted_at')->orderByDesc('id')->limit(5)->get()->reverse()->values()->map($copy)->all() : [];
        $row = MessageReport::firstOrCreate(['message_id' => $message->id, 'user_id' => $me->id], ['about_id' => $message->user_id, 'reason' => $data['reason'], 'note' => $data['note'] ?? null,
            'copy' => ['message' => $copy($message), 'before' => $before, 'where' => $message->conversation->type === 'direct' ? null : $message->conversation->title()]]);
        if ($row->wasRecentlyCreated) {
            $to = User::active()->where('role', 'admin')->get()->filter(fn ($a) => MessageReport::openFor($a)->whereKey($row->id)->exists())->pluck('id');
            Notice::send($to, 'A chat message was reported. Please look at it.', 'Ujumbe wa mazungumzo umeripotiwa. Tafadhali uangalie.', 'chat-admin', 'chat_report', self: true);
        }

        return ['message' => __('Thank you. The administrators will look at it.')];
    }

    // ---------------------------------------------------------------- joining

    public function ask(Request $request, Conversation $conversation)
    {
        $me = $request->user();
        abort_unless($conversation->type === 'group' && $conversation->may_ask && ! $conversation->archived_at, 404);
        abort_if(Participant::where('conversation_id', $conversation->id)->where('user_id', $me->id)->exists(), 409);
        if (DB::table('chat_requests')->insertOrIgnore(['user_id' => $me->id, 'conversation_id' => $conversation->id, 'created_at' => now(), 'updated_at' => now()])) {
            $leaders = Participant::where('conversation_id', $conversation->id)->where('role', 'leader')->pluck('user_id')->all() ?: User::office(null);
            Notice::send($leaders, "{$me->name} asks to join {$conversation->name}.", "{$me->name} anaomba kujiunga na {$conversation->name}.", 'chat', 'chat_group');
            $this->live->send($leaders, 'conversation', ['id' => $conversation->id]);
        }

        return ['message' => __('Your request was sent to the leaders of the group.')];
    }

    public function leave(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->type === 'group', 409);
        $this->chat->place($request->user(), $conversation)->delete();
        $name = $request->user()->name;
        $this->chat->system($conversation, "$name left the group", "$name ametoka kwenye kikundi");
        $this->chat->refreshFor($conversation, [$request->user()->id]);

        return ['message' => __('You left the group.')];
    }

    // ---------------------------------------------------------------- pictures, and the live connection

    public function picture(Request $request, Conversation $conversation)
    {
        $me = $request->user();
        abort_unless($conversation->avatar && ($me->isAdmin() || $conversation->may_ask || Participant::where('conversation_id', $conversation->id)->where('user_id', $me->id)->exists()), 404);

        return response(base64_decode($conversation->avatar), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=604800']);
    }

    /** Only when its owner allowed it. */
    public function personPhoto(User $member)
    {
        $data = $member->chat_photo && $member->isActive() ? DB::table('photos')->where('user_id', $member->id)->value('data') : null;
        abort_unless($data, 404);

        return response(base64_decode($data), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** The live server asks this with the visitor's own cookie before it keeps a connection. */
    public function session(Request $request) { return ['id' => $request->user()->id]; }

    /** Whom "is writing…" goes to. */
    public function audience(Request $request, Conversation $conversation)
    {
        $p = $this->chat->place($request->user(), $conversation);

        return ['people' => $this->chat->whyNot($p) ? [] : array_values(array_diff($conversation->people(), [$request->user()->id])), 'name' => $request->user()->firstName()];
    }

    /** The live server says who went away. */
    public function left(Request $request)
    {
        abort_unless(config('kdtc.realtime.key') && hash_equals(config('kdtc.realtime.key'), (string) $request->header('X-Key')), 404);
        DB::table('users')->where('id', $request->integer('id'))->update(['last_seen' => now()]);

        return ['ok' => true];
    }

    // ---------------------------------------------------------------- phone alerts

    public function pushKey(WebPush $push) { return ['key' => $push->publicKey()]; }

    public function subscribe(Request $request)
    {
        $end = $request->validate(['endpoint' => 'required|string|max:1000'])['endpoint'];
        abort_unless(WebPush::allowed($end), 422, __('This browser cannot get alerts from KDTC.'));
        // A phone that changes hands gets the alerts of whoever is logged in now.
        DB::table('push_subscriptions')->updateOrInsert(['hash' => hash('sha256', $end)], ['user_id' => $request->user()->id, 'endpoint' => $end, 'created_at' => now(), 'updated_at' => now()]);

        return ['message' => __('Alerts are on for this phone.')];
    }

    public function unsubscribe(Request $request)
    {
        DB::table('push_subscriptions')->where('user_id', $request->user()->id)->where('hash', hash('sha256', (string) $request->input('endpoint')))->delete();

        return ['message' => null];
    }

    /** What the phone shows when it was woken: who wrote and what kind of notice came, never the words. */
    public function waiting(Request $request)
    {
        $me = $request->user();
        $unread = $this->chat->unread($me)->except(Participant::where('user_id', $me->id)->where('muted_until', '>', now())->pluck('conversation_id')->all());
        $c = Conversation::whereIn('id', $unread->keys())->orderByDesc('last_message_id')->first();

        $new = Notice::where('user_id', $me->id)->whereNull('read_at')->whereNotNull('event')->where('created_at', '>', now()->subDay());
        $last = (clone $new)->latest('id')->first();
        $kind = $last ? config('notices.events.'.$last->event) : null;

        return ['m' => $c?->last_message_id, 'notice' => $last ? ['id' => $last->id, 'n' => $new->count(), 'sw' => $kind['sw'] ?? 'Taarifa mpya', 'en' => $kind['en'] ?? 'New notice'] : null, 'n' => (int) $unread->sum(), 'c' => $c?->id, 'from' => ! $c ? null : ($c->type === 'direct' ? $this->chat->other($c, $me)?->name : ($c->type === 'announcement' ? 'KDTC' : $c->name))];
    }
}
