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
        $to = $this->get("/files/library/{$row->id}", ['Accept' => '*/*', 'Sec-Fetch-Dest' => 'audio'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://files.test/kdtc/library/', $to);
        $this->assertStringContainsString('response-content-disposition=inline&', $to);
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

    public function test_audio_and_documents_open_inside_kdtc_only(): void
    {
        $this->seed(CoreSeeder::class);
        config(['kdtc.storage' => ['endpoint' => 'https://files.test', 'region' => 'r', 'bucket' => 'b', 'key' => 'id', 'secret' => 's']]);
        Http::fake(['files.test/*' => Http::response('THE WORDS', 200)]);
        $row = fn ($kind, $x) => Resource::create(['user_id' => $this->person('leader')->id, 'title' => $x, 'kind' => $kind, 'file_key' => "library/a.$x", 'file_name' => "a.$x", 'file_size' => 9])->id;
        [$pdf, $mp3, $mp4] = [$row('document', 'pdf'), $row('audio', 'mp3'), $row('video', 'mp4')];
        // A typed address or a link gives nothing, to administrators as well.
        foreach (['member', 'admin'] as $role) {
            $this->actingAs($this->person($role));
            foreach ([$pdf, $mp3] as $id) {
                $this->get("/files/library/$id?save=1")->assertRedirect('/app/library');
                $this->get("/files/library/$id", ['Accept' => '*/*', 'Sec-Fetch-Dest' => 'document'])->assertRedirect('/app/library');
            }
        }
        $this->get("/files/library/$pdf", ['Accept' => '*/*'])->assertRedirect('/app/library');
        $answer = $this->get("/files/library/$pdf", ['X-KDTC-Reader' => '1'])->assertOk()->assertHeader('X-File-Type', 'application/pdf');
        $this->assertSame('THE WORDS', $answer->streamedContent());
        $this->assertStringStartsWith('https://files.test/', $this->get("/files/library/$mp3", ['Accept' => '*/*'])->headers->get('Location'));
        $this->assertStringNotContainsString('attachment', $this->get("/files/library/$mp4?save=1")->headers->get('Location'));
        $this->actingAs($this->person('member', ['status' => 'pending']))->get("/files/library/$pdf", ['X-KDTC-Reader' => '1'])->assertForbidden();
        $this->actingAs($this->person('leader'))->postJson('/api/library/upload', ['name' => 'a.doc', 'size' => 5])->assertJsonValidationErrors('file');
    }

    public function test_pictures_of_an_event_are_shown_to_members_and_on_the_website_only_by_an_administrator(): void
    {
        $this->seed(CoreSeeder::class);
        config(['kdtc.storage' => ['endpoint' => 'https://files.test', 'region' => 'r', 'bucket' => 'b', 'key' => 'id', 'secret' => 's']]);
        Http::fake(fn ($r) => Http::response('', 200, ['Content-Length' => str_contains($r->url(), '-s.jpg') ? '20' : '900']));
        [$mine, $other] = \App\Models\Department::where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', 'programmes'))->orderBy('id')->limit(2)->pluck('id')->all();
        [$admin, $leader, $member] = [$this->person('admin'), $this->person('leader', ['department_id' => $mine]), $this->person('member')];
        $event = fn ($d) => \App\Models\Activity::create(['title_sw' => 'Semina', 'title_en' => 'Seminar', 'details_sw' => '', 'details_en' => '', 'starts_on' => now()->subDay()->toDateString(), 'department_id' => $d]);
        [$a, $b] = [$event($mine), $event($other)];
        $form = ['title_sw' => 'Semina', 'held_on' => now()->subDay()->toDateString()];
        $this->actingAs($member)->postJson('/api/gallery', $form)->assertForbidden();
        $this->actingAs($leader)->postJson('/api/gallery', $form + ['activity_id' => $b->id])->assertForbidden();
        $this->getJson('/api/public/gallery')->assertJsonCount(1, 'waiting')->assertJsonPath('can_publish', false);
        $id = $this->postJson('/api/gallery', $form + ['activity_id' => $a->id])->assertOk()->json('id');
        $this->postJson('/api/gallery', $form + ['activity_id' => $a->id])->assertJsonValidationErrors('activity_id');
        $this->putJson("/api/gallery/$id/shown", ['shown_to' => 'members'])->assertStatus(409);   // no pictures yet

        $file = ['size' => 900, 'small' => 20, 'width' => 1800, 'height' => 1200];
        $this->actingAs($member)->postJson("/api/gallery/$id/upload", $file)->assertForbidden();
        $up = $this->actingAs($leader)->postJson("/api/gallery/$id/upload", $file)->assertOk()->json();
        $this->assertStringContainsString('-s.jpg', $up['small']);
        $photo = $this->postJson("/api/gallery/$id/photos", ['ticket' => $up['ticket']])->assertOk()->json('photo.id');
        $this->postJson("/api/gallery/$id/photos", ['ticket' => $up['ticket']])->assertOk()->assertJsonPath('photo.id', $photo);   // sent twice, kept once
        $bad = $this->postJson("/api/gallery/$id/upload", ['size' => 901] + $file)->json('ticket');
        $this->postJson("/api/gallery/$id/photos", ['ticket' => $bad])->assertStatus(422);

        // Draft, then members, then the website.
        $sees = fn ($who) => ($who ? $this->actingAs($who) : tap($this, fn () => \Auth::logout()))->getJson("/api/public/gallery/$id");
        $sees($member)->assertNotFound(); $sees(null)->assertNotFound();
        $this->actingAs($leader)->putJson("/api/gallery/$id/shown", ['shown_to' => 'public', 'agreed' => true])->assertForbidden();
        $this->putJson("/api/gallery/$id/shown", ['shown_to' => 'members'])->assertOk();
        $this->assertSame(1, \App\Models\Notice::where('user_id', $member->id)->where('page', 'gallery')->count());
        $sees($member)->assertOk()->assertJsonPath('can_manage', false)->assertJsonCount(1, 'photos'); $sees(null)->assertNotFound();
        $this->get("/gallery/$id/cover.jpg")->assertNotFound();
        $this->actingAs($member)->postJson("/api/gallery/photos/$photo/ask")->assertOk();
        $this->assertSame(1, \App\Models\Notice::where('user_id', $admin->id)->where('text_en', 'like', '%remove picture 1%')->count());
        $this->actingAs($admin)->putJson("/api/gallery/$id/shown", ['shown_to' => 'public'])->assertJsonValidationErrors('agreed');
        $this->putJson("/api/gallery/$id/shown", ['shown_to' => 'public', 'agreed' => true])->assertOk();
        $this->assertSame(1, \App\Models\Notice::where('user_id', $member->id)->where('page', 'gallery')->count());
        $sees(null)->assertOk()->assertJsonPath('can_manage', false);
        $this->get("/gallery/$id")->assertOk()->assertSee('og:image', false);
        $this->get("/gallery/$id/cover.jpg")->assertRedirect();
        // Once on the website, only an administrator changes it.
        $this->actingAs($leader)->deleteJson("/api/gallery/photos/$photo")->assertForbidden();
        $this->actingAs($admin)->putJson("/api/gallery/photos/$photo", ['caption_sw' => 'Watoto'])->assertOk();
        $this->getJson('/api/state')->assertJsonFragment(['album' => $id]);
        $this->deleteJson("/api/gallery/$id")->assertOk();
        $this->assertSame(0, \App\Models\AlbumPhoto::count());
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '-s.jpg'));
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
