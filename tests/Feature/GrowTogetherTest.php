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
        [$admin, $lead, $m, $x] = [$this->person('admin'), $this->person(), $this->person(), $this->person()];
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
}
