<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Sms;
use App\Services\SmsNotices;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Notices by SMS: the three companies, who gets what, what it costs, and what an SMS never says. */
class SmsNoticeTest extends TestCase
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

    private function connect(string $way = 'beem', array $more = []): void { Setting::updateOrCreate(['key' => 'sms'], ['value' => $more + ['on' => true, 'way' => $way, 'user' => 'kdtc', 'key' => Crypt::encryptString('k'), 'from' => 'KDTC', 'limit' => 100, 'notices' => true]]); }

    private function tell(array $to, string $event, string $sw = 'Habari', string $en = 'Hello'): void
    {
        Notice::send(array_map(fn ($u) => $u->id, $to), $en, $sw, 'home', $event, true);
        app(SmsNotices::class)->flush();
    }

    private function beem(int $code = 100): void { Http::fake(['apisms.beem.africa/*' => Http::response(['successful' => $code === 100, 'code' => $code, 'message' => $code === 100 ? 'Message Submitted Successfully' : 'Insufficient balance', 'valid' => 1])]); }

    public function test_the_administrator_connects_a_company_and_chooses(): void
    {
        [$admin, $asha] = [$this->person('admin'), $this->person()];
        $this->beem();
        $this->actingAs($asha)->getJson('/api/sms')->assertForbidden();
        $form = ['on' => true, 'way' => 'beem', 'user' => 'api-1', 'key' => 'very-secret', 'from' => ''];
        $this->actingAs($admin)->putJson('/api/sms/connection', $form)->assertJsonValidationErrors('from');
        $this->putJson('/api/sms/connection', ['from' => 'KANISA LA KDTC'] + $form)->assertJsonValidationErrors('from');
        $this->putJson('/api/sms/connection', ['from' => 'KDTC'] + $form)->assertOk();
        $page = $this->getJson('/api/sms')->assertOk()->assertJsonPath('sms.ready', true)->assertJsonPath('setting.notices', false);
        $this->assertStringNotContainsString('very-secret', $page->getContent().Setting::where('key', 'sms')->first()->getRawOriginal('value'));
        // the same company keeps its key, another one needs its own
        $this->putJson('/api/sms/connection', ['key' => '', 'from' => 'KDTC2'] + $form)->assertOk();
        $this->putJson('/api/sms/connection', ['key' => '', 'way' => 'nextsms', 'from' => 'KDTC'] + $form)->assertJsonValidationErrors('key');

        // connected, but notices are not sent before the administrator turns them on
        $this->tell([$asha], 'announcement');
        Http::assertNothingSent();
        $save = ['on' => true, 'limit' => 50, 'lang' => 'sw', 'parts' => 1, 'price' => 25, 'events' => ['announcement' => ['member']]];
        $this->putJson('/api/sms', ['events' => ['nothing' => ['member']]] + $save)->assertJsonValidationErrors('events');
        $this->putJson('/api/sms', $save)->assertOk();
        $this->getJson('/api/sms')->assertJsonPath('sms.ready', true)->assertJsonPath('setting.price', 25)->assertJsonPath('sms.from', 'KDTC2');
        $this->tell([$asha, $admin], 'announcement');
        $this->assertSame([$asha->phone], SmsMessage::where('status', 'sent')->pluck('to')->all());
        Http::assertSent(fn ($r) => $r['source_addr'] === 'KDTC2' && $r['message'] === 'KDTC: Habari' && $r['recipients'][0]['dest_addr'] === ltrim($asha->phone, '+') && $r->hasHeader('Authorization', 'Basic '.base64_encode('api-1:very-secret')));
        $this->postJson('/api/sms/test')->assertOk();
        $this->getJson('/api/sms/log')->assertOk()->assertJsonCount(2)->assertJsonPath('1.name', $asha->name);
    }

    public function test_the_three_companies(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        Http::fake([
            'api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Recipients' => [['number' => $a->phone, 'statusCode' => 101, 'status' => 'Success'], ['number' => $b->phone, 'statusCode' => 403, 'status' => 'InvalidPhoneNumber']]]], 201),
            'messaging-service.co.tz/*' => Http::response(['messages' => [['to' => ltrim($a->phone, '+'), 'status' => ['groupName' => 'PENDING']], ['to' => ltrim($b->phone, '+'), 'status' => ['groupName' => 'REJECTED', 'description' => 'No route']]]]),
            'apisms.beem.africa/*' => Http::response(['code' => 102, 'message' => 'Insufficient balance'], 400),
        ]);
        foreach (['africastalking' => 'InvalidPhoneNumber', 'nextsms' => 'No route'] as $way => $why) {
            $this->connect($way);
            $answer = app(Sms::class)->post([$a->phone, $b->phone], 'KDTC: x');
            $this->assertNull($answer[$a->phone]);
            $this->assertStringContainsString($why, $answer[$b->phone]);
        }
        // the company itself refuses: the administrators hear of it once, and it does not count in the limit
        $admin = $this->person('admin');
        $this->connect('beem', ['events' => ['announcement' => ['member']]]);
        $this->tell([$a, $b], 'announcement');
        $this->tell([$a], 'announcement', 'Tena');
        $this->assertSame(1, Notice::where('user_id', $admin->id)->where('page', 'sms')->count());
        $this->assertStringContainsString('Insufficient balance', SmsMessage::first()->problem);
        $this->assertSame(0, SmsMessage::usedToday());
    }

    public function test_an_sms_does_not_say_what_is_private_and_stays_short(): void
    {
        $this->connect('beem');
        $s = ['lang' => 'sw', 'parts' => 1];
        $words = SmsNotices::words('salvation', ['sw' => 'Asha Juma yuko tayari kuokoka', 'en' => 'Asha Juma is ready'], $s);
        $this->assertStringNotContainsString('Asha', $words);
        $this->assertStringContainsString('una taarifa mpya', $words);
        foreach (config('notices.quiet') as $event) {
            foreach (['sw', 'en'] as $lang) {
                $x = SmsNotices::words($event, ['sw' => 'JINA', 'en' => 'JINA'], ['lang' => $lang, 'parts' => 1]);
                $this->assertStringNotContainsString('JINA', $x);
                $this->assertSame(1, Sms::parts($x), $x);
            }
        }
        $long = ['sw' => str_repeat('“Ahadi” yako… ', 40), 'en' => 'x'];
        $this->assertSame([1, 2], [Sms::parts(SmsNotices::words('pledge_due', $long, $s, 12)), Sms::parts(SmsNotices::words('pledge_due', $long, ['parts' => 2] + $s, 12))]);
        $this->assertMatchesRegularExpression('/^[\x20-\x7e]+$/', SmsNotices::words('pledge_due', $long, $s));   // nothing that makes it cost double
    }

    public function test_the_limit_the_rules_and_ones_own_choice(): void
    {
        $this->beem();
        [$admin, $a, $b, $c, $d] = [$this->person('admin'), $this->person(), $this->person(), $this->person(), $this->person()];
        $this->connect('beem', ['limit' => 20, 'events' => ['announcement' => ['member']]]);   // two of the twenty are kept for codes
        $this->actingAs($a)->putJson('/api/profile', ['name' => $a->name, 'phone' => $a->phone, 'wants_sms' => false])->assertOk()->assertJsonPath('state.me.wants_sms', false);
        $this->putJson("/api/sms/$b->id", ['sms_rule' => 'never'])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/sms/$b->id", ['sms_rule' => 'never'])->assertOk();
        $this->putJson("/api/sms/$admin->id", ['sms_rule' => 'always'])->assertOk();
        // two notices in one request make one SMS
        Notice::send([$a->id, $b->id, $c->id, $admin->id], 'One', 'Moja', 'home', 'announcement', true);
        Notice::send([$c->id], 'Two', 'Mbili', 'home', 'announcement', true);
        app(SmsNotices::class)->flush();
        $this->assertEqualsCanonicalizing([$c->phone, $admin->phone], SmsMessage::pluck('to')->all());
        $this->assertSame('KDTC: Moja (+1 kwenye app)', SmsMessage::where('to', $c->phone)->value('text'));

        SmsMessage::create(['user_id' => $d->id, 'to' => $d->phone, 'event' => 'code', 'status' => 'sent', 'parts' => 15]);
        $this->tell([$c, $d], 'announcement', 'Ya mwisho');
        $this->assertSame([1, 1], [SmsMessage::where('text', 'KDTC: Ya mwisho')->where('status', 'sent')->count(), SmsMessage::where('status', 'held')->count()]);
        $this->assertNull(app(Sms::class)->send($d, 'KDTC: 123456', 'code'));   // a code still goes
        $this->assertNull(SmsMessage::latest('id')->value('text'));
        $this->assertSame(1, Notice::where('user_id', $admin->id)->where('page', 'sms')->count());

        // the administrator raises the limit and sends what waited
        $this->putJson('/api/sms', ['on' => true, 'limit' => 60, 'lang' => 'sw', 'parts' => 1, 'price' => null, 'events' => ['announcement' => ['member']]])->assertOk();
        $this->postJson('/api/sms/retry')->assertOk();
        $this->assertSame(0, SmsMessage::where('status', 'held')->count());
    }
}
