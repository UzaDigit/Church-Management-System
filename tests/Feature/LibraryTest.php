<?php

namespace Tests\Feature;

use App\Http\Controllers\LibraryController;
use App\Models\Resource;
use App\Models\User;
use App\Services\FileStorage;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    private function person(string $role = 'member', array $more = []): User
    {
        return User::create($more + ['name' => $role, 'phone' => '+255711000'.$this->n++, 'password' => 'secret-123', 'role' => $role, 'status' => 'active', 'position' => 'member'])->fresh();
    }

    /** The worked example in Amazon's Signature Version 4 documentation. */
    public function test_signature_matches_the_published_example(): void
    {
        $query = FileStorage::query('GET', 'examplebucket.s3.amazonaws.com', '/test.txt', 86400, 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1', '20130524T000000Z');
        $this->assertStringEndsWith('X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404', $query);
    }

    public function test_youtube_links_are_recognised(): void
    {
        foreach (['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://m.youtube.com/watch?app=desktop&v=dQw4w9WgXcQ&t=3', 'https://youtu.be/dQw4w9WgXcQ?si=abc', 'https://youtube.com/shorts/dQw4w9WgXcQ', 'https://www.youtube.com/live/dQw4w9WgXcQ?feature=share'] as $url) {
            $this->assertSame('dQw4w9WgXcQ', Resource::youtube($url), $url);
        }
        foreach (['https://youtube.com/@kdtc', 'https://evil.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ', null] as $url) {
            $this->assertNull(Resource::youtube($url));
        }
    }

    public function test_leaders_upload_and_only_members_open(): void
    {
        $this->seed(CoreSeeder::class);
        config(['kdtc.storage' => ['endpoint' => 'https://files.test', 'region' => 'us-east-2', 'bucket' => 'kdtc', 'key' => 'id', 'secret' => 'top-secret']]);
        Http::fake(['files.test/*' => fn ($r) => Http::response('', 200, ['Content-Length' => '5000'])]);
        [$leader, $member] = [$this->person('leader'), $this->person()];
        $this->actingAs($member)->postJson('/api/library/upload', ['name' => 'a.mp3', 'size' => 5000])->assertForbidden();
        $this->actingAs($leader)->postJson('/api/library/upload', ['name' => 'a.html', 'size' => 5])->assertJsonValidationErrors('file');
        $this->postJson('/api/library/upload', ['name' => 'a.pdf', 'size' => 60 * 1048576])->assertJsonValidationErrors('file');
        $up = $this->postJson('/api/library/upload', ['name' => 'Somo la "1".MP3', 'size' => 5000])->assertOk();
        $up->assertJsonPath('kind', 'audio')->assertJsonPath('type', 'audio/mpeg');
        $this->assertStringNotContainsString('top-secret', $up->getContent());
        $form = ['title' => 'Somo', 'kind' => 'document', 'ticket' => $up->json('ticket')];
        $this->actingAs($this->person('admin'))->postJson('/api/library', $form)->assertStatus(422);
        $this->actingAs($leader)->postJson('/api/library', ['ticket' => 'forged'] + $form)->assertStatus(422);
        $this->postJson('/api/library', $form)->assertOk();
        $this->postJson('/api/library', $form)->assertStatus(422);
        $row = Resource::first();
        $this->assertSame(['audio', 5000], [$row->kind, $row->file_size]);
        $this->actingAs($member)->getJson('/api/library')->assertJsonPath('items.0.file', "/files/library/{$row->id}")->assertJsonMissingPath('items.0.file_key')->assertJsonPath('items.0.can_delete', false);
        $to = $this->get("/files/library/{$row->id}")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://files.test/kdtc/library/', $to);
        $this->assertStringContainsString('response-content-disposition=inline%3B%20filename%3D%22Somo%20la%201.MP3%22', $to);
        ob_start();
        imagejpeg(imagecreatetruecolor(40, 40));
        $picture = 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
        $this->putJson("/api/library/{$row->id}/thumb", ['thumb' => $picture])->assertForbidden();
        $this->actingAs($leader)->putJson("/api/library/{$row->id}/thumb", ['thumb' => 'data:image/jpeg;base64,PHN2Zz4='])->assertJsonValidationErrors('thumb');
        $this->putJson("/api/library/{$row->id}/thumb", ['thumb' => $picture])->assertOk();
        $this->postJson('/api/library', ['title' => 'Kiungo', 'kind' => 'link', 'url' => 'https://example.org/a', 'thumb' => $picture])->assertOk();
        $this->assertNotNull(Resource::latest('id')->first()->thumb);
        $this->actingAs($member)->get("/files/library/{$row->id}/thumb")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->deleteJson("/api/library/{$row->id}")->assertForbidden();
        $this->actingAs($this->person('member', ['status' => 'pending']))->get("/files/library/{$row->id}")->assertForbidden();
        auth()->logout();
        $this->get("/files/library/{$row->id}")->assertRedirect('/login');
        $this->actingAs($leader)->deleteJson("/api/library/{$row->id}")->assertOk();
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), $row->file_key));
    }

    public function test_an_unfinished_upload_is_refused_and_links_work_without_storage(): void
    {
        $this->seed(CoreSeeder::class);
        $admin = $this->person('admin');
        $this->actingAs($admin)->getJson('/api/library')->assertJsonPath('uploads', null);
        $this->postJson('/api/library/upload', ['name' => 'a.mp3', 'size' => 5])->assertStatus(409);
        $this->postJson('/api/library', ['title' => 'V', 'kind' => 'link', 'url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertOk();
        $this->getJson('/api/library')->assertJsonPath('items.0.youtube', 'dQw4w9WgXcQ')->assertJsonPath('items.0.kind', 'video');
        config(['kdtc.storage' => ['endpoint' => 'https://files.test', 'region' => 'r', 'bucket' => 'b', 'key' => 'id', 'secret' => 's']]);
        Http::fake(['files.test/*' => Http::response('', 404)]);
        $ticket = $this->postJson('/api/library/upload', ['name' => 'a.mp4', 'size' => 5])->json('ticket');
        $this->postJson('/api/library', ['title' => 'x', 'kind' => 'video', 'ticket' => $ticket])->assertJsonValidationErrors('file');
        $this->assertSame(1, Resource::count());
    }

    public function test_a_teaching_can_be_a_series_in_parts(): void
    {
        $admin = $this->person('admin');
        $add = fn (string $title, array $more = []) => $this->postJson('/api/library', $more + ['title' => $title, 'kind' => 'audio', 'url' => 'https://hidden.test/'.$title]);
        $this->actingAs($admin);
        $add('B1', ['series_title' => 'Baraka'])->assertOk();
        $id = \App\Models\MediaSeries::where('title', 'Baraka')->value('id');
        $add('B2', ['series_id' => $id])->assertOk();
        $add('B2-notes', ['series_id' => $id, 'part' => 2, 'kind' => 'document'])->assertOk();
        $add('B9', ['series_title' => 'baraka ', 'part' => 9])->assertOk();   // the same name is the same series
        $add('Taarifa')->assertOk();
        $add('x', ['series_id' => 999])->assertJsonValidationErrors('series_id');
        $this->assertSame(1, \App\Models\MediaSeries::count());
        $items = collect($this->getJson('/api/library')->assertJsonCount(1, 'series')->json('items'))->mapWithKeys(fn ($r) => [$r['title'] => [$r['series_id'], $r['part'], $r['id']]]);
        $this->assertSame([[$id, 1], [$id, 2], [$id, 2], [$id, 9], [null, null]], array_map(fn ($t) => array_slice($items[$t], 0, 2), ['B1', 'B2', 'B2-notes', 'B9', 'Taarifa']));

        // visitors see the names and how many, but no address
        $seen = $this->getJson('/api/public/classes')->assertJsonPath('series.0.parts', 3)->assertJsonCount(4, 'series.0.items')->assertJsonCount(1, 'library');
        $this->assertStringNotContainsString('hidden.test', $seen->getContent());

        // move one in, change the series, then take it apart
        $this->putJson('/api/library/'.$items['Taarifa'][2], ['title' => 'B3', 'series_id' => $id, 'part' => 3])->assertOk();
        $picture = 'data:image/jpeg;base64,'.base64_encode((function () { ob_start(); imagejpeg(imagecreatetruecolor(16, 9)); return ob_get_clean(); })());
        $this->putJson("/api/library/series/$id", ['title' => 'Baraka za Mungu', 'thumb' => $picture])->assertOk();
        $this->get(\App\Models\MediaSeries::find($id)->picture())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->person())->putJson("/api/library/series/$id", ['title' => 'X'])->assertForbidden();
        $this->putJson('/api/library/'.$items['B1'][2], ['title' => 'X'])->assertForbidden();
        $this->actingAs($admin)->deleteJson("/api/library/series/$id")->assertOk();
        $this->assertSame(5, \App\Models\Resource::whereNull('series_id')->whereNull('part')->count());
    }
}
