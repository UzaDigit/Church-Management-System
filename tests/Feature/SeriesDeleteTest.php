<?php

namespace Tests\Feature;

use App\Models\MediaSeries;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeriesDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_series_is_deleted_alone_or_with_its_lessons(): void
    {
        $this->seed();
        [$admin, $member] = array_map(fn ($role, $n) => User::create(['name' => $role, 'phone' => "+25571100070$n", 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh(), ['admin', 'member'], [1, 2]);
        $make = function (string $name) use ($admin) {
            $s = MediaSeries::create(['title' => $name, 'user_id' => $admin->id]);
            Resource::create(['title' => "$name 1", 'kind' => 'link', 'url' => 'https://example.org', 'user_id' => $admin->id, 'series_id' => $s->id, 'part' => 1]);

            return $s;
        };
        [$a, $b] = [$make('Kwanza'), $make('Pili')];
        $this->actingAs($member)->deleteJson("/api/library/series/$a->id?items=1")->assertForbidden();
        $this->actingAs($admin)->deleteJson("/api/library/series/$a->id")->assertOk();
        $this->assertSame([null, true], [Resource::firstWhere('title', 'Kwanza 1')->series_id, MediaSeries::find($a->id) === null]);
        $this->deleteJson("/api/library/series/$b->id?items=1")->assertOk();
        $this->assertNull(Resource::firstWhere('title', 'Pili 1'));
    }
}
