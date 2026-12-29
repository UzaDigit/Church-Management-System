<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\FollowUp;
use App\Models\Fund;
use App\Models\Project;
use App\Models\StudyClass;
use App\Models\User;
use App\Support\Choices;
use App\Support\Operating;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** System setup: lists people choose from, working rules, and the plan of the ten weeks. */
class SetupListsTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSeeder::class);
        $this->withHeader('X-Locale', 'en');
    }

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role).' '.$this->n, 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh();
    }

    private function items(string $list): array { return collect($this->getJson('/api/settings/choices')->json('lists'))->firstWhere('key', $list)['items']; }

    private function change(string $list, array $items) { return $this->putJson("/api/settings/choices/$list", ['items' => array_map(fn ($i) => array_intersect_key($i, array_flip(['key', 'sw', 'en', 'off'])), $items)]); }

    public function test_kinds_of_projects_are_set_by_the_administrator(): void
    {
        $this->actingAs($this->person())->getJson('/api/settings/choices')->assertForbidden();
        $this->actingAs($this->person('admin'));
        $items = $this->items('natures');
        $this->assertSame(['operations', 'other'], [$items[0]['key'], end($items)['key']]);
        $items[0]['en'] = 'Running costs';
        $items[] = ['key' => null, 'sw' => 'Umisheni', 'en' => 'Missions', 'off' => false];
        $this->change('natures', $items)->assertOk();
        $new = collect($this->items('natures'))->firstWhere('en', 'Missions')['key'];
        $form = ['name_sw' => 'Safari ya Kigoma', 'name_en' => 'Kigoma', 'fund_id' => Fund::first()->id, 'budget' => null, 'is_open' => true];
        $this->postJson('/api/projects', ['nature' => 'unknown'] + $form)->assertJsonValidationErrors('nature');
        $this->postJson('/api/projects', ['nature' => $new] + $form)->assertOk();
        $project = Project::latest('id')->first();

        // In use: it cannot be removed, but it can be switched off, and the old project keeps it.
        $items = $this->items('natures');
        $this->change('natures', array_filter($items, fn ($i) => $i['key'] !== $new))->assertJsonValidationErrors('items');
        $this->change('natures', array_map(fn ($i) => ['off' => $i['key'] === $new] + $i, $items))->assertOk();
        $this->postJson('/api/projects', ['nature' => $new] + $form)->assertJsonValidationErrors('nature');
        $this->putJson("/api/projects/{$project->id}", ['nature' => $new, 'budget' => 5000] + $form)->assertOk();
        $this->assertSame('Missions', Choices::word('natures', $new, 'en'));

        // What the system came with, or uses itself, stays.
        $this->change('natures', array_slice($items, 1))->assertJsonValidationErrors('items');
        $this->change('natures', array_map(fn ($i) => ['off' => $i['key'] === 'other'] + $i, $items))->assertJsonValidationErrors('items');
        $this->change('natures', [...$items, ['key' => null, 'sw' => 'ujenzi', 'en' => 'X', 'off' => false]])->assertJsonValidationErrors('items.'.count($items).'.sw');
        $this->putJson('/api/settings/choices/nothing', ['items' => $items])->assertNotFound();
        $this->get('/export/statement.docx?type=month&year=2026&number=12')->assertOk();
    }

    public function test_the_other_lists_are_followed_by_their_forms(): void
    {
        $admin = $this->person('admin');
        $member = $this->person();
        $this->actingAs($admin);
        foreach (['methods' => 'T-Pesa', 'care' => 'Hospital', 'testimonies' => 'Work', 'conditions' => 'Lent out', 'umbrellas' => 'Another council', 'equipment' => 'Whiteboard', 'heart' => 'Elderly'] as $list => $name) {
            $this->change($list, [...$this->items($list), ['key' => null, 'sw' => $name, 'en' => $name, 'off' => false]])->assertOk();
        }
        $key = fn ($list) => array_key_last(Choices::all()[$list]);
        $this->assertSame('T-Pesa', $key('methods'));   // receipts show the name itself
        $this->postJson('/api/accounts', ['name' => 'Simu mpya', 'method' => 'T-Pesa', 'holder' => 'KDTC', 'number' => '123', 'opening_balance' => 0, 'opening_on' => now()->toDateString(), 'is_open' => true, 'for_giving' => true])->assertOk();
        $this->postJson('/api/care', ['user_id' => $member->id, 'reason' => $key('care')])->assertOk();
        $this->assertSame($key('care'), FollowUp::latest('id')->value('reason'));
        $this->postJson('/api/assets', ['name' => 'Kiti', 'quantity' => 1, 'condition' => $key('conditions')])->assertOk();
        $this->assertSame(1, Asset::count());
        $this->postJson('/api/testimonies', ['title' => 'T', 'body' => str_repeat('Mungu ni mwema sana. ', 10), 'category' => $key('testimonies'), 'name_display' => 'first', 'public_consent' => false, 'show_photo' => false])->assertOk();
        $this->assertArrayHasKey($key('heart'), $this->getJson('/api/calling')->json('tags.heart'));
        $public = $this->getJson('/api/state')->json('state.public.choices');
        $this->assertSame('Another council', end($public['umbrellas'])['en']);
    }

    public function test_working_rules_and_who_graduates(): void
    {
        $this->actingAs($this->person('admin'));
        [$six, $seven, $busy] = [$this->person(), $this->person(), $this->person()];
        $six->setWeeks(6);
        $seven->setWeeks(7);
        $this->assertSame([false, true], [(bool) $six->completed_on, (bool) $seven->completed_on]);
        $this->putJson('/api/settings/rules', ['rules' => ['graduate_weeks' => 11]])->assertJsonValidationErrors('rules.graduate_weeks');
        $this->putJson('/api/settings/rules', ['rules' => ['growth_low' => 4.2]])->assertJsonValidationErrors('rules.growth_low');   // above "strong"
        $this->putJson('/api/settings/rules', ['rules' => ['unknown' => 1]])->assertJsonValidationErrors('rules');

        $this->putJson('/api/settings/rules', ['rules' => ['graduate_weeks' => 8, 'testimony_min' => 10]])->assertOk();
        $seven->refresh()->setWeeks(7);
        $this->assertNotNull($seven->fresh()->completed_on);   // a graduate stays one
        $new = $this->person();
        $new->setWeeks(7);
        $this->assertNull($new->fresh()->completed_on);

        $this->putJson('/api/settings/rules', ['rules' => ['graduate_weeks' => 6]])->assertOk()->assertJsonPath('state.public.rules.graduate_weeks', 6);
        $this->assertNotNull($six->fresh()->completed_on);
        $this->assertNotNull($six->fresh()->certificate);
        $this->assertSame(10, Operating::get('testimony_min'));
        $this->getJson('/api/state')->assertJsonPath('state.public.testimony_words.min', 10);
        $seven->fresh()->setWeeks(3);
        $this->assertNull($seven->fresh()->completed_on);      // a correction to fewer weeks still takes it away
    }

    public function test_the_plan_of_the_ten_weeks(): void
    {
        $this->actingAs($this->person('admin'));
        $plan = $this->getJson('/api/settings/choices')->assertJsonCount(6, 'plans')->assertJsonCount(10, 'plans.0.lessons')->json('plans.0.lessons');
        $this->assertSame('Genesis 1:27', $plan[0]['verse_en']);
        $plan[2]['title_en'] = 'Christ makes us new';
        $plan[3]['verse_en'] = 'John 19:28';
        $this->putJson('/api/settings/lessons', ['lessons' => $plan])->assertOk();
        $this->putJson('/api/settings/lessons', ['lessons' => array_slice($plan, 1)])->assertJsonValidationErrors('lessons');
        $class = StudyClass::create(['name' => 'Safari', 'kind' => 'journey', 'starts_on' => now()->toDateString(), 'is_open' => true, 'enrolling' => true]);
        $weeks = collect($this->getJson('/api/public/classes')->assertOk()->json('classes'))->firstWhere('name', 'Safari')['weeks'];
        $this->assertSame(['Christ makes us new', null], [$weeks[2]['title_en'], $weeks[2]['picture']]);   // the ready picture has the old topic on it
        $this->assertSame(['John 19:28', '/weeks/sw-4.jpg'], [$weeks[3]['verse_en'], $weeks[3]['picture']]);
    }

    public function test_the_lessons_of_every_ready_class_are_changed_in_one_place(): void
    {
        $class = StudyClass::create(['name' => 'Baraka', 'kind' => 'training', 'ready' => 'baraka', 'starts_on' => StudyClass::LATER, 'is_open' => true]);
        $this->actingAs($this->person())->putJson('/api/settings/lessons/baraka', [])->assertForbidden();
        $this->actingAs($this->person('admin'));
        $get = fn () => collect($this->getJson('/api/settings/choices')->json('plans'))->firstWhere('key', 'baraka')['lessons'];
        $came = $plan = $get();
        $plan[0]['title_sw'] = 'Maana ya baraka';
        $plan[1]['about'] = 'Maelezo mapya';
        $plan[1]['verse'] = null;
        $this->putJson('/api/settings/lessons/baraka', ['lessons' => $plan])->assertOk();
        $this->putJson('/api/settings/lessons/haipo', ['lessons' => $plan])->assertNotFound();
        $week = fn (int $n) => collect($this->getJson('/api/public/classes')->json('classes'))->firstWhere('id', $class->id)['weeks'][$n];
        $this->assertSame(['Maana ya baraka', null], [$week(0)['title_sw'], $week(0)['picture']]);
        $this->assertSame(['Maelezo mapya', null, '/weeks/baraka/sw-2.jpg'], [$week(1)['about'], $week(1)['verse'], $week(1)['picture']]);
        $this->putJson('/api/settings/lessons/baraka', ['lessons' => $came])->assertOk();
        $this->assertSame([], \App\Models\Setting::read('series')['baraka']);
        $this->assertSame('/weeks/baraka/sw-1.jpg', $week(0)['picture']);   // the old topic is back, and so is its poster
    }

    public function test_funds_and_the_like_are_closed_or_deleted(): void
    {
        $member = $this->person();
        $this->actingAs($member)->deleteJson('/api/setup/funds/1')->assertForbidden();
        $this->actingAs($this->person('admin'));
        $this->postJson('/api/funds', ['name_sw' => 'Kosa', 'name_en' => 'Mistake', 'goal' => null, 'is_open' => true, 'is_campaign' => false])->assertOk();
        $wrong = Fund::latest('id')->first();
        $this->deleteJson("/api/setup/funds/{$wrong->id}")->assertOk();
        $this->assertNull(Fund::find($wrong->id));
        $this->postJson('/api/records-bin/'.\App\Models\DeletedRecord::first()->id)->assertOk();   // it can come back
        $this->assertNotNull(Fund::find($wrong->id));

        $used = Project::first()->fund_id;
        $this->deleteJson("/api/setup/funds/$used")->assertStatus(409);
        $this->postJson("/api/setup/funds/$used/switch", ['on' => false])->assertOk();
        $gift = ['fund_id' => $used, 'amount' => 5000, 'method' => 'M-Pesa', 'reference' => 'ZZ1', 'paid_on' => now()->toDateString()];
        $this->postJson('/api/contributions', $gift)->assertJsonValidationErrors('fund_id');
        $this->postJson("/api/setup/funds/$used/switch", ['on' => true])->assertOk();
        $this->postJson('/api/contributions', $gift)->assertOk();

        $last = Fund::orderByDesc('id')->pluck('id');
        foreach ($last->skip(1) as $id) {
            $this->postJson("/api/setup/funds/$id/switch", ['on' => false])->assertOk();
        }
        $this->postJson("/api/setup/funds/{$last[0]}/switch", ['on' => false])->assertStatus(409);   // one stays open

        $department = \App\Models\Department::first();
        $member->update(['department_id' => $department->id]);
        $this->deleteJson("/api/setup/departments/{$department->id}")->assertStatus(409);
        $this->postJson("/api/setup/departments/{$department->id}/switch", ['on' => false])->assertNotFound();
        $this->deleteJson('/api/setup/projects/'.Project::latest('id')->value('id'))->assertOk();
    }
}
