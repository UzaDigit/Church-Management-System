<?php

namespace Tests\Feature;

use App\Models\MediaSeries;
use App\Models\Resource;
use App\Models\StudyClass;
use Tests\TestCase;

/** Links to a class and to the library that anyone may send. */
class ShareTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    public function test_a_shared_class_shows_its_name_and_picture_to_a_guest(): void
    {
        $c = StudyClass::create(['name' => 'Darasa la Majaribio', 'about' => 'Maelezo mafupi', 'starts_on' => '2027-01-02', 'lessons' => 10, 'is_open' => true]);
        $this->get("/darasa/{$c->id}")->assertOk()->assertSee('Darasa la Majaribio')->assertSee('Maelezo mafupi')->assertSee('og:image', false);
        $c->update(['is_open' => false]);
        $this->get("/darasa/{$c->id}")->assertOk()->assertDontSee('Darasa la Majaribio');
        $this->get('/darasa/9999')->assertOk();
    }

    public function test_the_library_is_shared_without_its_addresses(): void
    {
        $s = MediaSeries::create(['title' => 'Baraka za Mungu']);
        $r = Resource::create(['title' => 'Somo la wazi', 'kind' => 'video', 'url' => 'https://youtu.be/abcdefghijk', 'series_id' => $s->id, 'part' => 1]);
        $hidden = Resource::create(['title' => 'La darasa tu', 'kind' => 'video', 'url' => 'https://youtu.be/bbcdefghijk', 'for_class' => true]);
        $empty = MediaSeries::create(['title' => 'Mfululizo mtupu']);
        $this->get('/maktaba')->assertOk()->assertSee('Maktaba ya KDTC')->assertSee('/share/library.jpg', false);
        $this->get("/maktaba/{$s->id}")->assertOk()->assertSee('Baraka za Mungu');
        $this->get("/maktaba/{$empty->id}")->assertOk()->assertDontSee('Mfululizo mtupu');
        $this->get("/maktaba/somo/{$r->id}")->assertOk()->assertSee('Somo la wazi')->assertSee("/picha/kifaa/{$r->id}", false)->assertDontSee('abcdefghijk');
        $r->update(['title' => 'AUD 20250814 WA0079']);
        $this->get("/maktaba/somo/{$r->id}")->assertOk()->assertDontSee('WA0079')->assertSee('Fundisho la KDTC');
        $this->get("/maktaba/somo/{$hidden->id}")->assertOk()->assertDontSee('La darasa tu');
    }

    public function test_an_old_teaching_is_found_when_it_is_shared(): void
    {
        $add = fn ($x) => Resource::create(['title' => $x, 'kind' => 'document', 'url' => 'https://example.org/a.pdf'])->id;
        $old = $add('La zamani'); foreach (range(1, 14) as $i) { $add("Jipya $i"); }
        $ids = fn ($q) => collect($this->getJson("/api/public/classes$q")->assertOk()->json('library'))->pluck('id');
        $this->assertNotContains($old, $ids(''));
        $this->assertContains($old, $ids("?item=$old"));
        $class = Resource::create(['title' => 'La darasa', 'kind' => 'document', 'url' => 'https://example.org/b.pdf', 'for_class' => true])->id;
        $this->assertNotContains($class, $ids("?item=$class"));
        $this->getJson('/api/public/classes?item=abc&series[]=1')->assertOk();
    }
}
