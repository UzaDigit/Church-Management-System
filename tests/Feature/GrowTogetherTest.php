<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Department;
use App\Models\Duty;
use App\Models\HomeGroup;
use App\Models\Mentorship;
use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\TestResult;
use App\Models\User;
use App\Services\ClassTest;
use App\Services\Reminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One-to-one discipleship, home groups, the test of a class and the serving roster. */
class GrowTogetherTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 1000;

    private function person(string $role = 'member', array $more = []): User { return User::create($more + ['name' => ucfirst($role).' '.$this->n, 'phone' => '+25571100'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh(); }

    private function said(User $u, string $page): int { return Notice::where('user_id', $u->id)->where('page', $page)->count(); }

    public function test_one_person_walks_with_another(): void
    {
        [$admin, $a, $b, $c] = [$this->person('admin'), $this->person(), $this->person(), $this->person()];
        $this->actingAs($b)->postJson('/api/mentors/ask', ['on' => true])->assertOk();
        $this->getJson('/api/mentors')->assertJsonPath('asked', true)->assertJsonPath('mentor', null);
        $this->assertSame(1, $this->said($admin, 'mentors'));
        $this->postJson('/api/mentors', ['disciple_id' => $b->id, 'mentor_id' => $a->id])->assertForbidden();
        $this->getJson('/api/mentors/all')->assertForbidden();

        $this->actingAs($admin)->getJson('/api/mentors/all')->assertJsonPath('alone.0.id', $b->id);   // the one who asked comes first
        $this->postJson('/api/mentors', ['disciple_id' => $b->id, 'mentor_id' => $b->id])->assertJsonValidationErrors('mentor_id');
        $this->postJson('/api/mentors', ['disciple_id' => $b->id, 'mentor_id' => $a->id])->assertOk();
        $this->postJson('/api/mentors', ['disciple_id' => $c->id, 'mentor_id' => $b->id])->assertOk();
        $this->postJson('/api/mentors', ['disciple_id' => $a->id, 'mentor_id' => $c->id])->assertJsonValidationErrors('mentor_id');   // a circle
        $this->assertSame(1, Mentorship::where('disciple_id', $b->id)->count());
        $m = Mentorship::firstWhere('disciple_id', $b->id);

        // only the mentor writes; the prayer points stay between the two
        $row = ['met_on' => now()->toDateString(), 'way' => 'person', 'topic' => 'Maombi', 'prayer' => 'Siri yetu', 'next_step' => 'Soma Yohana 3', 'next_on' => now()->addDay()->toDateString()];
        $this->postJson("/api/mentors/{$m->id}/meetings", $row)->assertForbidden();
        $this->actingAs($a)->postJson("/api/mentors/{$m->id}/meetings", ['met_on' => now()->addDay()->toDateString()] + $row)->assertJsonValidationErrors('met_on');
        $this->postJson("/api/mentors/{$m->id}/meetings", $row)->assertOk();
        $this->getJson('/api/mentors')->assertJsonPath('disciples.0.meetings.0.prayer', 'Siri yetu')->assertJsonPath('disciples.0.phone', $b->phone);
        $this->actingAs($b)->getJson('/api/mentors')->assertJsonPath('mentor.meetings.0.prayer', 'Siri yetu')->assertJsonPath('mentor.next_step', 'Soma Yohana 3')->assertJsonPath('disciples.0.name', $c->name);
        $this->actingAs($c)->assertStringNotContainsString('Siri yetu', $this->getJson('/api/mentors')->getContent());
        $seen = $this->actingAs($admin)->getJson('/api/mentors/all')->assertOk();
        $this->assertStringNotContainsString('Siri yetu', $seen->getContent());
        $this->assertStringContainsString('Maombi', $seen->getContent());

        // reminded once, then again only when it goes quiet
        $before = $this->said($a, 'discipleship');
        app(Reminders::class)->run();
        app(Reminders::class)->run();
        $this->assertSame($before + 1, $this->said($a, 'discipleship'));
        $this->travel(30)->days();
        app(Reminders::class)->run();
        app(Reminders::class)->run();
        $this->assertSame($before + 2, $this->said($a, 'discipleship'));
        $this->getJson('/api/mentors/all')->assertJsonPath('pairs.0.quiet', true);

        // another mentor: the first walk stays in the story
        $d = $this->person();
        $this->actingAs($admin)->postJson('/api/mentors', ['disciple_id' => $b->id, 'mentor_id' => $d->id])->assertOk();
        $this->assertSame('changed', $m->fresh()->ended_why);
        $this->actingAs($a)->postJson("/api/mentors/{$m->id}/meetings", $row)->assertStatus(409);
        $new = Mentorship::running()->firstWhere('disciple_id', $b->id);
        $this->actingAs($b)->postJson("/api/mentors/{$new->id}/end", ['why' => 'grown'])->assertForbidden();
        $this->actingAs($d)->postJson("/api/mentors/{$new->id}/end", ['why' => 'grown'])->assertOk();
        $this->getJson('/api/mentors')->assertJsonCount(1, 'past');
    }

    public function test_home_groups(): void
    {
        [$admin, $lead, $m, $x] = [$this->person('admin'), $this->person('leader'), $this->person(), $this->person()];
        $data = ['name' => 'Kikundi cha Sinza', 'leader_id' => $lead->id, 'area' => 'Sinza', 'place' => 'Nyumba namba 12', 'weekday' => now()->subDays(3)->dayOfWeek, 'start_time' => '18:00'];
        $this->actingAs($lead)->postJson('/api/home-groups', $data)->assertForbidden();
        $this->actingAs($admin)->postJson('/api/home-groups', $data)->assertOk();
        $this->postJson('/api/home-groups', ['name' => 'Cha pili', 'leader_id' => null] + $data)->assertOk();
        [$g, $second] = HomeGroup::orderBy('id')->get();
        // the house and the names only for those inside
        $out = $this->actingAs($m)->getJson('/api/home-groups')->assertJsonCount(2, 'groups')->getContent();
        $this->assertStringNotContainsString('namba 12', $out);
        $this->assertStringNotContainsString($lead->phone, $out);
        $this->postJson("/api/home-groups/{$second->id}/join", ['in' => true])->assertOk();
        $this->postJson("/api/home-groups/{$g->id}/join", ['in' => true])->assertOk();
        $this->assertSame([0, 1], [$second->people()->count(), $g->people()->count()]);
        $this->assertStringContainsString('namba 12', $this->getJson('/api/home-groups')->getContent());
        $this->assertSame(2, $this->said($lead, 'home-groups'));

        $meet = ['met_on' => now()->subDays(3)->toDateString(), 'held' => true, 'topic' => 'Imani', 'visitors' => 2, 'saved' => 1, 'ids' => [$m->id, $x->id]];
        $this->putJson("/api/home-groups/{$g->id}/meeting", $meet)->assertForbidden();
        $this->travel(7)->days();
        app(Reminders::class)->run();
        app(Reminders::class)->run();
        $this->assertSame(3, $this->said($lead, 'home-groups'));
        $this->assertSame(1, $this->actingAs($lead)->getJson('/api/state')->json('state.counts.groups'));
        $meet['met_on'] = now()->subDays(3)->toDateString();
        $this->putJson("/api/home-groups/{$g->id}/meeting", $meet)->assertOk();
        $this->putJson("/api/home-groups/{$g->id}/meeting", ['topic' => 'Imani hai'] + $meet)->assertOk();   // the same day again
        $this->getJson('/api/home-groups')->assertJsonPath('groups.1.late', false)->assertJsonPath('groups.1.meetings.0.ids', [$m->id])->assertJsonPath('groups.1.meetings.0.topic', 'Imani hai')->assertJsonPath('groups.1.usual', 3);
        $this->actingAs($admin)->deleteJson("/api/home-groups/{$g->id}")->assertStatus(409);
        $this->deleteJson("/api/home-groups/{$second->id}")->assertOk();
        $this->putJson("/api/home-groups/{$g->id}/members", ['ids' => [$x->id]])->assertOk();
        $this->assertSame([$x->id], $g->people()->pluck('users.id')->all());
        $this->assertSame(1, $g->meetings()->first()->people()->count());
    }

    /** Members who live far apart: a group of a region, which agrees where to meet, with its own chat. */
    public function test_a_group_of_a_region_agrees_where_to_meet(): void
    {
        [$admin, $lead, $m, $far] = [$this->person('admin'), $this->person('leader'), $this->person(), $this->person('leader')];
        foreach ([[$lead, 'Mbeya', 'Chunya'], [$m, 'Mbeya', 'Rungwe'], [$far, 'Mwanza', 'Ilemela']] as [$u, $region, $district]) {
            $u->update(['region' => $region]);
            \App\Models\MemberDetail::updateOrCreate(['user_id' => $u->id], ['district' => $district]);
        }
        $this->actingAs($admin)->getJson('/api/home-groups')->assertJsonPath('regions.0.region', 'Mbeya')->assertJsonPath('regions.0.alone', 2);
        $this->postJson('/api/home-groups', ['name' => 'KDTC Mbeya'])->assertJsonValidationErrors('area');
        $this->postJson('/api/home-groups', ['name' => 'KDTC Mbeya', 'region' => 'Mbeya', 'leader_id' => $lead->id, 'weekday' => null, 'fill' => true])->assertOk();
        $g = HomeGroup::first();
        $this->assertSame(['Mbeya', null], [$g->area, $g->weekday]);
        $this->assertEqualsCanonicalizing([$lead->id, $m->id], $g->people()->pluck('users.id')->all());
        $this->assertFalse($g->isLate());
        // its chat has the same people, and the leader leads it
        $in = fn ($g) => \App\Models\Participant::where('conversation_id', $g->fresh()->conversation_id)->pluck('role', 'user_id')->all();
        $this->assertEquals([$lead->id => 'leader', $m->id => 'member'], $in($g));
        $this->actingAs($far)->getJson('/api/home-groups')->assertJsonMissingPath('groups.0.chat')->assertJsonMissingPath('groups.0.plans')->assertJsonPath('regions', []);
        $this->postJson("/api/home-groups/{$g->id}/plans", $p = ['place' => 'Kwa Mama Neema, Mwanjelwa', 'meets_on' => now()->addDays(5)->toDateString(), 'start_time' => '16:00'])->assertForbidden();
        // any member proposes, others say yes, only the leader confirms
        $this->actingAs($m)->postJson("/api/home-groups/{$g->id}/plans", ['meets_on' => now()->subDay()->toDateString()] + $p)->assertJsonValidationErrors('meets_on');
        $this->postJson("/api/home-groups/{$g->id}/plans", $p)->assertOk();
        $this->postJson("/api/home-groups/{$g->id}/plans", ['place' => 'Shuleni'] + $p)->assertOk();
        [$one, $two] = $g->plans()->orderBy('id')->get();
        $this->putJson("/api/home-groups/{$g->id}/plans/{$one->id}/choose")->assertForbidden();
        $this->actingAs($lead)->putJson("/api/home-groups/{$g->id}/plans/{$one->id}/come", ['in' => true])->assertOk();
        $this->putJson("/api/home-groups/{$g->id}/plans/{$two->id}/choose")->assertOk();
        $this->putJson("/api/home-groups/{$g->id}/plans/{$one->id}/choose")->assertOk();   // the other one of that day is free again
        $this->assertSame([true, false], [(bool) $one->fresh()->chosen_at, (bool) $two->fresh()->chosen_at]);
        $this->actingAs($m)->deleteJson("/api/home-groups/{$g->id}/plans/{$one->id}")->assertForbidden();
        $this->deleteJson("/api/home-groups/{$g->id}/plans/{$two->id}")->assertOk();
        $this->getJson('/api/home-groups')->assertJsonPath('groups.0.plans.0.chosen', true)->assertJsonCount(2, 'groups.0.plans.0.names');
        // reminded once the day before; afterwards the leader is asked to write who came
        $before = $this->said($m, 'home-groups');
        $this->travel(4)->days();
        app(Reminders::class)->run();
        app(Reminders::class)->run();
        $this->assertSame($before + 1, $this->said($m, 'home-groups'));
        $this->travel(2)->days();
        $this->assertTrue($g->fresh()->isLate());
        // leaving, joining, another leader and closing reach the chat
        $this->actingAs($m)->postJson("/api/home-groups/{$g->id}/join", ['in' => false])->assertOk();
        $this->actingAs($far)->postJson("/api/home-groups/{$g->id}/join", ['in' => true])->assertOk();
        $this->assertEquals([$lead->id => 'leader', $far->id => 'member'], $in($g));
        $this->actingAs($admin)->putJson("/api/home-groups/{$g->id}", ['name' => 'KDTC Mbeya', 'region' => 'Mbeya', 'leader_id' => $far->id, 'weekday' => null, 'is_open' => false])->assertOk();
        $this->assertEquals([$lead->id => 'member', $far->id => 'leader'], $in($g));
        $this->assertNotNull($g->fresh()->conversation->archived_at);
        $this->getJson('/api/chat/admin')->assertJsonPath('groups.0.home', true);
        // moving a person takes them out of the first chat
        $this->postJson('/api/home-groups', ['name' => 'Cha pili', 'area' => 'Sinza', 'weekday' => 3, 'start_time' => '18:00'])->assertOk();
        $this->putJson('/api/home-groups/'.HomeGroup::max('id').'/members', ['ids' => [$lead->id]])->assertOk();
        $this->assertEquals([$far->id => 'leader'], $in($g));
    }

    /** Ten from one region: the system makes the group and its chat, and adds whoever comes later. */
    public function test_the_system_makes_the_group_of_a_region(): void
    {
        $admin = $this->person('admin');
        $all = collect(range(1, 9))->map(fn () => tap($this->person())->update(['region' => 'Mbeya']));
        foreach (range(1, 10) as $x) {
            $this->person()->update(['region' => 'Nje ya Tanzania']);
        }
        $this->assertSame(0, HomeGroup::count());
        $waiting = $this->person();
        $waiting->update(['status' => 'pending', 'region' => 'Mbeya']);
        $this->assertSame(0, HomeGroup::count());   // not a member yet
        $waiting->update(['status' => 'active']);
        $g = HomeGroup::sole();
        $this->assertSame(['KDTC Mbeya', 'Mbeya', null, 10], [$g->name, $g->region, $g->weekday, $g->people()->count()]);
        $in = fn () => \App\Models\Participant::where('conversation_id', $g->fresh()->conversation_id)->pluck('user_id')->all();
        $this->assertCount(10, $in());
        $this->assertSame([1, 1], [$this->said($admin, 'home-groups'), $this->said($all[0], 'home-groups')]);
        // the eleventh is added at once
        $late = $this->person();
        $late->update(['region' => 'Mbeya']);
        $this->assertContains($late->id, $in());
        $this->assertSame([1, 1], [$this->said($all[0], 'home-groups'), $this->said($late, 'home-groups')]);
        // moved to another region: out of the group and its chat; back again: in
        $late->update(['region' => 'Mwanza']);
        $this->assertNotContains($late->id, $in());
        $late->update(['region' => 'Mbeya']);
        $this->assertContains($late->id, $in());
        // whoever left, or was taken out, stays out; whoever chose another group stays there
        $this->actingAs($all[0])->postJson("/api/home-groups/{$g->id}/join", ['in' => false])->assertOk();
        $this->actingAs($admin)->putJson("/api/home-groups/{$g->id}/members", ['ids' => $g->people()->pluck('users.id')->reject(fn ($id) => $id === $all[1]->id)->values()->all()])->assertOk();
        $this->postJson('/api/home-groups', ['name' => 'Sinza', 'area' => 'Sinza', 'weekday' => 3, 'start_time' => '18:00'])->assertOk();
        $this->actingAs($all[2])->postJson('/api/home-groups/'.HomeGroup::max('id').'/join', ['in' => true])->assertOk();
        app(Reminders::class)->run();
        $this->assertSame([], array_intersect([$all[0]->id, $all[1]->id, $all[2]->id], $g->people()->pluck('users.id')->all()));
        // closed by an administrator, it is not made again; it cannot be deleted
        $this->actingAs($admin)->deleteJson("/api/home-groups/{$g->id}")->assertStatus(409);
        $this->getJson('/api/home-groups')->assertJsonPath('from', 10);
        $g->update(['is_open' => false]);
        $this->person()->update(['region' => 'Mbeya']);
        $this->assertSame([1, 8], [HomeGroup::where('region', 'Mbeya')->count(), $g->people()->count()]);
    }

    /** Guardians are leaders, only an administrator appoints them, and one may have several groups. */
    public function test_one_leader_guards_many_groups(): void
    {
        [$admin, $lead, $other, $m] = [$this->person('admin'), $this->person('leader'), $this->person('leader'), $this->person()];
        [$a, $b, $c] = collect(['Mbeya', 'Mwanza', 'Dodoma'])->map(fn ($r) => HomeGroup::create(['name' => "KDTC $r", 'area' => $r, 'region' => $r]))->all();
        $put = fn ($who, $ids) => $this->putJson('/api/home-groups/guardian', ['leader_id' => $who->id, 'ids' => $ids]);
        $this->actingAs($lead);
        $put($lead, [$a->id])->assertForbidden();
        $this->actingAs($admin);
        $put($m, [$a->id])->assertJsonValidationErrors('leader_id');
        $this->putJson("/api/home-groups/{$a->id}", ['name' => 'KDTC Mbeya', 'region' => 'Mbeya', 'leader_id' => $m->id])->assertJsonValidationErrors('leader_id');
        $put($lead, [$a->id, $b->id])->assertOk();
        $this->assertSame([$lead->id, $lead->id, null], HomeGroup::orderBy('id')->pluck('leader_id')->all());
        $this->assertSame(2, $this->said($lead, 'home-groups'));
        $this->assertSame([true, true], collect($this->actingAs($lead)->getJson('/api/home-groups')->json('groups'))->where('leading', true)->pluck('can_lead')->all());
        // the other leader takes one of them, and the chat follows
        $this->actingAs($admin);
        $put($other, [$b->id, $c->id])->assertOk();
        $put($lead, [])->assertOk();
        $this->assertSame([null, $other->id, $other->id], HomeGroup::orderBy('id')->pluck('leader_id')->all());
        $this->assertSame([$other->id => 'leader'], \App\Models\Participant::where('conversation_id', $b->fresh()->conversation_id)->pluck('role', 'user_id')->all());
    }

    public function test_the_test_before_a_class_is_compared_with_the_one_after(): void
    {
        [$admin, $s, $late] = [$this->person('admin'), $this->person(), $this->person()];
        $class = StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'ready' => 'wito', 'starts_on' => now()->addDays(30)->toDateString(), 'lessons' => 10, 'is_open' => true, 'enrolling' => true])->fresh();
        $class->students()->attach([$s->id, $late->id]);
        $url = "/api/classes/{$class->id}/pretest";
        $this->actingAs($s)->getJson($url)->assertForbidden();   // not open yet
        $this->putJson($url, ['open' => true])->assertForbidden();
        $this->actingAs($admin)->putJson($url, ['open' => true])->assertOk();
        $this->assertSame(1, Notice::where('user_id', $s->id)->where('text_sw', 'like', 'Kabla ya Wito%')->count());
        $bank = collect($this->getJson("/api/classes/{$class->id}/test/all")->json('questions'))->keyBy('sw');
        $fill = fn (array $sheet, int $good) => array_map(fn ($q, $i) => collect($q['answers'])->search(fn ($a) => ($a['sw'] === $bank[$q['sw']]['answers_sw'][0]) === ($i < $good)), $sheet['questions'], array_keys($sheet['questions']));

        $this->actingAs($s)->getJson('/api/classes')->assertJsonPath('classes.0.test.pre.now', true);
        $sheet = $this->getJson($url)->assertOk()->json();
        $this->assertCount(20, $sheet['questions']);
        $r = $this->postJson($url, ['version' => $sheet['version'], 'answers' => $fill($sheet, 8)])->assertOk()->assertJsonPath('result.percent', 40)->json('result');
        $this->assertSame($bank[$sheet['questions'][19]['sw']]['answers_sw'][0], $r['rows'][19]['right'][0]);   // the answers are shown at once
        $this->postJson($url, ['version' => $sheet['version'], 'answers' => $fill($sheet, 20)])->assertStatus(409);   // once
        $this->getJson($url)->assertJsonPath('questions', [])->assertJsonPath('mine.percent', 40);
        // the administrator sees the mark before the class at once, with everyone still to come
        $rows = $this->actingAs($admin)->getJson('/api/class-comparison')->assertOk()->assertJsonPath('0.taken', 1)->json('0.blocks.1.rows');
        $this->assertSame([$s->name, 40, '–', '–', '–', 0], $rows[0]);
        $this->assertCount(2, $rows);
        // the test after the class is opened and closed from the same page, without its questions
        $this->putJson("/api/classes/{$class->id}/test/open", ['open' => true])->assertOk();
        $this->getJson('/api/class-comparison')->assertJsonPath('0.test_open', true)->assertJsonPath('0.students', 2);
        $this->putJson("/api/classes/{$class->id}/test/open", ['open' => false])->assertOk();
        $this->assertFalse((bool) $class->fresh()->test_open);
        $this->actingAs($s)->putJson("/api/classes/{$class->id}/test/open", ['open' => true])->assertForbidden();
        // the questions with their answers, the results and the comparison are only for an administrator, also when someone teaches the class
        $teacher = $this->person('leader');
        $class->update(['teacher_id' => $teacher->id]);
        $class->weeks()->where('week', 2)->update(['teacher_id' => $late->id]);
        foreach ([$teacher, $late, $s] as $who) {
            $this->actingAs($who)->getJson("/api/classes/{$class->id}/test/all")->assertForbidden();
            $this->getJson('/api/class-comparison')->assertForbidden();
            $this->get("/export/class-comparison/{$class->id}.docx")->assertForbidden();
            $this->assertStringNotContainsString('taken_n', $this->getJson('/api/classes')->getContent());
        }
        // one lesson does not close it, two do; the home page offers it while it can be taken
        app(\App\Services\ClassProgress::class)->mark($class, 1, $late, true);
        $this->actingAs($late)->getJson($url)->assertOk();
        $this->getJson('/api/state')->assertJsonPath('state.my_tests.0.pre', true);
        app(\App\Services\ClassProgress::class)->mark($class, 2, $late, true);
        $this->getJson('/api/state')->assertJsonPath('state.my_tests', []);
        $this->actingAs($late)->getJson($url)->assertForbidden();

        $test = "/api/classes/{$class->id}/test";
        $class->update(['test_open' => true]);
        $this->actingAs($admin)->postJson("/api/classes/{$class->id}/weeks/10/activate", ['active' => true])->assertOk();
        $after = $this->actingAs($s)->getJson($test)->assertOk()->json();
        $this->assertSame([], array_intersect(array_column($sheet['questions'], 'sw'), array_column($after['questions'], 'sw')));   // other questions
        $this->postJson($test, ['version' => $after['version'], 'answers' => $fill($after, 14)])->assertJsonPath('growth.before', 40)->assertJsonPath('growth.after', 70)->assertJsonPath('growth.change', 30);
        $again = $this->getJson($test)->json();
        $this->postJson($test, ['version' => $again['version'], 'answers' => $fill($again, 20)])->assertJsonPath('growth.after', 70)->assertJsonPath('growth.best', 100);   // still the first try
        $this->assertCount(10, $this->getJson($test)->json('growth.lessons'));

        $report = $this->actingAs($admin)->getJson("$test/all")->assertJsonPath('students.0.before', 40)->json('growth');
        $this->assertSame(['improved', 'students', 'attempts', 'lessons'], array_column($report, 'key'));
        $this->assertSame([$s->name, 40, 70, '+30', 100, 2], $report[1]['rows'][0]);
        $this->assertSame([['Pre-Test', 40, '–'], ['Attempt 1', 70, 'Not yet'], ['Attempt 2', 100, 'Passed']], array_map(fn ($r) => [$r[1][0], $r[2], is_array($r[3]) ? $r[3][0] : $r[3]], $report[2]['rows']));
        $this->get("/export/class-comparison/{$class->id}.docx")->assertOk();
        $this->actingAs($s)->get("/export/class-comparison/{$class->id}.docx")->assertForbidden();
        $block = app(\App\Services\Together::class)->improved(now()->toImmutable()->subDay(), now()->toImmutable());
        $this->assertSame([['Wito', 'Wito'], 1, 40, 70, '+30', 1], $block['rows'][0]);
        $this->assertSame([], app(\App\Services\Together::class)->improved(now()->toImmutable()->subDays(9), now()->toImmutable()->subDays(2))['rows']);
    }

    public function test_ready_questions_cover_every_lesson(): void
    {
        foreach (['journey', ...array_keys(config('series.classes'))] as $key) {
            $this->assertCount(10, config("tests.$key"), $key);
            foreach (config("tests.$key") as $lesson) {
                $this->assertGreaterThanOrEqual(4, count($lesson));   // twice what one try asks, so the next one brings others
                foreach ($lesson as $q) {
                    $this->assertCount(4, array_filter($q));
                    $this->assertSame([3, 3], [count(array_unique($q[2])), count(array_unique($q[3]))], $q[0]);
                }
            }
        }
    }

    public function test_the_test_of_a_class(): void
    {
        [$admin, $s, $out] = [$this->person('admin'), $this->person(), $this->person()];
        $class = StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'ready' => 'wito', 'starts_on' => now()->toDateString(), 'lessons' => 10, 'is_open' => true, 'enrolling' => true])->fresh();
        $class->students()->attach($s->id);
        $url = "/api/classes/{$class->id}/test";
        $this->actingAs($s)->getJson($url)->assertForbidden();
        $this->getJson("$url/all")->assertForbidden();
        $this->putJson($url, ['questions' => [], 'open' => true])->assertForbidden();

        $all = $this->actingAs($admin)->getJson("$url/all")->assertOk()->assertJsonCount(40, 'questions')->assertJsonPath('missing', [])->assertJsonPath('pass', 75)->json('questions');
        // one lesson without a question: it does not open
        $this->putJson($url, ['questions' => array_values(array_filter($all, fn ($q) => $q['week'] !== 4)), 'open' => true])->assertJsonValidationErrors('open');
        $this->putJson($url, ['questions' => $all, 'open' => true])->assertOk();
        $this->actingAs($s)->getJson($url)->assertForbidden();   // not before the last lesson
        $this->getJson('/api/classes')->assertJsonPath('classes.0.test.now', false);
        $this->actingAs($admin)->postJson("/api/classes/{$class->id}/weeks/10/activate", ['active' => true])->assertOk();
        $this->assertSame(1, Notice::where('user_id', $s->id)->where('text_sw', 'like', 'Jaribio la%')->count());

        $this->actingAs($out)->getJson($url)->assertForbidden();
        $sheet = $this->actingAs($s)->getJson($url)->assertOk()->assertJsonPath('mine', null)->json();
        $this->assertCount(20, $sheet['questions']);
        $bank = collect($all)->keyBy('sw');
        $this->assertSame(array_fill_keys(range(1, 10), 2), collect($sheet['questions'])->countBy(fn ($q) => $bank[$q['sw']]['week'])->sortKeys()->all());   // every lesson
        $this->assertSame(['answers', 'en', 'sw'], collect($sheet['questions'][0])->keys()->sort()->values()->all());
        $this->assertSame($sheet['questions'], $this->getJson($url)->json('questions'));   // opened again before it is sent: the same sheet
        $fill = fn (array $sheet, int $good) => array_map(fn ($q, $i) => collect($q['answers'])->search(fn ($a) => ($a['sw'] === $bank[$q['sw']]['answers_sw'][0]) === ($i < $good)), $sheet['questions'], array_keys($sheet['questions']));
        $this->assertGreaterThan(1, count(array_unique($fill($sheet, 20))));   // the right one is not always in the same place

        $this->postJson($url, ['version' => $sheet['version'], 'answers' => array_slice($fill($sheet, 20), 0, 19)])->assertJsonValidationErrors('answers');
        $this->postJson($url, ['version' => 'old', 'answers' => $fill($sheet, 20)])->assertStatus(409);
        $r = $this->postJson($url, ['version' => $sheet['version'], 'answers' => $fill($sheet, 14)])->assertOk()->json('result');
        $this->assertSame([70, false, 14, 20], [$r['percent'], $r['passed'], $r['right'], $r['total']]);
        $this->assertArrayNotHasKey('right', $r['rows'][19]);   // he will try again, so the right answer is not told
        $this->postJson($url, ['version' => $sheet['version'], 'answers' => $fill($sheet, 20)])->assertStatus(409);   // a sheet is used once

        // the next try: none of the questions before, still every lesson
        $second = $this->getJson($url)->assertJsonPath('mine.percent', 70)->json();
        $this->assertSame([], array_intersect(array_column($sheet['questions'], 'sw'), array_column($second['questions'], 'sw')));
        $this->assertCount(10, collect($second['questions'])->map(fn ($q) => $bank[$q['sw']]['week'])->unique());
        $this->postJson($url, ['version' => $second['version'], 'answers' => $fill($second, 3)])->assertOk()->assertJsonPath('result.best', 70)->assertJsonPath('result.percent', 15);
        $third = $this->getJson($url)->json();
        $r = $this->postJson($url, ['version' => $third['version'], 'answers' => $fill($third, 15)])->assertOk()->json('result');
        $this->assertSame([75, true, 3], [$r['percent'], $r['passed'], $r['tries']]);
        $this->assertSame($bank[$third['questions'][19]['sw']]['answers_sw'][0], $r['rows'][19]['right'][0]);
        $this->getJson($url)->assertJsonPath('questions', [])->assertJsonPath('mine.passed', true);
        $this->postJson($url, ['version' => $third['version'], 'answers' => $fill($third, 1)])->assertStatus(409);
        $this->actingAs($admin)->getJson("$url/all")->assertJsonPath('students.0.best', 75)->assertJsonPath('students.0.passed', true)->assertJsonPath('students.0.tries', 3);
        $this->assertSame(1, TestResult::count());
        // the questions never travel with the class itself
        $this->assertStringNotContainsString('answers_sw', $this->actingAs($s)->getJson('/api/classes')->getContent());
        $this->assertStringNotContainsString('answers_sw', $this->getJson('/api/public/classes')->getContent());

        // a class of its own has no questions until someone writes them
        $own = StudyClass::create(['name' => 'Yetu', 'kind' => 'training', 'starts_on' => now()->toDateString(), 'lessons' => 2, 'is_open' => true])->fresh();
        $this->assertSame([1, 2], app(ClassTest::class)->missing($own));
    }

    public function test_the_serving_roster(): void
    {
        [$admin, $a, $b] = [$this->person('admin'), $this->person(), $this->person()];
        $this->seed(\Database\Seeders\CoreSeeder::class);
        app(\App\Services\WeeklySchedule::class)->fill(0, 60);
        $this->actingAs($admin);
        [$one, $two] = Activity::whereNotNull('weekly_session_id')->where('starts_on', '>', now()->toDateString())->orderBy('starts_on')->get()->groupBy('weekly_session_id')->first()->take(2)->all();
        $this->actingAs($a)->postJson("/api/activities/{$one->id}/duties", ['role' => 'preach', 'user_id' => $b->id])->assertForbidden();
        $this->actingAs($admin)->postJson("/api/activities/{$one->id}/duties", ['role' => 'dance', 'user_id' => $b->id])->assertJsonValidationErrors('role');
        foreach ([['preach', $a], ['usher', $b]] as [$role, $u]) {
            $this->postJson("/api/activities/{$one->id}/duties", ['role' => $role, 'user_id' => $u->id])->assertOk();
        }
        $this->postJson("/api/activities/{$one->id}/duties", ['role' => 'preach', 'user_id' => $a->id])->assertJsonValidationErrors('user_id');
        $duty = Duty::firstWhere('user_id', $a->id);
        $this->actingAs($b)->postJson("/api/duties/{$duty->id}/answer", ['yes' => true])->assertForbidden();
        $this->assertSame(1, $this->actingAs($a)->getJson('/api/state')->json('state.counts.roster'));
        $this->postJson("/api/duties/{$duty->id}/answer", ['yes' => false, 'reason' => 'Nitasafiri'])->assertOk();
        $this->assertSame(1, $this->said($admin, 'roster'));
        // others see who serves, not why someone cannot
        $this->assertStringNotContainsString('Nitasafiri', $this->actingAs($b)->getJson('/api/duties')->assertOk()->getContent());
        $this->getJson('/api/duties')->assertJsonPath('people', []);
        $this->actingAs($admin)->postJson("/api/activities/{$two->id}/duties/copy")->assertOk();
        $this->assertSame([2, null], [Duty::where('activity_id', $two->id)->count(), Duty::where('activity_id', $two->id)->first()->answer]);
        $this->postJson("/api/activities/{$two->id}/duties/copy")->assertOk();
        $this->assertSame(2, Duty::where('activity_id', $two->id)->count());

        Duty::where('activity_id', $two->id)->delete();
        $this->travelTo($one->starts_on.' 08:00');
        $was = [$this->said($a, 'roster'), $this->said($b, 'roster')];
        app(Reminders::class)->run();
        app(Reminders::class)->run();
        $this->assertSame([$was[0], $was[1] + 1], [$this->said($a, 'roster'), $this->said($b, 'roster')]);   // not to the one who said no
        // someone who serves hears when the event is cancelled
        $this->actingAs($admin)->deleteJson("/api/activities/{$one->id}")->assertOk();
        $this->assertSame(1, $this->said($b, 'activities'));
        $this->getJson('/api/records/duties')->assertOk();
        $this->getJson('/api/records/home_groups')->assertOk();
        $this->getJson('/api/records/mentorships')->assertOk();
    }

    public function test_graduating_needs_the_lessons_and_the_test(): void
    {
        [$admin, $seven, $six, $paper] = [$this->person('admin'), $this->person(), $this->person(), $this->person()];
        foreach ([['kind' => 'training', 'ready' => 'baraka'], ['kind' => 'journey']] as $kind) {
            $class = StudyClass::create($kind + ['name' => 'Darasa', 'starts_on' => now()->subDays(60)->toDateString(), 'lessons' => 10, 'is_open' => true])->fresh();
            $class->students()->attach([$seven->id, $six->id]);
            $class->weeks()->where('week', '<', 10)->update(['activated_at' => now()]);
            $this->actingAs($admin);
            foreach (range(1, 7) as $n) {
                $this->putJson("/api/classes/{$class->id}/week", ['week' => $n, 'ids' => $n < 7 ? [$seven->id, $six->id] : [$seven->id]])->assertOk();
            }
            $told = Notice::where('user_id', $admin->id)->where('text_sw', 'like', '%jaribio lake halijafunguliwa%')->count();
            $this->postJson("/api/classes/{$class->id}/weeks/10/activate", ['active' => true])->assertOk();
            $this->assertSame($told + 1, Notice::where('user_id', $admin->id)->where('text_sw', 'like', '%jaribio lake halijafunguliwa%')->count());
            $done = fn (User $u) => $class->isJourney() ? $u->fresh()->completed_on !== null : $class->graduates()->whereKey($u->id)->exists();
            $this->assertFalse($done($seven));   // the lessons alone are not enough
            $class->update(['test_open' => true]);
            foreach ([[$seven, 14, false], [$seven, 20, true], [$six, 20, false]] as [$who, $good, $graduates]) {
                $sheet = $this->actingAs($who)->getJson("/api/classes/{$class->id}/test")->assertOk()->json();
                $bank = collect(app(ClassTest::class)->questions($class->fresh()))->keyBy('sw');
                $this->postJson("/api/classes/{$class->id}/test", ['version' => $sheet['version'], 'answers' => array_map(fn ($q, $i) => collect($q['answers'])->search(fn ($a) => ($a['sw'] === $bank[$q['sw']]['answers_sw'][0]) === ($i < $good)), $sheet['questions'], array_keys($sheet['questions']))])->assertOk();
                $this->assertSame($graduates, $done($who));
            }
            // the test alone is not enough either; the seventh lesson completes it
            $this->actingAs($admin)->putJson("/api/classes/{$class->id}/week", ['week' => 8, 'ids' => [$six->id]])->assertOk();
            $this->assertTrue($done($six));
        }
        $this->assertSame(4, \App\Models\Certificate::whereNull('revoked_at')->count());
        // someone trained before the system, entered by hand, has no test to take
        $paper->setWeeks(10);
        $this->assertNotNull($paper->fresh()->completed_on);
    }

    public function test_a_lower_pass_mark_lets_those_who_have_it_graduate(): void
    {
        [$admin, $s] = [$this->person('admin'), $this->person()];
        $class = StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'ready' => 'wito', 'starts_on' => now()->subDays(60)->toDateString(), 'lessons' => 10, 'is_open' => false, 'test_open' => true])->fresh();
        $class->students()->attach($s->id);
        foreach ($class->weeks()->where('week', '<=', 7)->pluck('id') as $id) {
            \Illuminate\Support\Facades\DB::table('class_attendance')->insert(['class_week_id' => $id, 'user_id' => $s->id, 'created_at' => now()]);
        }
        TestResult::create(['study_class_id' => $class->id, 'user_id' => $s->id, 'best' => 70, 'last' => 60, 'tries' => 2, 'result' => []]);
        $this->actingAs($admin)->putJson('/api/settings/rules', ['rules' => ['test_pass' => 70]])->assertOk();
        $this->assertTrue($class->graduates()->whereKey($s->id)->exists());
    }

    public function test_the_reports_hold_all_of_it(): void
    {
        $this->seed(\Database\Seeders\CoreSeeder::class);
        [$admin, $a, $b, $c] = [$this->person('admin'), $this->person(), $this->person(), $this->person()];
        $first = Mentorship::create(['mentor_id' => $a->id, 'disciple_id' => $b->id, 'started_on' => now()->subDays(40)->toDateString()]);
        Mentorship::create(['mentor_id' => $b->id, 'disciple_id' => $c->id, 'started_on' => now()->toDateString()])->meetings()->create(['met_on' => now()->toDateString(), 'way' => 'phone', 'topic' => 'Imani', 'prayer' => 'Siri kubwa']);
        $g = HomeGroup::create(['name' => 'Sinza', 'leader_id' => $a->id, 'area' => 'Sinza', 'place' => 'Nyumba namba 12', 'weekday' => 3, 'start_time' => '18:00']);
        $g->people()->attach([$b->id, $c->id]);
        $g->meetings()->create(['met_on' => now()->toDateString(), 'visitors' => 3, 'saved' => 2])->people()->attach([$b->id, $c->id]);
        $event = Activity::create(['title_sw' => 'Ibada', 'title_en' => 'Service', 'starts_on' => now()->toDateString(), 'department_id' => Department::first()->id]);
        foreach ([[$b, 'preach', 'yes'], [$c, 'usher', 'no'], [$a, 'usher', null]] as [$u, $role, $answer]) {
            Duty::create(['activity_id' => $event->id, 'user_id' => $u->id, 'role' => $role, 'answer' => $answer]);
        }
        $class = StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'ready' => 'wito', 'starts_on' => now()->toDateString(), 'lessons' => 10, 'is_open' => true]);
        $this->passes($b, $class->id);
        TestResult::create(['study_class_id' => $class->id, 'user_id' => $c->id, 'best' => 40, 'last' => 40, 'tries' => 3, 'result' => [['week' => 4, 'ok' => false, 'sw' => 'x', 'en' => 'x', 'mine' => null, 'right' => ['a', 'a']]]]);
        \App\Models\Budget::create(['year' => now()->year, 'department_id' => Department::first()->id, 'amount' => 500000]);

        $key = 'type=quarter&year='.now()->year.'&number='.now()->quarter;
        $r = $this->actingAs($admin)->getJson("/api/kdtc-report?$key");
        $f = $r->assertOk()->json('figures');
        $card = fn (array $block) => array_column($block['cards'], 2, 0);
        [$walk, $groups, $serve] = array_map($card, $f['together']);
        $this->assertSame([2, 2, 1, 1, 1], [$walk['Members with a mentor'], $walk['Mentors'], $walk['Meetings in this period'], $walk['Disciples who now disciple others'], $walk['Not met for long']]);
        $this->assertSame([1, 2, 1, 5, 3, 2], array_values($groups));
        $this->assertSame([3, 2, 1, 1], array_values($serve));
        $this->assertSame([2, 1, 60], array_slice(array_values($card($f['tests'][0])), 0, 3));
        $this->assertSame(500000, $f['budget'][0]['rows'][0][1]);
        $this->assertStringNotContainsString('Siri kubwa', $r->getContent());
        $this->assertStringNotContainsString('namba 12', $r->getContent());

        // the records behind each figure give the same number
        [$from, $to] = [$f['from'], $f['to']];
        foreach ([...$f['together'], ...$f['tests']] as $block) {
            foreach ($block['cards'] as [$en, , $value, $source]) {
                if ($source) {
                    $seen = app(\App\Services\Sources::class)->build($source[0], $source[1], \Carbon\CarbonImmutable::parse($from), \Carbon\CarbonImmutable::parse($to), $admin);
                    $this->assertSame($value, $seen['figure'], $en);
                }
            }
        }
        $at = \Carbon\CarbonImmutable::now();
        $d = app(\App\Services\Analytics::class)->build('together', $at->startOfMonth(), $at->endOfMonth(), $admin);
        $this->assertSame([1, 5, 2], [$d['met']['total'], $d['came']['total'], $d['served']['total']]);
        $parts = array_map(fn ($s) => app(\App\Services\Analytics::class)->build($s, $at->startOfMonth(), $at->endOfMonth(), $admin), ['together' => 'together', 'discipleship' => 'discipleship', 'community' => 'community']);
        foreach (['docx', 'excel'] as $way) {
            $file = tempnam(sys_get_temp_dir(), 'x');
            app(\App\Documents\AnalyticsDocument::class)->$way(json_decode(json_encode($parts), true), $file);
            $this->assertGreaterThan(2000, filesize($file));
        }
        $this->assertGreaterThan(5000, strlen($this->get("/export/kdtc-report.docx?$key")->assertOk()->streamedContent() ?: ''));
        // a department hears how often its people served
        $b->update(['department_id' => Department::first()->id]);
        $this->assertSame(1, app(\App\Services\Together::class)->served(Department::first()->id, $at->startOfMonth(), $at->endOfMonth()));
    }

    public function test_the_test_before_a_class_opens_by_itself_a_week_before_until_it_is_switched(): void
    {
        $this->travelTo('2026-12-30 09:00');
        [$admin, $s] = [$this->person('admin'), $this->person()];
        $class = StudyClass::create(['name' => 'Wito', 'kind' => 'training', 'ready' => 'wito', 'starts_on' => '2027-01-10', 'lessons' => 10, 'is_open' => true, 'enrolling' => true])->fresh();
        $class->students()->attach($s->id);
        $url = "/api/classes/{$class->id}/pretest";
        $told = fn () => Notice::where('user_id', $s->id)->where('text_sw', 'like', 'Kabla ya Wito%')->count();
        $day = function (string $on) { $this->travelTo("$on 09:00"); app(ClassTest::class)->tellOpened(); };

        $day('2027-01-02');
        $this->actingAs($s)->getJson($url)->assertForbidden();
        $this->getJson('/api/classes')->assertJsonPath('classes.0.test.pre.day', '2027-01-03');
        $this->assertSame(0, $told());
        $day('2027-01-03');
        $day('2027-01-04');
        $this->assertSame(1, $told());   // once, although the work is done every day
        $this->getJson($url)->assertOk();
        $this->assertSame([true], array_column($this->getJson('/api/state')->json('state.my_tests'), 'pre'));
        // the switch wins, until it is made automatic again
        $this->actingAs($admin)->putJson($url, ['open' => false])->assertOk();
        $this->getJson('/api/class-comparison')->assertJsonPath('0.pre_open', false)->assertJsonPath('0.pre_own', true);
        $day('2027-01-05');
        $this->actingAs($s)->getJson($url)->assertForbidden();
        $this->actingAs($admin)->putJson($url, ['open' => null])->assertOk();
        $this->getJson('/api/class-comparison')->assertJsonPath('0.pre_open', true)->assertJsonPath('0.pre_own', false);
        // moved to later: closed again. Without dates, or with a lesson that has no question, it never opens by itself
        $class->fresh()->update(['starts_on' => '2027-03-01']);
        $this->assertFalse(app(ClassTest::class)->preOpen($class->fresh()));
        $this->assertNull($class->fresh()->pre_told_on);
        $class->fresh()->update(['starts_on' => StudyClass::LATER]);
        $this->assertFalse(app(ClassTest::class)->preOpen($class->fresh()));
        $class->fresh()->update(['starts_on' => '2027-01-06', 'test' => [['week' => 1, 'sw' => 'S', 'en' => null, 'answers_sw' => ['a', 'b'], 'answers_en' => [null, null]]]]);
        $this->assertFalse(app(ClassTest::class)->preOpen($class->fresh()));
    }

    public function test_a_teacher_finds_every_class_they_teach_on_the_home_page(): void
    {
        $teacher = $this->person(); $other = $this->person();
        $make = fn ($name, $days, $more = []) => StudyClass::create($more + ['name' => $name, 'kind' => 'training', 'starts_on' => now()->addDays($days)->toDateString(), 'lessons' => 10, 'is_open' => true, 'enrolling' => true, 'teacher_id' => $teacher->id]);
        $late = $make('Kerygma', 60); $make('Wito', 10)->students()->attach($other->id); $make('Safari', 30, ['kind' => 'journey']);
        $make('Iliyoisha', 5, ['is_open' => false]); $make('Ya mwingine', 6, ['teacher_id' => $other->id]);
        $make('Bila tarehe', 0, ['starts_on' => StudyClass::LATER, 'teacher_id' => null])->weeks()->where('week', 1)->firstOrFail()->update(['teacher_id' => $teacher->id]);

        $mine = collect($this->actingAs($teacher)->getJson('/api/state')->assertOk()->json('state.my_teaching'));
        $this->assertSame(['Wito', 'Safari', 'Kerygma', 'Bila tarehe'], $mine->pluck('name')->all());
        $this->assertSame([1, 0, 0, 0], $mine->pluck('students')->all());
        $this->assertSame([true, true, true, false], $mine->pluck('main')->all());
        $this->assertSame($late->fresh()->starts_on, $mine[2]['starts_on']);
        $this->assertNull($mine[3]['starts_on']);
        $this->assertSame(['Ya mwingine'], collect($this->actingAs($other)->getJson('/api/state')->json('state.my_teaching'))->pluck('name')->all());
    }

    public function test_the_journey_is_on_the_home_page_only_of_those_who_are_in_it(): void
    {
        $class = StudyClass::create(['name' => 'Safari', 'kind' => 'journey', 'starts_on' => now()->addDays(5)->toDateString(), 'lessons' => 10, 'is_open' => true, 'enrolling' => true]);
        $shown = fn (User $u) => $this->actingAs($u->fresh())->getJson('/api/state')->assertOk()->json('state.in_journey');
        [$out, $in, $done] = [$this->person(), $this->person(), $this->person('member', ['weeks_completed' => 10])];
        $class->students()->attach($in->id);
        $this->assertSame([false, true, true], [$shown($out), $shown($in), $shown($done)]);
    }
}
