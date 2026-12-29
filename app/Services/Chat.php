<?php

namespace App\Services;

use App\Models\HomeGroup;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\MemberDetail;
use App\Models\MessageReport;
use App\Models\Notice;
use App\Models\Participant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The rules of the chat: who may write to whom, who may do what, what is unread, and who is told. The controllers ask here. */
class Chat
{
    public function __construct(private Realtime $live, private WebPush $push) {}

    /** What the administrator decided. @return array{private: string, all: string, young: string, filter: string, words: array, edit: int, delete: int, alert: int} */
    public static function setting(): array { return Setting::read('chat', config('chat')); }

    // ---------------------------------------------------------------- who may write to whom

    public static function isYoung(User $user): bool { return MemberDetail::where('user_id', $user->id)->value('age_group') === 'u18'; }

    /**
     * A private chat. Leaders may be reached by everyone. An adult member and someone under 18 may not chat alone, unless the administrator allows it.
     */
    public function mayTalk(User $a, User $b): bool
    {
        if ($a->id === $b->id || ! $a->isActive() || ! $b->isActive()) {
            return false;
        }
        $lead = $a->role !== 'member' || $b->role !== 'member';
        $set = self::setting();
        if (! $lead && $set['private'] === 'leaders') {
            return false;
        }

        return $lead || $set['young'] === 'all' || self::isYoung($a) === self::isYoung($b);
    }

    public static function blocked(int $a, int $b): bool
    {
        return DB::table('chat_blocks')->where(fn ($q) => $q->where('user_id', $a)->where('blocked_id', $b))->orWhere(fn ($q) => $q->where('user_id', $b)->where('blocked_id', $a))->exists();
    }

    /** The people this member may find in the chat. */
    public function directory(User $me)
    {
        $set = self::setting();
        $all = User::active()->whereKeyNot($me->id);
        if ($me->role !== 'member') {
            return $all;
        }
        if ($set['private'] === 'leaders') {
            return $all->where('role', '!=', 'member');
        }
        if ($set['young'] !== 'all') {
            $young = MemberDetail::where('age_group', 'u18')->select('user_id');
            $all->where(fn ($q) => $q->where('role', '!=', 'member')->orWhere(fn ($q) => self::isYoung($me) ? $q->whereIn('id', $young) : $q->whereNotIn('id', $young)));
        }

        return $all;
    }

    public function direct(User $a, User $b): Conversation
    {
        $key = min($a->id, $b->id).'-'.max($a->id, $b->id);
        $c = Conversation::firstOrCreate(['direct_key' => $key], ['type' => 'direct', 'created_by' => $a->id]);
        foreach ([$a, $b] as $u) {
            Participant::firstOrCreate(['conversation_id' => $c->id, 'user_id' => $u->id], ['joined_at' => now()]);
        }

        return $c;
    }

    /** One's own place in a conversation, or "not found": nobody learns that it exists. */
    public function place(User $me, Conversation $c): Participant
    {
        $p = Participant::where('conversation_id', $c->id)->where('user_id', $me->id)->first();
        abort_unless($p, 404);

        return $p->setRelation('conversation', $c)->setRelation('user', $me);
    }

    /** Administrators, and the leaders the administrator chose for this group. */
    public function leads(User $me, Conversation $c, ?Participant $p = null): bool
    {
        return $me->isAdmin() || ($c->type === 'group' && $me->isActive() && ($p ?? Participant::where('conversation_id', $c->id)->where('user_id', $me->id)->first())?->leads());
    }

    /** Null when this person may write now, otherwise the reason. */
    public function whyNot(Participant $p, ?User $other = null): ?string
    {
        [$c, $me] = [$p->conversation, $p->user];
        if ($c->archived_at) {
            return __('This group is closed. You can still read it.');
        }
        if ($c->type === 'direct') {
            $other ??= $this->other($c, $me);

            return $other && ! self::blocked($me->id, $other->id) && $this->mayTalk($me, $other) ? null : __('You cannot write to this person.');
        }
        if ($c->type === 'announcement') {
            return self::setting()['all'] === 'members' || $me->may('announce') ? null : __('Only those who may announce to all members write here.');
        }
        if ($p->isSilenced()) {
            return __('A leader has stopped you from writing here for now.');
        }

        return $c->is_announcement_only && ! $this->leads($me, $c, $p) ? __('Only leaders write in this group.') : null;
    }

    public function other(Conversation $c, User $me): ?User { return User::whereKey(collect(explode('-', $c->direct_key))->first(fn ($id) => (int) $id !== $me->id))->first(); }

    // ---------------------------------------------------------------- the announcements of KDTC

    public function announcements(): Conversation { return Conversation::firstOrCreate(['direct_key' => 'announcements'], ['type' => 'announcement', 'is_announcement_only' => true, 'shows_history' => true]); }

    /** Everybody is in it. New members come in when they open the chat. */
    public function joinAnnouncements(array $userIds): void
    {
        if ($id = Conversation::where('direct_key', 'announcements')->value('id')) {
            foreach (array_chunk($userIds, 500) as $some) {
                DB::table('conversation_participants')->insertOrIgnore(array_map(fn ($u) => ['conversation_id' => $id, 'user_id' => $u, 'role' => 'member', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()], $some));
            }
        }
    }

    // ---------------------------------------------------------------- writing

    /** Puts people in a group. @return \Illuminate\Support\Collection those who were not in it */
    public function add(Conversation $c, array $ids, string $role = 'member', bool $tell = true)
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
        $this->system($c, $en, $sw);
        $as = $role === 'leader' ? [' as a leader', ' kama kiongozi'] : ['', ''];
        $tell && Notice::send($new->pluck('id'), "You were added to the chat group {$c->name}{$as[0]}.", "Umeongezwa kwenye kikundi cha mazungumzo {$c->name}{$as[1]}.", 'chat', 'chat_group');
        $this->refreshFor($c);

        return $new;
    }

    /** The chat of a home group: the same people, and its leaders lead it. An administrator who went in on their own stays. */
    public function home(HomeGroup $g, array $left = []): void
    {
        $name = mb_substr($g->name, 0, 100);
        $c = $g->conversation;
        if (! $c) {
            $c = Conversation::create(['type' => 'group', 'name' => $name, 'purpose' => 'home', 'description' => $g->about, 'is_announcement_only' => false, 'may_ask' => false, 'shows_history' => true, 'created_by' => auth()->id()])->fresh();
            $g->update(['conversation_id' => $c->id]);
            $this->system($c, 'The group was created', 'Kikundi kimeanzishwa');
        }
        $c->update(['name' => $name, 'archived_at' => $g->is_open ? null : ($c->archived_at ?? now())]);
        $all = $g->everyone();
        $leads = array_values(array_filter([$g->leader_id, $g->assistant_id]));
        $gone = array_diff($left, $all);
        Participant::where('conversation_id', $c->id)->whereIn('user_id', $gone)->delete();
        $this->add($c, array_diff($all, $leads), 'member', false);
        $this->add($c, $leads, 'leader', false);
        Participant::where('conversation_id', $c->id)->whereIn('user_id', $leads)->update(['role' => 'leader', 'silenced_until' => null]);
        Participant::where('conversation_id', $c->id)->whereIn('user_id', array_diff($all, $leads))->update(['role' => 'member']);
        $this->refreshFor($c, array_values($gone));
    }

    /** @param array<string, mixed> $data the columns of the message */
    public function write(Conversation $c, User $me, array $data): ChatMessage
    {
        $message = DB::transaction(function () use ($c, $me, $data) {
            $m = ChatMessage::create(['conversation_id' => $c->id, 'user_id' => $me->id] + $data);
            Conversation::whereKey($c->id)->update(['last_message_id' => $m->id, 'updated_at' => now()]);
            Participant::where('conversation_id', $c->id)->where('user_id', $me->id)->where('last_read_message_id', '<', $m->id)->update(['last_read_message_id' => $m->id, 'last_delivered_message_id' => $m->id]);

            return $m;
        });
        $message = ChatMessage::full()->find($message->id);
        $people = $c->people();
        $this->live->send($people, 'message', $message->present());
        $this->tell($c, $message, $me, $people);

        return $message;
    }

    /** "Asha was added", in both languages. It never counts as unread and wakes nobody. */
    public function system(Conversation $c, string $en, string $sw): void
    {
        $m = ChatMessage::create(['conversation_id' => $c->id, 'type' => 'system', 'data' => ['en' => $en, 'sw' => $sw]]);
        Conversation::whereKey($c->id)->update(['last_message_id' => $m->id, 'updated_at' => now()]);
        $this->live->send($c->people(), 'message', ChatMessage::full()->find($m->id)->present());
    }

    public function changed(ChatMessage $m): void
    {
        $this->live->send($m->conversation->people(), 'message', ChatMessage::full()->find($m->id)->present());
    }

    /** The names, members or rights of a conversation are different now: the screens read them again. */
    public function refreshFor(Conversation $c, array $also = []): void { $this->live->send([...$c->people(), ...$also], 'conversation', ['id' => $c->id]); }

    /** Notices inside KDTC for what must not be missed, and the phones of everyone who did not mute the conversation. */
    private function tell(Conversation $c, ChatMessage $m, User $me, array $people): void
    {
        $others = array_values(array_diff($people, [$me->id]));
        [$name, $title] = [$me->name, $c->type === 'announcement' ? 'KDTC' : $c->name];
        if ($m->is_announcement) {
            Notice::send($others, "New announcement in the chat, $title. Open it to read.", "Tangazo jipya kwenye mazungumzo, $title. Fungua kulisoma.", 'chat', 'chat_announce');
        } elseif ($m->mentions) {
            Notice::send(array_intersect($others, $m->mentions), "$name mentioned you in ".($title ?? 'a chat').'.', "$name amekutaja kwenye ".($title ?? 'mazungumzo').'.', 'chat', 'chat_mention');
        }
        $quiet = $m->is_announcement ? [] : Participant::where('conversation_id', $c->id)->where('muted_until', '>', now())->pluck('user_id')->all();
        $wake = array_values(array_unique([...array_diff($others, $quiet), ...array_intersect($others, $m->mentions ?? [])]));
        $wake && app()->terminating(fn () => rescue(fn () => $this->push->wake($wake)));
    }

    /** What the administrator's list of words does to a message. Null: it may not be sent. */
    public static function clean(?string $text): ?string
    {
        $set = self::setting();
        if ($set['filter'] === 'off' || ! $set['words'] || ! $text) {
            return $text;
        }
        $words = '/(?<![\pL\pN])('.implode('|', array_map(fn ($w) => preg_quote($w, '/'), $set['words'])).')(?![\pL\pN])/iu';
        if (! preg_match($words, $text)) {
            return $text;
        }

        return $set['filter'] === 'refuse' ? null : preg_replace_callback($words, fn ($m) => str_repeat('*', mb_strlen($m[0])), $text);
    }

    // ---------------------------------------------------------------- unread

    /** Unread messages of a person: [conversation id => number]. */
    public function unread(User $me): Collection
    {
        return DB::table('conversation_participants as p')->join('chat_messages as m', fn ($j) => $j->on('m.conversation_id', 'p.conversation_id')->on('m.id', '>', 'p.last_read_message_id')->on('m.id', '>', 'p.from_message_id'))
            ->where('p.user_id', $me->id)->where('m.type', '!=', 'system')->whereNull('m.deleted_at')->where(fn ($q) => $q->whereNull('m.user_id')->orWhere('m.user_id', '!=', $me->id))
            ->groupBy('p.conversation_id')->selectRaw('p.conversation_id as c, count(*) as n')->pluck('n', 'c')->map(fn ($n) => (int) $n);
    }

    /** The number beside "Chat" in the menu: muted conversations are left out. */
    public function badge(User $me): int
    {
        $unread = $this->unread($me);
        $muted = $unread->isEmpty() ? collect() : Participant::where('user_id', $me->id)->where('muted_until', '>', now())->pluck('conversation_id');

        return (int) $unread->except($muted->all())->sum();
    }

    /** Messages waiting for longer than the administrator chose: one notice, which also goes by email. Once for each unread stretch. */
    public function remind(): void
    {
        $wait = self::setting()['alert'];
        if (! $wait) {
            return;
        }
        $rows = DB::table('conversation_participants as p')->join('conversations as c', 'c.id', 'p.conversation_id')->join('users as u', 'u.id', 'p.user_id')
            ->join('chat_messages as m', fn ($j) => $j->on('m.conversation_id', 'p.conversation_id')->on('m.id', '>', 'p.last_read_message_id')->on('m.id', '>', 'p.alerted_message_id'))
            ->where('c.type', 'direct')->where('u.status', 'active')->whereNull('m.deleted_at')->where('m.type', '!=', 'system')->whereColumn('m.user_id', '!=', 'p.user_id')
            ->where('m.created_at', '<=', now()->subMinutes($wait))->where('m.created_at', '>', now()->subDays(3))->where(fn ($q) => $q->whereNull('p.muted_until')->orWhere('p.muted_until', '<=', now()))
            ->groupBy('p.id', 'p.user_id')->selectRaw('p.id as id, p.user_id as user_id, max(m.id) as last, count(*) as n')->limit(500)->get();
        foreach ($rows->groupBy('user_id') as $user => $some) {
            foreach ($some as $r) {
                DB::table('conversation_participants')->where('id', $r->id)->update(['alerted_message_id' => $r->last]);
            }
            $n = $some->sum('n');
            Notice::send((int) $user, "You have $n unread chat ".($n > 1 ? 'messages' : 'message').'.', "Una ujumbe $n ambao hujausoma kwenye mazungumzo.", 'chat', 'chat_missed', self: true);
        }
    }

    public function openReports(User $admin): int { return MessageReport::openFor($admin)->where('status', 'open')->count(); }

    /** Written once a minute at most. */
    public static function saw(User $user): void
    {
        if (! $user->last_seen || now()->diffInSeconds($user->last_seen, true) > 60) {
            DB::table('users')->where('id', $user->id)->update(['last_seen' => now()]);
        }
    }

    /** Files of messages that are being removed. After the answer, because each one is a call to the storage. */
    public static function dropFiles(Collection $keys): void
    {
        $keys = $keys->filter()->values();
        $keys->isEmpty() || app()->terminating(function () use ($keys) {
            $keys->each(fn ($k) => app(FileStorage::class)->delete($k));
        });
    }
}
