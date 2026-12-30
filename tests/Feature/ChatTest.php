<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\MemberDetail;
use App\Models\Notice;
use App\Models\Participant;
use App\Models\Setting;
use App\Models\User;
use App\Services\Chat;
use App\Services\LinkPreview;
use App\Services\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(); }

    private function person(string $role = 'member', array $more = []): User
    {
        static $n = 0;
        $n++;

        return User::create($more + ['name' => "Mtu $n", 'phone' => '25571'.str_pad($n, 7, '0', STR_PAD_LEFT), 'password' => 'nenosiri1', 'role' => $role, 'status' => 'active']);
    }

    private function direct(User $a, User $b): int { return $this->actingAs($a)->postJson('/api/chat/direct', ['user_id' => $b->id])->assertOk()->json('id'); }

    private function say(User $who, int $c, string $text, array $more = []) { return $this->actingAs($who)->postJson("/api/chat/$c/messages", ['text' => $text] + $more); }

    /** @return array{0: int, 1: User, 2: User, 3: User, 4: User} the group, administrator, group leader, two members */
    private function group(array $more = []): array
    {
        [$admin, $lead, $a, $b] = [$this->person('admin'), $this->person(), $this->person(), $this->person()];
        $c = $this->actingAs($admin)->postJson('/api/chat/groups', $more + ['name' => 'Kwaya', 'purpose' => 'choir', 'is_announcement_only' => false, 'may_ask' => false, 'shows_history' => false])->assertOk()->json('id');
        $this->postJson("/api/chat/$c/members", ['ids' => [$lead->id], 'leader' => true])->assertOk();
        $this->postJson("/api/chat/$c/members", ['ids' => [$a->id, $b->id]])->assertOk();

        return [$c, $admin, $lead, $a, $b];
    }

    public function test_two_people_talk_and_nobody_else_gets_in(): void
    {
        [$a, $b, $x, $admin] = [$this->person(), $this->person(), $this->person(), $this->person('admin')];
        $c = $this->direct($a, $b);
        $this->assertSame($c, $this->direct($b, $a));
        $m = $this->say($a, $c, 'Shalom', ['client_id' => 'one'])->assertOk()->json('sent.id');
        $this->assertSame($m, $this->say($a, $c, 'Shalom', ['client_id' => 'one'])->json('sent.id'));   // sent twice by a weak network
        $this->assertSame(1, ChatMessage::where('conversation_id', $c)->count());

        // Even an administrator does not read a private chat.
        foreach ([$x, $admin] as $other) {
            $this->actingAs($other);
            $this->getJson("/api/chat/$c")->assertNotFound();
            $this->getJson("/api/chat/$c/messages")->assertNotFound();
            $this->getJson("/api/chat/$c/audience")->assertNotFound();
            $this->postJson("/api/chat/$c/messages", ['text' => 'x'])->assertNotFound();
            $this->postJson("/api/chat/$c/upload", ['kind' => 'image', 'name' => 'a.jpg', 'size' => 5])->assertNotFound();
            $this->postJson("/api/chat/$c/read", ['up_to' => $m])->assertNotFound();
            $this->putJson("/api/chat/messages/$m", ['text' => 'x'])->assertNotFound();
            $this->deleteJson("/api/chat/messages/$m")->assertNotFound();
            $this->postJson("/api/chat/messages/$m/react", ['reaction' => 'amen'])->assertNotFound();
            $this->postJson("/api/chat/messages/$m/report", ['reason' => 'other'])->assertNotFound();
            $this->assertSame([], $this->getJson('/api/chat/search?q=Shalom')->json('found'));
            $this->assertSame([], $this->getJson('/api/chat/changes?since=1')->json('messages'));
            $this->assertCount(0, $this->getJson('/api/chat')->json('conversations'));
        }
        $this->putJson("/api/chat/$c", ['description' => 'x', 'is_announcement_only' => true, 'may_ask' => true, 'name' => 'x', 'purpose' => 'other', 'shows_history' => true])->assertNotFound();
        $this->postJson("/api/chat/$c/members", ['ids' => [$admin->id]])->assertNotFound();
        $this->deleteJson("/api/chat/$c")->assertNotFound();
        $this->person('member', ['status' => 'suspended']);
        $this->actingAs(User::latest('id')->first())->getJson('/api/chat')->assertForbidden();
    }

    public function test_unread_delivered_and_read(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $c = $this->direct($a, $b);
        $this->assertCount(0, $this->actingAs($b)->getJson('/api/chat')->json('conversations'));   // nothing is written yet
        $this->say($a, $c, 'Moja');
        $m = $this->say($a, $c, 'Mbili')->json('sent.id');
        $row = fn () => $this->actingAs($a)->getJson('/api/chat')->json('conversations.0');
        $this->assertSame([0, 0], [$row()['delivered'], $row()['read']]);
        $this->actingAs($b)->getJson('/api/state')->assertJsonPath('state.counts.chat', 2);
        $this->getJson('/api/chat')->assertJsonPath('conversations.0.unread', 2);
        $this->assertSame([$m, 0], [$row()['delivered'], $row()['read']]);
        $this->actingAs($b)->postJson("/api/chat/$c/read", ['up_to' => $m + 50])->assertJsonPath('badge', 0);
        $this->assertSame($m, $row()['read']);
        // muted: still unread, but not counted in the menu
        $this->say($a, $c, 'Tatu');
        $this->actingAs($b)->postJson("/api/chat/$c/mute", ['for' => 'night'])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('state.counts.chat', 0);
        $this->getJson('/api/chat')->assertJsonPath('conversations.0.unread', 1)->assertJsonPath('conversations.0.muted', true);
    }

    public function test_changing_and_deleting_have_a_time_limit(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $c = $this->direct($a, $b);
        $m = $this->say($a, $c, 'Kosa')->json('sent.id');
        $this->actingAs($b)->putJson("/api/chat/messages/$m", ['text' => 'x'])->assertForbidden();
        $this->deleteJson("/api/chat/messages/$m")->assertForbidden();
        $this->actingAs($a)->putJson("/api/chat/messages/$m", ['text' => 'Sahihi'])->assertOk();
        $this->getJson("/api/chat/$c")->assertJsonPath('messages.0.text', 'Sahihi')->assertJsonPath('messages.0.edited', true);
        $this->travel(16)->minutes();
        $this->putJson("/api/chat/messages/$m", ['text' => 'x'])->assertStatus(409);
        $this->deleteJson("/api/chat/messages/$m")->assertOk();
        $this->getJson("/api/chat/$c")->assertJsonPath('messages.0.text', null)->assertJsonPath('messages.0.deleted', true);
        $this->assertDatabaseMissing('chat_messages', ['content' => 'Sahihi']);
        $m = $this->say($a, $c, 'Zamani')->json('sent.id');
        $this->travel(61)->minutes();
        $this->deleteJson("/api/chat/messages/$m")->assertStatus(409);
    }

    public function test_blocking_stops_both_ways_and_can_be_undone(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $c = $this->direct($a, $b);
        $this->say($b, $c, 'Hujambo')->assertOk();
        $this->actingAs($a)->postJson("/api/chat/block/{$b->id}", ['on' => true])->assertOk();
        $this->say($b, $c, 'Tena')->assertForbidden();
        $this->say($a, $c, 'Mimi')->assertForbidden();
        $this->assertSame([], $this->actingAs($b)->getJson("/api/chat/$c/audience")->json('people'));   // no "is writing" either
        $this->getJson('/api/chat')->assertJsonPath('conversations.0.person.blocked', false);              // and nobody is told
        $this->actingAs($a)->postJson("/api/chat/block/{$b->id}", ['on' => false])->assertOk();
        $this->say($b, $c, 'Tena')->assertOk();
    }

    public function test_an_adult_member_and_someone_under_18_cannot_chat_alone(): void
    {
        [$adult, $young, $friend, $leader] = [$this->person(), $this->person(), $this->person(), $this->person('leader')];
        foreach ([$young, $friend] as $u) {
            MemberDetail::updateOrCreate(['user_id' => $u->id], ['age_group' => 'u18']);
        }
        $find = fn ($u) => collect($this->actingAs($u)->getJson('/api/chat/people')->json('people'))->pluck('id')->all();
        $this->assertNotContains($young->id, $find($adult));
        $this->assertNotContains($adult->id, $find($young));
        $this->assertContains($friend->id, $find($young));
        $this->assertContains($leader->id, $find($young));
        $this->assertContains($young->id, $find($leader));
        $this->actingAs($adult)->postJson('/api/chat/direct', ['user_id' => $young->id])->assertForbidden();
        $this->direct($leader, $young);
        $rules = Chat::setting();
        $this->actingAs($this->person('admin'))->putJson('/api/chat/admin/setting', ['young' => 'all'] + $rules)->assertOk();
        $c = $this->direct($adult, $young);
        // Tightened again: what was begun stops too.
        Setting::updateOrCreate(['key' => 'chat'], ['value' => ['young' => 'leaders']]);
        $this->say($adult, $c, 'Habari')->assertForbidden();
        Setting::updateOrCreate(['key' => 'chat'], ['value' => ['private' => 'leaders']]);
        $this->actingAs($adult)->postJson('/api/chat/direct', ['user_id' => $this->person()->id])->assertForbidden();
        $this->direct($adult, $leader);
    }

    public function test_the_directory_never_has_phone_numbers_and_shows_photos_only_with_permission(): void
    {
        [$a, $b] = [$this->person(), $this->person('leader', ['name' => 'Kiongozi % Mmoja', 'chat_hours' => 'Jumatatu asubuhi'])];
        DB::table('photos')->insert(['user_id' => $b->id, 'data' => base64_encode('x'), 'created_at' => now(), 'updated_at' => now()]);
        $b->update(['photo_version' => 5]);
        $r = $this->actingAs($a)->getJson('/api/chat/people?leaders=1&q='.urlencode('% mmo'))->assertOk();
        $this->assertStringNotContainsString($b->phone, $r->getContent());
        $this->assertSame(['Jumatatu asubuhi', null], [$r->json('people.0.hours'), $r->json('people.0.photo')]);
        $this->get("/api/chat/people/{$b->id}/photo")->assertNotFound();
        $this->actingAs($b)->putJson('/api/chat/settings', ['hours' => null, 'open' => false, 'photo' => true])->assertOk();
        $this->actingAs($a)->get("/api/chat/people/{$b->id}/photo")->assertOk();
        $this->assertSame([], $this->getJson('/api/chat/people?q=%25%25')->json('people'));
    }

    public function test_only_administrators_make_groups_and_choose_leaders(): void
    {
        [$c, $admin, $lead, $a, $b] = $this->group();
        $x = $this->person();
        $form = ['name' => 'Yangu', 'purpose' => 'other', 'is_announcement_only' => false, 'may_ask' => false, 'shows_history' => false];
        foreach ([$lead, $a] as $u) {
            $this->actingAs($u);
            $this->postJson('/api/chat/groups', $form)->assertForbidden();
            $this->getJson('/api/chat/admin')->assertForbidden();
            $this->postJson("/api/chat/$c/members", ['ids' => [$x->id]])->assertForbidden();
            $this->putJson("/api/chat/$c/members/{$b->id}/leader", ['on' => true])->assertForbidden();
            $this->postJson("/api/chat/$c/archive", ['on' => true])->assertForbidden();
            $this->deleteJson("/api/chat/$c")->assertForbidden();
        }
        // A leader changes some things of the group, and its name is not one of them.
        $this->actingAs($lead)->putJson("/api/chat/$c", ['name' => 'Jina langu', 'description' => 'Waimbaji', 'is_announcement_only' => true, 'may_ask' => false])->assertOk();
        $this->assertDatabaseHas('conversations', ['id' => $c, 'name' => 'Kwaya', 'description' => 'Waimbaji', 'is_announcement_only' => true]);
        $this->actingAs($a)->putJson("/api/chat/$c", $form)->assertForbidden();
        $this->say($a, $c, 'Naomba')->assertForbidden();
        $this->say($lead, $c, 'Mazoezi saa kumi')->assertOk();
        // An administrator who is not in the group manages it without reading it.
        $this->actingAs($admin)->getJson("/api/chat/$c")->assertNotFound();
        $this->getJson('/api/chat/admin')->assertOk()->assertJsonPath('groups.0.members', 3)->assertDontSee('Mazoezi');
        $this->putJson("/api/chat/$c/members/{$a->id}/leader", ['on' => true])->assertOk();
        $this->say($a, $c, 'Sasa naweza')->assertOk();
        $this->actingAs($admin)->postJson("/api/chat/$c/archive", ['on' => true])->assertOk();
        $this->say($a, $c, 'Je sasa')->assertForbidden();
        $this->getJson("/api/chat/$c")->assertOk();
        $this->actingAs($admin)->deleteJson("/api/chat/$c")->assertOk();
        $this->assertSame(0, ChatMessage::count());
    }

    public function test_what_a_group_leader_may_do_and_not_do(): void
    {
        [$c, $admin, $lead, $a, $b] = $this->group();
        $other = $this->group(['name' => 'Vijana'])[0];
        $m = $this->say($a, $c, 'Neno')->json('sent.id');
        $this->actingAs($b)->postJson("/api/chat/messages/$m/pin", ['on' => true])->assertForbidden();
        $this->actingAs($lead)->postJson("/api/chat/messages/$m/pin", ['on' => true])->assertOk();
        $this->getJson("/api/chat/$c")->assertJsonPath('conversation.pinned.0.id', $m);
        $this->putJson("/api/chat/$c/members/{$a->id}/silence", ['for' => 'day'])->assertOk();
        $this->say($a, $c, 'Tena')->assertForbidden();
        $this->travel(25)->hours();
        $this->say($a, $c, 'Tena')->assertOk();
        $this->actingAs($b)->deleteJson("/api/chat/$c/members/{$a->id}")->assertForbidden();
        $this->actingAs($lead)->deleteJson("/api/chat/messages/$m")->assertOk();
        $this->deleteJson("/api/chat/$c/members/{$a->id}")->assertOk();
        $this->actingAs($a)->getJson("/api/chat/$c")->assertNotFound();
        // Nothing in another group, and not to another leader.
        $this->actingAs($lead)->putJson("/api/chat/$other", ['is_announcement_only' => true, 'may_ask' => false])->assertForbidden();
        $this->deleteJson("/api/chat/$other/members/".Participant::where('conversation_id', $other)->where('role', 'member')->value('user_id'))->assertForbidden();
        $this->actingAs($admin)->putJson("/api/chat/$c/members/{$b->id}/leader", ['on' => true])->assertOk();
        $this->actingAs($lead)->deleteJson("/api/chat/$c/members/{$b->id}")->assertForbidden();
    }

    public function test_new_people_see_the_past_only_when_the_group_allows_it(): void
    {
        [$c, $admin, , $a] = $this->group();
        $old = $this->say($a, $c, 'Siri ya zamani')->json('sent.id');
        $new = $this->person();
        $this->actingAs($admin)->postJson("/api/chat/$c/members", ['ids' => [$new->id]])->assertOk();
        $this->actingAs($new)->getJson("/api/chat/$c")->assertOk()->assertDontSee('Siri');
        $this->getJson("/api/chat/$c/messages?around=$old")->assertDontSee('Siri');
        $this->assertSame([], $this->getJson('/api/chat/search?q=siri')->json('found'));
        $this->postJson("/api/chat/messages/$old/react", ['reaction' => 'amen'])->assertNotFound();
        $reply = $this->say($new, $c, 'Jibu', ['reply_to' => $old])->json('sent.reply');
        $this->assertNull($reply);   // nor through an answer to it
        $this->getJson('/api/state')->assertJsonPath('state.counts.chat', 0);
    }

    public function test_joining_a_group_by_asking(): void
    {
        [$c, , $lead] = $this->group(['may_ask' => true]);
        [$x, $y] = [$this->person(), $this->person()];
        foreach ([$x, $y] as $u) {
            $this->actingAs($u)->getJson('/api/chat')->assertJsonPath('join.0.id', $c)->assertJsonPath('join.0.asked', false);
            $this->postJson("/api/chat/$c/ask")->assertOk();
        }
        $this->postJson("/api/chat/$c/requests/{$x->id}", ['yes' => true])->assertForbidden();
        $this->actingAs($lead)->getJson("/api/chat/$c")->assertJsonCount(2, 'conversation.requests');
        $this->postJson("/api/chat/$c/requests/{$x->id}", ['yes' => true])->assertOk();
        $this->postJson("/api/chat/$c/requests/{$y->id}", ['yes' => false])->assertOk();
        $this->actingAs($x)->getJson("/api/chat/$c")->assertOk();
        $this->postJson("/api/chat/$c/leave")->assertOk();
        $this->getJson("/api/chat/$c")->assertNotFound();
        $this->actingAs($y)->getJson("/api/chat/$c")->assertNotFound();
        $hidden = $this->group(['name' => 'Siri'])[0];
        $this->actingAs($y)->postJson("/api/chat/$hidden/ask")->assertNotFound();
    }

    public function test_mentions_and_announcements_become_notices(): void
    {
        [$c, $admin, $lead, $a, $b] = $this->group();
        $out = $this->person();
        $m = $this->say($a, $c, 'Karibu @Mtu', ['mentions' => [$b->id, $out->id], 'announcement' => true])->assertOk();
        $this->assertSame([$b->id], $m->json('sent.mentions'));
        $this->assertFalse($m->json('sent.announcement'));   // a member cannot announce
        $this->assertSame(1, Notice::where('user_id', $b->id)->where('text_en', 'like', '%mentioned you%')->count());
        $this->assertSame(0, Notice::where('user_id', $out->id)->count());
        $this->say($lead, $c, 'Ibada saa tatu', ['announcement' => true])->assertJsonPath('sent.announcement', true);
        $this->assertSame(1, Notice::where('user_id', $a->id)->where('text_en', 'like', 'New announcement%')->count());

        $all = $this->actingAs($admin)->postJson('/api/chat/all-members')->assertOk()->json('id');
        $this->say($admin, $all, 'Kwa wote', ['announcement' => true])->assertJsonPath('sent.announcement', true);
        // Every member writes there too, but only as a message, not as an announcement.
        $this->actingAs($a)->postJson('/api/chat/all-members')->assertOk();
        $this->say($a, $all, 'Asante', ['announcement' => true])->assertOk()->assertJsonPath('sent.announcement', false);
        $this->actingAs($admin)->putJson('/api/chat/admin/setting', ['all' => 'leaders'] + Chat::setting())->assertOk();
        $this->say($a, $all, 'Tena')->assertForbidden();
        $this->actingAs($a)->postJson('/api/chat/all-members')->assertForbidden();
        $this->actingAs($out)->getJson("/api/chat/$all")->assertOk()->assertSee('Kwa wote');
        // A leader may, once the administrator gives the permission.
        $kind = \App\Models\Leadership::create(['name_sw' => 'Msemaji', 'name_en' => 'Speaker', 'permissions' => ['announce']]);
        $speaker = $this->person('leader', ['leadership_id' => $kind->id]);
        $this->actingAs($speaker)->postJson('/api/chat/all-members')->assertOk()->assertJsonPath('id', $all);
        $this->say($speaker, $all, 'Karibuni nyote')->assertOk();
        $late = $this->person();
        $this->actingAs($late)->getJson('/api/chat')->assertJsonPath('conversations.0.id', $all);
        $this->getJson("/api/chat/$all")->assertSee('Kwa wote');
    }

    public function test_a_report_shows_only_what_was_reported(): void
    {
        [$a, $b, $admin, $second] = [$this->person(), $this->person(), $this->person('admin'), $this->person('admin')];
        $c = $this->direct($a, $b);
        $this->say($b, $c, 'Ya faragha kabisa');
        $m = $this->say($a, $c, 'Tuma fedha haraka')->json('sent.id');
        $this->actingAs($a)->postJson("/api/chat/messages/$m/report", ['reason' => 'money'])->assertStatus(422);
        $this->actingAs($b)->postJson("/api/chat/messages/$m/report", ['reason' => 'money', 'note' => 'Sikumfahamu'])->assertOk();
        $this->postJson("/api/chat/messages/$m/report", ['reason' => 'money'])->assertOk();
        $page = $this->actingAs($admin)->getJson('/api/chat/admin')->assertOk()->assertSee('Tuma fedha')->assertDontSee('faragha kabisa');
        $this->assertCount(1, $page->json('reports'));
        $this->getJson('/api/state')->assertJsonPath('state.counts.chat_reports', 1);
        $this->getJson("/api/chat/$c")->assertNotFound();
        // Deleted by its writer meanwhile: the copy stays with the report.
        $this->actingAs($a)->deleteJson("/api/chat/messages/$m")->assertOk();
        $id = $page->json('reports.0.id');
        $this->actingAs($admin)->getJson('/api/chat/admin')->assertSee('Tuma fedha');
        $this->putJson("/api/chat/admin/reports/$id", ['action' => 'remove'])->assertStatus(422);
        $this->putJson("/api/chat/admin/reports/$id", ['action' => 'warn'])->assertOk();
        $this->putJson("/api/chat/admin/reports/$id", ['action' => 'none'])->assertStatus(409);
        $this->assertSame(1, Notice::where('user_id', $a->id)->where('text_en', 'like', 'A warning%')->count());
        // An administrator does not judge himself.
        $c = $this->direct($admin, $b);
        $m = $this->say($admin, $c, 'Kosa langu')->json('sent.id');
        $this->actingAs($b)->postJson("/api/chat/messages/$m/report", ['reason' => 'other', 'context' => true])->assertOk();
        $this->actingAs($admin)->getJson('/api/chat/admin')->assertDontSee('Kosa langu');
        $this->actingAs($second)->getJson('/api/chat/admin')->assertSee('Kosa langu');
    }

    public function test_words_that_do_not_fit(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $c = $this->direct($a, $b);
        $set = fn ($filter) => Setting::updateOrCreate(['key' => 'chat'], ['value' => ['filter' => $filter, 'words' => ['shenzi']]]);
        $set('mask');
        $this->assertSame('Wewe ****** sana, washenzika', $this->say($a, $c, 'Wewe SHENZI sana, washenzika')->json('sent.text'));
        $set('refuse');
        $this->say($a, $c, 'shenzi!')->assertJsonValidationErrors('text');
        $set('off');
        $this->assertSame('shenzi!', $this->say($a, $c, 'shenzi!')->json('sent.text'));
    }

    public function test_reactions_paging_and_search(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $c = $this->direct($a, $b);
        for ($i = 1; $i <= 95; $i++) {
            $last = ChatMessage::create(['conversation_id' => $c, 'user_id' => $a->id, 'content' => "Ujumbe namba $i"]);
        }
        Conversation::whereKey($c)->update(['last_message_id' => $last->id]);
        $first = $this->actingAs($b)->getJson("/api/chat/$c")->assertJsonCount(40, 'messages')->assertJsonPath('older', true)->json('messages.0.id');
        $next = $this->getJson("/api/chat/$c/messages?before=$first")->assertJsonCount(40, 'messages')->json('messages.0.id');
        $this->getJson("/api/chat/$c/messages?before=$next")->assertJsonCount(15, 'messages')->assertJsonPath('older', false);
        $hit = $this->getJson("/api/chat/search?in=$c&q=NAMBA%2020")->assertJsonCount(1, 'found')->json('found.0.id');
        $around = $this->getJson("/api/chat/$c/messages?around=$hit")->assertJsonCount(40, 'messages')->assertJsonPath('newer', true)->json('messages');
        $this->assertContains($hit, array_column($around, 'id'));
        $this->postJson("/api/chat/messages/$hit/react", ['reaction' => 'amen'])->assertOk();
        $this->postJson("/api/chat/messages/$hit/react", ['reaction' => 'heart'])->assertOk();
        $this->postJson("/api/chat/messages/$hit/react", ['reaction' => 'poop'])->assertJsonValidationErrors('reaction');
        $this->assertSame(['heart' => [$b->id]], collect($this->getJson("/api/chat/$c/messages?around=$hit")->json('messages'))->firstWhere('id', $hit)['reactions']);
        // Only what changed since then comes back.
        $this->travel(1)->minutes();
        $since = now()->timestamp;
        $this->postJson("/api/chat/messages/$hit/react", ['reaction' => null])->assertOk();
        $this->assertSame([$hit], array_column($this->getJson("/api/chat/changes?since=$since")->json('messages'), 'id'));
    }

    public function test_files_go_only_to_the_people_of_the_conversation(): void
    {
        config(['kdtc.storage' => ['endpoint' => 'https://s3.test', 'region' => 'x', 'bucket' => 'b', 'key' => 'k', 'secret' => 's']]);
        Http::fake(['s3.test/*' => Http::response('', 200, ['Content-Length' => 500])]);
        [$a, $b, $x, $admin] = [$this->person(), $this->person(), $this->person(), $this->person('admin')];
        $c = $this->direct($a, $b);
        $up = fn ($name, $size = 500, $kind = 'file') => $this->actingAs($a)->postJson("/api/chat/$c/upload", ['kind' => $kind, 'name' => $name, 'size' => $size]);
        $up('virus.exe')->assertJsonValidationErrors('file');
        $up('ukurasa.html')->assertJsonValidationErrors('file');
        $up('a.pdf', 25 * 1048576)->assertJsonValidationErrors('file');
        $ticket = $up('Ratiba.pdf')->assertOk()->json('ticket');
        $other = $this->direct($a, $x);
        $this->say($a, $other, 'x', ['ticket' => $ticket])->assertStatus(422);   // it was for another conversation
        $m = $this->say($a, $c, 'Ona', ['ticket' => $ticket])->assertOk()->assertJsonPath('sent.type', 'file')->json('sent.id');
        $this->say($a, $c, 'Ona', ['ticket' => $ticket])->assertStatus(422);
        $to = $this->actingAs($b)->get("/api/chat/files/$m")->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('X-Amz-Signature', $to);
        $this->actingAs($x)->get("/api/chat/files/$m")->assertNotFound();
        $this->actingAs($admin)->get("/api/chat/files/$m")->assertNotFound();
        $this->actingAs($b)->postJson("/api/chat/messages/$m/report", ['reason' => 'indecent'])->assertOk();
        $this->actingAs($admin)->get("/api/chat/files/$m")->assertRedirect();
        $this->actingAs($a)->deleteJson("/api/chat/messages/$m")->assertOk();
        $this->actingAs($b)->get("/api/chat/files/$m")->assertNotFound();
        $this->actingAs($admin)->get("/api/chat/files/$m")->assertRedirect();   // still there until it is decided
        $this->putJson('/api/chat/admin/reports/'.DB::table('message_reports')->value('id'), ['action' => 'delete'])->assertOk();
        $this->get("/api/chat/files/$m")->assertNotFound();
        $this->assertNull(ChatMessage::find($m)->file_key);
    }

    public function test_a_message_that_waits_becomes_one_notice(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $c = $this->direct($a, $b);
        $this->say($a, $c, 'Moja');
        $this->say($a, $c, 'Mbili');
        $chat = app(Chat::class);
        $chat->remind();
        $count = fn () => Notice::where('user_id', $b->id)->where('text_en', 'like', 'You have%')->count();
        $this->assertSame(0, $count());
        $this->travel(31)->minutes();
        $chat->remind();
        $chat->remind();
        $this->assertSame(1, $count());
        $this->assertDatabaseHas('notices', ['user_id' => $b->id, 'text_en' => 'You have 2 unread chat messages.']);
        $this->assertSame(0, Notice::where('user_id', $a->id)->count());
    }

    public function test_link_previews_never_reach_inside_and_read_only_words(): void
    {
        $p = new LinkPreview;
        foreach (['http://127.0.0.1/', 'http://localhost/', 'http://10.0.0.5/x', 'http://169.254.169.254/latest/', 'http://[::1]/', 'file:///etc/passwd', 'http://user@kdtc.org/', 'http://1.1.1.1:8090/publish', 'http://0.0.0.0/', 'http://100.64.0.1/', 'http://2130706433/'] as $url) {
            $this->assertNull($p->read($url), $url);
        }
        $this->assertSame('https://kdtc.org/a?b=1', LinkPreview::first('Ona https://kdtc.org/a?b=1, karibu'));
        $w = $p->words('<html><head><title>Kichwa</title><meta property="og:description" content="Maelezo <script>"></head></html>', 'https://www.kdtc.org/', 'www.kdtc.org');
        $this->assertSame(['url' => 'https://www.kdtc.org/', 'site' => 'kdtc.org', 'title' => 'Kichwa', 'about' => 'Maelezo <script>'], $w);
    }

    public function test_phone_alerts_are_signed_and_go_only_to_the_push_services(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $end = 'https://fcm.googleapis.com/fcm/send/abc';
        $this->actingAs($b)->postJson('/api/chat/push', ['endpoint' => 'https://evil.test/x'])->assertStatus(422);
        $this->postJson('/api/chat/push', ['endpoint' => 'https://fcm.googleapis.com.evil.test/x'])->assertStatus(422);
        $this->assertNotEmpty($this->getJson('/api/chat/push')->json('key'));
        $this->postJson('/api/chat/push', ['endpoint' => $end])->assertOk();
        $push = app(WebPush::class);
        for ($i = 0; $i < 20; $i++) {   // short numbers must be filled up to 32 bytes
            preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $push->headers($end)['Authorization'], $h);
            $raw = base64_decode(strtr($h[3], '-_', '+/'));
            $this->assertSame(64, strlen($raw));
            $num = fn ($n) => ($n = ltrim($n, "\0")) !== '' && ord($n[0]) > 127 ? "\0$n" : $n;
            [$r, $s] = [$num(substr($raw, 0, 32)), $num(substr($raw, 32))];
            $der = "\x30".chr(strlen($r) + strlen($s) + 4)."\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;
            $point = base64_decode(strtr($h[4], '-_', '+/'));
            $this->assertSame(65, strlen($point));
            $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$point), 64)."-----END PUBLIC KEY-----\n";
            $this->assertSame(1, openssl_verify("$h[1].$h[2]", $der, $pem, OPENSSL_ALGO_SHA256));
        }
        $this->assertSame('https://fcm.googleapis.com', json_decode(base64_decode(strtr($h[2], '-_', '+/')), true)['aud']);
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 410)]);
        $push->wake([$b->id]);
        Http::assertSentCount(1);
        $this->assertSame(0, DB::table('push_subscriptions')->count());   // the phone no longer wants them
        $this->say($a, $this->direct($a, $b), 'Habari ya siri');
        $this->actingAs($b)->getJson('/api/chat/waiting')->assertJson(['n' => 1, 'from' => $a->name, 'notice' => null])->assertDontSee('siri');
        // a notice rings with what kind it is, not with its words; once read it is gone
        \App\Models\Notice::send($b->id, 'Neema is ill', 'Neema ni mgonjwa', 'care', 'care', self: true);
        $this->getJson('/api/chat/waiting')->assertJsonPath('notice.n', 1)->assertJsonPath('notice.en', config('notices.events.care.en'))->assertDontSee('Neema');
        \App\Models\Notice::where('user_id', $b->id)->update(['read_at' => now()]);
        $this->getJson('/api/chat/waiting')->assertJsonPath('notice', null);
    }

    public function test_the_live_server_is_told_and_only_it_may_say_who_left(): void
    {
        config(['kdtc.realtime' => ['url' => 'http://live.test', 'key' => 'k1']]);
        Http::fake(['live.test/*' => Http::response('', 204)]);
        [$a, $b, $x] = [$this->person(), $this->person(), $this->person()];
        $c = $this->direct($a, $b);
        $this->say($a, $c, 'Shalom')->assertOk();
        Http::assertSent(fn ($r) => $r->url() === 'http://live.test/publish' && $r->hasHeader('X-Key', 'k1') && $r['event'] === 'message' && collect($r['to'])->sort()->values()->all() === [$a->id, $b->id] && $r['data']['text'] === 'Shalom');
        $this->postJson('/api/realtime/left', ['id' => $x->id])->assertNotFound();
        $this->postJson('/api/realtime/left', ['id' => $x->id], ['X-Key' => 'k1'])->assertOk();
        $this->assertNotNull($x->fresh()->last_seen);
    }

    public function test_opening_one_notice_leaves_the_others_new(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        Notice::send([$a->id, $b->id], 'One', 'Moja', 'home', 'task');
        Notice::send($a->id, 'Two', 'Mbili', 'home', 'task');
        [$one, $two] = Notice::where('user_id', $a->id)->orderBy('id')->pluck('id');
        $new = fn ($u) => Notice::where('user_id', $u->id)->whereNull('read_at')->count();
        $this->actingAs($b)->postJson('/api/notices/read', ['id' => $two])->assertOk();   // not theirs
        $this->assertSame([2, 1], [$new($a), $new($b)]);
        $this->actingAs($a)->postJson('/api/notices/read', ['id' => $one])->assertOk();
        $this->assertNull(Notice::find($two)->read_at);
        $this->postJson('/api/notices/read')->assertOk();
        $this->assertSame([0, 1], [$new($a), $new($b)]);
    }

    public function test_administrators_and_the_member_see_where_an_account_was_used(): void
    {
        config(['kdtc.places' => base_path('node_modules/@ip-location-db/dbip-city-mmdb')]);
        [$a, $admin] = [$this->person('member', ['phone' => '+255712345678']), $this->person('admin')];
        $phone = ['User-Agent' => 'Mozilla/5.0 (Linux; Android 10; K) Chrome/159.0.0.0 Mobile Safari/537.36'];
        $from = fn ($ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip]);
        $from('41.222.176.1')->postJson('/api/login', ['phone' => $a->phone, 'password' => 'nenosiri1'], $phone)->assertOk();
        $this->getJson('/api/state', $phone);   // the same day and place: nothing new
        $this->assertSame(1, \App\Models\LoginRecord::where('user_id', $a->id)->count());
        $from('8.8.8.8')->getJson('/api/state', $phone);
        $this->travel(1)->days();
        $from('10.1.2.3')->getJson('/api/state', $phone);
        $rows = $this->getJson('/api/my-logins')->assertOk()->json();
        $this->assertSame([[null, 'visit'], ['US', 'visit'], ['TZ', 'login']], array_map(fn ($r) => [$r['country'], $r['kind']], $rows));
        $this->assertSame('Android, Chrome', $rows[0]['device']);
        $this->getJson('/api/logins')->assertForbidden();
        $this->getJson("/api/logins/{$admin->id}")->assertForbidden();
        $this->actingAs($admin)->getJson('/api/logins')->assertOk()->assertDontSee('41.222');
        $this->getJson("/api/logins/{$a->id}")->assertOk()->assertJsonCount(3);
        $this->travel(91)->days();
        app(\App\Services\Daily::class)->run(true);
        $this->assertSame(0, \App\Models\LoginRecord::where('user_id', $a->id)->count());
    }

    public function test_the_place_of_a_phone_only_with_consent_and_rounded(): void
    {
        [$a, $young, $admin] = [$this->person(), $this->person(), $this->person('admin')];
        MemberDetail::updateOrCreate(['user_id' => $young->id], ['age_group' => 'u18']);
        $at = ['lat' => -8.531234, 'lng' => 33.434321];
        $this->actingAs($a)->postJson('/api/my-place', $at)->assertForbidden();
        $this->postJson('/api/my-place', $at + ['agree' => true])->assertOk()->assertJsonPath('state.me.place', 'on');
        $this->postJson('/api/my-place', $at)->assertOk();
        $this->assertSame(1, \App\Models\LoginRecord::where('user_id', $a->id)->count());
        $row = collect($this->actingAs($admin)->getJson('/api/logins')->json())->firstWhere('id', $a->id);
        $this->assertSame(['town' => 'Chunya', 'region' => 'Mbeya', 'country' => 'TZ', 'km' => 1, 'lat' => -8.53, 'lng' => 33.43], $row['last']['gps']);
        $this->actingAs($a)->postJson('/api/my-place', ['lat' => -6.17, 'lng' => 35.74])->assertOk();   // moved
        $this->assertSame('Dodoma', $this->getJson('/api/my-logins')->json('0.gps.town'));
        $this->deleteJson('/api/my-place')->assertOk()->assertJsonPath('state.me.place', 'ask');
        $this->assertSame(0, \App\Models\LoginRecord::whereNotNull('gps_lat')->count());
        $this->actingAs($young)->getJson('/api/state')->assertJsonPath('state.me.place', 'no');
        $this->postJson('/api/my-place', $at + ['agree' => true])->assertForbidden();
    }

    public function test_a_question_from_the_short_journey_reaches_member_care(): void
    {
        [$a, $admin, $other] = [$this->person(), $this->person('admin'), $this->person()];
        $this->postJson('/api/safari/question', ['question' => 'Je, naweza kusamehewa?'])->assertUnauthorized();
        $this->actingAs($a)->postJson('/api/safari/question', ['question' => 'Je, naweza kusamehewa?', 'stop' => 3])->assertOk();
        $this->postJson('/api/safari/question', ['question' => 'Na nikianguka tena?'])->assertOk();
        $rows = \App\Models\FollowUp::where('user_id', $a->id)->get();
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('kusamehewa', $rows[0]->note);
        $this->assertStringContainsString('nikianguka', $rows[0]->note);
        $this->assertSame(2, Notice::where('user_id', $admin->id)->where('page', 'care')->count());
        $this->assertSame(0, Notice::where('text_en', 'like', '%kusamehewa%')->count());
        $this->assertSame(0, Notice::where('user_id', $other->id)->count());
    }

    public function test_someone_who_prays_in_the_short_journey_is_welcomed(): void
    {
        [$a, $old, $admin] = [$this->person(), $this->person(), $this->person('admin')];
        $told = fn () => Notice::where('user_id', $admin->id)->where('text_en', 'like', '%has received Jesus%')->count();
        $yes = ['saved' => 'yes', 'saved_when' => now()->format('Y-m'), 'saved_ready' => null];
        $this->actingAs($old)->putJson('/api/about/salvation', ['saved_when' => '2003'] + $yes)->assertOk();   // only says when it was
        $this->assertSame(0, $told());
        $this->actingAs($a)->putJson('/api/about/salvation', $yes + ['prayed' => true])->assertOk();           // never answered before
        $this->assertSame(1, $told());
        $this->putJson('/api/about/salvation', $yes + ['prayed' => true])->assertOk();
        $this->assertSame(1, $told());
    }

    public function test_an_administrator_changes_the_words_of_the_short_journey(): void
    {
        $new = ['texts' => ['stop1.title' => ['New', 'Mpya']], 'questions' => [['q' => ['A?', 'B?'], 'a' => ['a', 'b'], 'words' => ['neno']]]];
        $this->actingAs($this->person())->putJson('/api/safari/words', $new)->assertForbidden();
        $this->actingAs($this->person('admin'))->putJson('/api/safari/words', $new)->assertOk();
        $this->getJson('/api/public/safari')->assertOk()->assertJsonPath('texts', ['stop1.title' => ['New', 'Mpya']])->assertJsonPath('questions.0.q.1', 'B?');
        $this->putJson('/api/safari/words', ['texts' => ['stop1.title' => ['New', '']], 'questions' => null])->assertStatus(422);
        $this->putJson('/api/safari/words', ['texts' => ['other' => ['a', 'b']], 'questions' => null])->assertStatus(422);
        $this->putJson('/api/safari/words', ['texts' => [], 'questions' => null])->assertOk();
        $this->assertNull($this->getJson('/api/public/safari')->json('questions'));
    }

    public function test_someone_asks_to_be_saved_and_the_result_is_in_the_salvation_report(): void
    {
        [$a, $old, $admin, $helper] = [$this->person(), $this->person(), $this->person('admin'), $this->person()];
        \App\Models\MemberDetail::create(['user_id' => $old->id, 'saved' => 'yes', 'saved_when' => '2001']);
        // a visitor
        $me = ['name' => 'Neema Mgeni', 'phone' => '0754 111 222', 'email' => 'neema@k.test', 'region' => 'Mbeya', 'call_time' => 'evening', 'note' => 'Familia yangu'];
        $this->postJson('/api/public/safari/yes', $me)->assertStatus(422)->assertJsonValidationErrors('agree');
        $this->postJson('/api/public/safari/yes', ['phone' => '12', 'agree' => true] + $me)->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson('/api/public/safari/yes', $me + ['agree' => true])->assertOk()->assertJsonMissingPath('state');
        $this->postJson('/api/public/safari/yes', $me + ['agree' => true])->assertOk();
        $this->postJson('/api/public/safari/finished', ['was_saved' => true])->assertOk();
        $guest = \App\Models\FollowUp::sole();
        $this->assertSame([null, '+255754111222', 'evening'], [$guest->user_id, $guest->guest_phone, $guest->call_time]);
        // a day and a time of their own
        $on = now()->addDays(2)->toDateString();
        $this->postJson('/api/public/safari/yes', ['call_time' => 'chosen', 'agree' => true] + $me)->assertStatus(422)->assertJsonValidationErrors(['call_on', 'call_at']);
        $this->postJson('/api/public/safari/yes', ['call_time' => 'chosen', 'call_on' => now()->toDateString(), 'call_at' => '00:00', 'agree' => true] + $me)->assertStatus(422)->assertJsonValidationErrors('call_at');
        $this->postJson('/api/public/safari/yes', ['call_time' => 'chosen', 'call_on' => $on, 'call_at' => '16:30', 'agree' => true] + $me)->assertOk();
        $this->assertStringContainsString('saa 10:30 jioni', $guest->fresh()->when('sw'));
        $this->assertStringContainsString('at 4:30 PM', $guest->fresh()->when('en'));
        // members
        $this->actingAs($a)->postJson('/api/public/safari/yes', ['call_time' => 'any'])->assertOk()->assertJsonPath('state.me.about.saved_ready', 'yes');
        $this->postJson('/api/public/safari/finished', ['was_saved' => false])->assertOk();
        $this->postJson('/api/public/safari/finished', ['was_saved' => false])->assertOk();
        $this->actingAs($old)->postJson('/api/public/safari/finished', ['was_saved' => false])->assertOk();
        $this->assertSame(3, \DB::table('journey_ends')->count());
        $this->assertSame(2, \DB::table('journey_ends')->where('was_saved', true)->count());
        // member care: administrators, and the one it was given to, see the contact
        $rows = collect($this->actingAs($admin)->getJson('/api/care')->assertOk()->json('follow_ups'))->keyBy('name');
        $this->assertTrue($rows['Neema Mgeni']['guest']);
        $this->assertSame(['+255754111222', 'neema@k.test', $on, '16:30'], [$rows['Neema Mgeni']['phone'], $rows['Neema Mgeni']['email'], $rows['Neema Mgeni']['call_on'], $rows['Neema Mgeni']['call_at']]);
        $care = $this->person('member', ['department_id' => \App\Models\Department::where('kind', 'welfare')->value('id'), 'position' => 'assistant']);
        $theirs = collect($this->actingAs($care)->getJson('/api/care')->assertOk()->json('follow_ups'))->keyBy('name')['Neema Mgeni'];
        $this->assertSame([null, null], [$theirs['phone'], $theirs['email']]);   // not given to them
        $this->actingAs($admin);
        $this->putJson("/api/care/{$guest->id}", ['assigned_to' => $helper->id])->assertOk();
        $this->assertSame(1, Notice::where('user_id', $helper->id)->where('text_en', 'like', '%Neema Mgeni%4:30 PM%255754111222%')->count());
        $this->actingAs($helper)->postJson("/api/care/{$guest->id}/finish", ['outcome' => 'Tumeomba'])->assertStatus(422)->assertJsonValidationErrors('result');
        $this->postJson("/api/care/{$guest->id}/finish", ['result' => 'saved'])->assertOk();
        $mine = \App\Models\FollowUp::where('user_id', $a->id)->sole();
        $this->postJson("/api/care/{$mine->id}/finish", ['result' => 'saved'])->assertForbidden();
        $this->actingAs($admin)->postJson("/api/care/{$mine->id}/finish", ['result' => 'talking'])->assertOk();
        $this->assertSame('no', $a->details()->value('saved'));
        $this->postJson("/api/care/{$mine->id}/finish", ['result' => 'saved'])->assertOk();
        $this->assertSame('yes', $a->details()->value('saved'));
        // the report, twice
        $q = '?from='.now()->startOfYear()->toDateString().'&to='.now()->toDateString();
        $d = $this->getJson("/api/analytics/salvation$q")->assertOk()->assertJsonPath('received.total', 2)->assertJsonPath('sum.visitors', 1)->assertJsonPath('sum.ends', ['saved' => 2, 'saved_members' => 1, 'others' => 1])->assertJsonPath('sum.standing.saved', 2);
        $this->assertStringNotContainsString('Neema', $d->getContent());
        $this->getJson('/api/kdtc-report?type=year&year='.now()->year.'&number=1')->assertOk()->assertJsonPath('figures.salvation.received', 2)->assertJsonPath('figures.salvation.waiting', 0);
        foreach (['analytics.docx'.$q.'&sections=salvation', 'analytics.xlsx'.$q.'&sections=salvation', 'kdtc-report.docx?type=year&number=1&parts=salvation&year='.now()->year] as $file) {
            $this->get("/export/$file")->assertOk();
        }
        $this->getJson('/api/growth/analysis');
        $this->actingAs($a)->getJson("/api/analytics/salvation$q")->assertForbidden();
    }

    public function test_a_visitor_asks_a_question_and_then_registers(): void
    {
        $this->get('/safari')->assertOk()->assertSee('og:image', false)->assertSee('/share/safari.jpg', false);
        $this->person('admin');
        $ask = ['question' => 'Je, naweza kusamehewa?', 'name' => 'Neema Mgeni', 'phone' => '0754111222'];
        $this->postJson('/api/public/safari/question', $ask)->assertStatus(422)->assertJsonValidationErrors('agree');
        $this->postJson('/api/public/safari/question', $ask + ['agree' => true])->assertOk()->assertJsonMissingPath('state');
        $row = \App\Models\FollowUp::sole();
        $this->assertSame('wants to talk to someone about salvation', $row->why('en'));
        $this->assertStringContainsString('kusamehewa', $row->note);
        $this->postJson('/api/public/safari/yes', ['call_time' => 'any', 'agree' => true] + $ask)->assertOk();
        $this->assertSame('is ready to be saved', $row->fresh()->why('en'));
        $this->postJson('/api/register', ['name' => 'Neema Mgeni', 'phone' => '0754 111 222', 'region' => 'Mbeya', 'church' => 'KDTC', 'password' => 'secret-123', 'agree' => true, 'profession' => 'Mwalimu', 'children' => 0, 'district' => 'Chunya', 'ward' => 'Chunya', 'street' => 'A', 'baptised' => 'yes', 'church_role' => 'sina', 'needs' => ['word'], 'free' => ['sunday'], 'heard' => 'friend', 'contact_name' => 'Mama', 'contact_phone' => '0755000999', 'saved' => 'no', 'saved_ready' => 'yes', 'gender' => 'female', 'age_group' => '25-34', 'marital' => 'married', 'education' => 'degree', 'work' => 'business'])->assertOk();
        $this->assertSame(\App\Models\User::where('name', 'Neema Mgeni')->value('id'), \App\Models\FollowUp::sole()->user_id);
    }

    public function test_the_records_behind_a_figure_follow_the_permissions(): void
    {
        $dept = \App\Models\Department::orderBy('id')->pluck('id');
        [$a, $admin, $lead] = [$this->person('member', ['name' => 'Asha Siri', 'department_id' => $dept[0]]), $this->person('admin'), $this->person('leader', ['department_id' => $dept[0], 'position' => 'leader'])];
        $fund = \App\Models\Fund::value('id');
        foreach ([[$a->id, 5000], [$admin->id, 7000]] as [$id, $n]) {
            \App\Models\Contribution::create(['user_id' => $id, 'payer_name' => 'x', 'fund_id' => $fund, 'amount' => $n, 'method' => 'Cash', 'paid_on' => now()->toDateString(), 'status' => 'confirmed']);
        }
        \App\Models\PrayerRequest::create(['user_id' => $a->id, 'body' => 'Siri yangu', 'visibility' => 'team']);
        \App\Models\FollowUp::create(['user_id' => $a->id, 'reason' => 'salvation', 'note' => 'Maneno ya siri', 'created_by' => $a->id]);
        $q = '?from='.now()->startOfYear()->toDateString().'&to='.now()->toDateString();

        // a member: only their own
        $this->actingAs($a)->getJson("/api/source/my_gifts$q")->assertOk()->assertJsonPath('figure', 5000)->assertJsonCount(1, 'rows');
        foreach (['income', 'members', 'saving', 'tasks', 'nothing'] as $kind) {
            $this->getJson("/api/source/$kind$q")->assertForbidden();
        }
        // the leader of one department: that one, and no other
        $this->actingAs($lead)->getJson("/api/source/team$q&by[department]={$dept[0]}")->assertOk()->assertJsonPath('figure', 2);
        $this->getJson("/api/source/team$q&by[department]={$dept[1]}")->assertForbidden();
        $this->getJson("/api/source/spent$q")->assertForbidden();
        // administrator: everything, but never the words of a prayer or who asked for it
        $this->actingAs($admin)->getJson("/api/source/income$q")->assertOk()->assertJsonPath('figure', 12000)->assertSee('Asha Siri');
        $this->getJson("/api/source/income$q&by[fund]=$fund&by[method]=Cash")->assertOk()->assertJsonPath('figure', 12000);
        $this->assertStringNotContainsString('Siri', $this->getJson("/api/source/prayers$q")->assertOk()->assertJsonPath('figure', 1)->getContent());
        $this->assertStringNotContainsString('Maneno', $this->getJson("/api/source/saving$q")->assertOk()->assertJsonPath('figure', 1)->assertSee('Asha Siri')->getContent());
        // someone who only reads the KDTC report sees amounts and numbers, not names
        $l = \App\Models\Leadership::create(['name_sw' => 'Msomaji', 'name_en' => 'Reader', 'permissions' => ['report']]);
        $reader = $this->person('leader', ['leadership_id' => $l->id]);
        $this->actingAs($reader)->getJson("/api/source/income$q")->assertOk()->assertJsonPath('figure', 12000)->assertDontSee('Asha');
        $this->getJson("/api/source/saving$q")->assertOk()->assertJsonPath('hidden', true)->assertJsonPath('figure', 1)->assertJsonCount(0, 'rows');
        $this->getJson("/api/source/givers$q")->assertOk()->assertJsonPath('hidden', true)->assertDontSee('Asha');
        // every kind works
        $this->actingAs($admin);
        foreach (\App\Services\Sources::open($admin->fresh()) as $kind) {
            $kind === 'came' || $this->getJson("/api/source/$kind$q")->assertOk()->assertJsonStructure(['figure', 'unit', 'rows']);
        }
    }
}
