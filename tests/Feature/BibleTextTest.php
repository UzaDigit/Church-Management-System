<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BibleText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BibleTextTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 1000;

    private function person(string $role): User { return User::create(['name' => "$role Person", 'phone' => '+25571100'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member', 'joined_on' => '2026-01-01'])->fresh(); }

    /** The number of verses of each version. A file changed or lost by accident is noticed here. */
    public function test_every_bible_is_whole(): void
    {
        $this->assertStringContainsString('CC BY-SA 4.0', file_get_contents(public_path('bible/LICENSES.txt')));
        foreach (['neno' => 31103, 'maandiko' => 31103, 'kjv' => 31102, 'bsb' => 31086, 'web' => 31098] as $key => $many) {
            $count = 0;
            foreach (config('bible.books') as $b => [, , $chapters]) {
                $book = BibleText::book($key, $b + 1);
                $this->assertCount($chapters, $book, "$key $b");
                foreach ($book as $c => $chapter) {
                    $verses = BibleText::verses($chapter);
                    $this->assertSame(1, array_key_first($verses), "$key $b $c");
                    $this->assertCount(count($verses), array_filter($verses));
                    $count += count($verses);
                }
            }
            $this->assertSame($many, $count, $key);
        }
        $this->assertSame(array_keys(config('bible.versions')), array_values(array_intersect(array_keys(config('bible.versions')), array_map('basename', glob(public_path('bible/*'), GLOB_ONLYDIR)))));
    }

    public function test_members_read_and_search_and_the_administrator_chooses_the_versions(): void
    {
        $this->getJson('/api/bible/search?v=neno&q=upendo')->assertUnauthorized();
        $member = $this->person('member');
        $this->assertSame(['neno', 'bsb', 'web', 'kjv'], array_column($this->actingAs($member)->getJson('/api/bible')->assertOk()->json('versions'), 'key'));
        $r = $this->getJson('/api/bible/search?v=neno&q='.urlencode('aliupenda ulimwengu'))->assertOk();
        $this->assertContains([1000, '16'], array_map(fn ($x) => [$x['chapter'], $x['verse']], $r->json('rows')));   // John 3 is the 1000th chapter
        $this->getJson('/api/bible/search?v=kjv&q='.urlencode('SHEPHERD want'))->assertJsonPath('rows.0.chapter', 501);
        $this->getJson('/api/bible/search?v=neno&q=ya')->assertJsonValidationErrors('q');
        $this->getJson('/api/bible/search?v=maandiko&q=upendo')->assertJsonValidationErrors('v');   // switched off
        $this->getJson('/api/bible/search?v=../../.env&q=upendo')->assertJsonValidationErrors('v');
        $this->getJson('/api/bible/versions')->assertForbidden();
        $this->putJson('/api/bible/versions', ['on' => ['kjv']])->assertForbidden();
        $this->actingAs($this->person('admin'))->putJson('/api/bible/versions', ['on' => []])->assertJsonValidationErrors('on');
        $this->putJson('/api/bible/versions', ['on' => ['neno', 'maandiko']])->assertOk();
        $this->assertSame(['neno', 'maandiko'], array_column($this->actingAs($member)->getJson('/api/bible')->json('versions'), 'key'));
    }
}
