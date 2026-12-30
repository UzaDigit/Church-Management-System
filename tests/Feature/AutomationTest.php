<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Centre;
use App\Models\Contribution;
use App\Models\Email;
use App\Models\Fund;
use App\Models\Notice;
use App\Models\Pledge;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Backups;
use App\Services\Daily;
use App\Services\Emails;
use App\Services\Mailer;
use Database\Seeders\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

/** Codes, SMS, any email sender, the daily work, backups, and the leaders of centres. */
class AutomationTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 100;

    private array $mail = [];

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

    /** SMTP without a server: keeps what would be sent, and refuses addresses that begin with "bad". */
    private function smtp(): void
    {
        Setting::updateOrCreate(['key' => 'mail'], ['value' => ['way' => 'smtp', 'host' => 'mail.kdtc.test', 'port' => 587, 'user' => 'u', 'key' => Crypt::encryptString('p'), 'from' => 'kdtc@kdtc.test', 'name' => 'KDTC']]);
        $keep = function (string $raw, string $to) { $this->mail[] = [$to, quoted_printable_decode($raw)]; };
        $transport = new class($keep) implements TransportInterface
        {
            public function __construct(private \Closure $keep) {}

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                $to = $message->getTo()[0]->getAddress();
                if (str_starts_with($to, 'bad')) {
                    throw new UnexpectedResponseException('Expected response code "250" but got code "550".', 550);
                }
                ($this->keep)($message->toString(), $to);

                return null;
            }

            public function __toString(): string { return 'test'; }
        };
        $mailer = new class extends Mailer
        {
            public $with;

            protected function transport(): TransportInterface { return $this->with; }
        };
        $mailer->with = $transport;
        $this->app->instance(Mailer::class, $mailer);
        $this->app->forgetInstance(Emails::class);
    }

    private function connectSms(array $more = []): void { Setting::updateOrCreate(['key' => 'sms'], ['value' => $more + ['on' => true, 'user' => 'kdtc', 'key' => Crypt::encryptString('k'), 'from' => null, 'limit' => 100, 'notices' => true]]); }

    public function test_any_email_sender_can_be_connected(): void
    {
        $admin = $this->person('admin', ['email' => 'admin@k.test']);
        $smtp = ['way' => 'smtp', 'host' => 'mail.kdtc.test', 'port' => 587, 'user' => 'u', 'from' => 'kdtc@kdtc.test', 'name' => 'KDTC'];
        $this->actingAs($admin)->putJson('/api/certificates/mail', $smtp)->assertJsonValidationErrors('key');
        $this->putJson('/api/certificates/mail', ['host' => 'http://x/'] + $smtp)->assertJsonValidationErrors('host');
        $this->putJson('/api/certificates/mail', $smtp + ['key' => 'pass-word-1'])->assertOk();
        $this->putJson('/api/certificates/mail', ['name' => 'KDTC 2'] + $smtp)->assertOk();   // the password stays
        $this->putJson('/api/certificates/mail', ['host' => 'other.test'] + $smtp)->assertJsonValidationErrors('key');   // not sent to another server
        $this->assertStringNotContainsString('pass-word-1', $this->getJson('/api/emails')->assertJsonPath('mail.ready', true)->assertJsonPath('mail.host', 'mail.kdtc.test')->getContent().DB::table('settings')->where('key', 'mail')->value('value'));

        $this->smtp();
        $asha = $this->person('member', ['email' => 'asha@k.test', 'name' => "Asha\r\nBcc: x@y.z <b>"]);
        $bad = $this->person('member', ['email' => 'bad@k.test']);
        Setting::updateOrCreate(['key' => 'emails'], ['value' => ['on' => true, 'limit' => 250, 'events' => ['announcement' => ['member']]]]);
        Notice::send([$asha->id, $bad->id], 'Hello all', 'Shalom wote', 'home', 'announcement');
        app(Emails::class)->flush();
        $this->assertSame(['sent', 'failed'], [Email::where('to', 'asha@k.test')->value('status'), Email::where('to', 'bad@k.test')->value('status')]);   // one wrong address does not stop the other
        $this->assertCount(1, $this->mail);
        $this->assertStringContainsString('Shalom wote', $this->mail[0][1]);
        $this->assertStringNotContainsString("\nBcc:", explode("\r\n\r\n", $this->mail[0][1])[0]);
        $this->assertStringContainsString('&lt;b&gt;', $this->mail[0][1]);
    }

    public function test_forgotten_password_with_a_code_by_email(): void
    {
        $member = $this->person('member', ['email' => 'asha@k.test', 'phone' => '+255712345678']);
        $this->smtp();
        $this->getJson('/api/state')->assertJsonPath('state.can_reset', true);
        $one = $this->postJson('/api/password/forgot', ['phone' => '0712 345 678'])->assertOk()->json('message');
        $two = $this->postJson('/api/password/forgot', ['phone' => '0799999999'])->assertOk()->json('message');
        $this->assertSame($one, $two);   // nobody learns who is a member
        $this->assertNotEmpty($this->mail);
        preg_match('/>(\d{6})</', end($this->mail)[1], $m);
        $this->assertStringNotContainsString($m[1], json_encode(DB::table('codes')->get()).json_encode(DB::table('emails')->get()));

        $new = ['phone' => '0712345678', 'password' => 'new-secret-1'];
        $wrong = $m[1] === '000000' ? '111111' : '000000';
        $this->postJson('/api/password/reset', $new + ['code' => $wrong])->assertJsonValidationErrors('code');
        $this->postJson('/api/password/reset', ['password' => 'short'] + $new + ['code' => $m[1]])->assertJsonValidationErrors('password');
        // In a test the sending runs again after every request, so the newest code is the one that works.
        preg_match('/>(\d{6})</', end($this->mail)[1], $m);
        $this->postJson('/api/password/reset', $new + ['code' => $m[1]])->assertOk()->assertJsonPath('state.me.id', $member->id);
        $this->assertTrue(\Hash::check('new-secret-1', $member->fresh()->password));
        auth()->logout();
        $this->postJson('/api/password/reset', $new + ['code' => $m[1]])->assertJsonValidationErrors('code');   // once only
    }

    public function test_without_a_way_to_send_there_is_no_code(): void
    {
        $this->getJson('/api/state')->assertJsonPath('state.can_reset', false);
        $this->postJson('/api/password/forgot', ['phone' => '0712345678'])->assertStatus(409);
    }

    public function test_a_code_ends_after_five_tries_and_fifteen_minutes(): void
    {
        $this->smtp();
        $user = $this->person('member', ['email' => 'asha@k.test']);
        $codes = fn () => app(\App\Services\Codes::class);
        $get = function () use ($codes, $user) { $codes()->send($user, 'password'); preg_match('/>(\d{6})</', end($this->mail)[1], $m); return $m[1]; };
        $code = $get();
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($codes()->fits($user, 'password', $wrong));
        }
        $this->assertFalse($codes()->fits($user, 'password', $code));
        $code = $get();
        $this->travel(16)->minutes();
        $this->assertFalse($codes()->fits($user, 'password', $code));
    }

    public function test_sms_confirms_a_phone_and_stops_at_the_limit(): void
    {
        [$admin, $member] = [$this->person('admin'), $this->person()];
        $words = '';
        Http::fake(['api.africastalking.com/*' => function ($r) use (&$words) { $words = $r['message']; return Http::response(['SMSMessageData' => ['Recipients' => [['statusCode' => 101, 'status' => 'Success']]]], 201); }]);
        $form = ['on' => true, 'way' => 'africastalking', 'user' => 'kdtc', 'from' => ''];
        Setting::updateOrCreate(['key' => 'sms'], ['value' => ['limit' => 2]]);
        $this->actingAs($member)->getJson('/api/sms')->assertForbidden();
        $this->actingAs($admin)->putJson('/api/sms/connection', $form)->assertJsonValidationErrors('key');
        $this->putJson('/api/sms/connection', $form + ['key' => 'very-secret'])->assertOk();
        $this->assertStringNotContainsString('very-secret', $this->getJson('/api/sms')->assertJsonPath('sms.ready', true)->getContent());
        $this->actingAs($member)->postJson('/api/phone/code')->assertOk();
        preg_match('/\d{6}/', $words, $m);
        $this->postJson('/api/phone/confirm', ['code' => $m[0]])->assertOk()->assertJsonPath('state.me.phone_checked', true);
        $this->putJson('/api/profile', ['name' => 'A', 'phone' => '0755111222'])->assertOk()->assertJsonPath('state.me.phone_checked', false);   // another number, not shown yet
        $this->postJson('/api/phone/code')->assertOk();
        $this->postJson('/api/phone/code')->assertStatus(502);   // the limit of the day
        $this->assertSame(2, SmsMessage::count());
        Http::assertSentCount(2);
    }

    public function test_daily_work_reminds_of_pledges_once_and_sends_the_month(): void
    {
        $this->travelTo('2027-02-03 08:00:00');
        [$admin, $asha, $juma, $rich] = [$this->person('admin'), $this->person(), $this->person(), $this->person()];
        $fund = Fund::first()->id;
        $pledge = fn ($u, $due) => Pledge::create(['user_id' => $u->id, 'fund_id' => $fund, 'amount' => 100000, 'pledged_on' => '2027-01-01', 'due_on' => $due]);
        [$soon, $far, $paid] = [$pledge($asha, '2027-02-08'), $pledge($juma, '2027-06-01'), $pledge($rich, '2027-02-08')];
        Contribution::create(['user_id' => $rich->id, 'fund_id' => $fund, 'amount' => 100000, 'method' => 'Cash', 'paid_on' => '2027-01-15', 'status' => 'confirmed', 'pledge_id' => $paid->id]);
        Contribution::create(['user_id' => $asha->id, 'fund_id' => $fund, 'amount' => 30000, 'method' => 'Cash', 'paid_on' => '2027-02-01', 'status' => 'pending', 'pledge_id' => $soon->id]);
        Setting::create(['key' => 'daily', 'value' => ['pledge_days' => 7, 'monthly' => true, 'backup' => false]]);
        Http::fake(['*' => Http::response(['SMSMessageData' => ['Recipients' => [['statusCode' => 101]]]], 201)]);
        $this->connectSms();
        app(Daily::class)->run();
        app(Daily::class)->run(again: true);
        $this->assertSame(['Your pledge to Monthly contribution is due on 08/02/2027. TZS 70,000 is left.'], Notice::where('user_id', $asha->id)->pluck('text_en')->all());
        $this->assertSame(0, Notice::whereIn('user_id', [$juma->id, $rich->id])->count());
        $this->assertSame(['Financial report of 01/2027. Income TZS 100,000, spending TZS 0, balance TZS 100,000.'], Notice::where('user_id', $admin->id)->pluck('text_en')->all());
        Http::assertSentCount(1);
    }

    public function test_a_backup_brings_everything_back(): void
    {
        [$admin, $asha] = [$this->person('admin'), $this->person('member', ['name' => 'Asha "Ñ" \\ mstari', 'email' => null])];
        Centre::create(['name' => 'Kituo', 'is_open' => true, 'leader_id' => $asha->id]);
        $asha->update(['centre_id' => Centre::first()->id]);
        Contribution::create(['user_id' => $asha->id, 'fund_id' => Fund::first()->id, 'amount' => 123456, 'method' => 'Cash', 'paid_on' => '2026-12-01', 'status' => 'confirmed', 'receipt_no' => 'KDTC-1']);
        Setting::create(['key' => 'x', 'value' => ['a' => [1, 'é']]]);
        $tables = ['users', 'centres', 'contributions', 'funds', 'settings', 'activities', 'lessons', 'departments', 'projects'];
        $all = fn () => array_map(fn ($t) => DB::table($t)->orderBy($t === 'settings' ? 'key' : 'id')->get()->map(fn ($r) => (array) $r)->all(), array_combine($tables, $tables));
        $before = $all();
        config(['kdtc.storage.endpoint' => '']);
        $this->actingAs($admin)->postJson('/api/automation/backup')->assertOk();
        $row = Backup::first();
        $this->assertTrue($row->ok);
        $path = app(Backups::class)->disk($row);
        $this->assertStringNotContainsString('Asha', file_get_contents($path));
        $this->get("/export/backup/{$row->id}")->assertOk();
        $this->actingAs($asha)->get("/export/backup/{$row->id}")->assertForbidden();

        DB::table('contributions')->delete();
        $this->person('member', ['name' => 'Wa baadaye']);
        DB::table('users')->where('id', $asha->id)->update(['name' => 'Mwingine', 'centre_id' => null]);
        app(Backups::class)->restore($path);
        $this->assertEquals($before, $all());
        $this->assertGreaterThan($asha->id, $this->person()->id);   // new rows get numbers that are free

        // damaged, or cut short
        $bytes = file_get_contents($path);
        foreach ([substr($bytes, 0, -40), substr_replace($bytes, 'x', 400, 1)] as $wrong) {
            file_put_contents($path, $wrong);
            try {
                app(Backups::class)->restore($path);
                $this->fail('It was opened.');
            } catch (\RuntimeException) {
                $this->assertSame(1, Contribution::count());
            }
        }
        unlink($path);
    }

    public function test_old_backups_are_removed(): void
    {
        config(['kdtc.storage.endpoint' => '']);
        foreach ([0, 5, 20, 21, 50, 52, 300] as $i => $days) {
            Backup::forceCreate(['id' => 100 - $i, 'file' => "backups/$i", 'place' => 'disk', 'ok' => true, 'created_at' => now()->subDays($days), 'updated_at' => now()]);
        }
        $row = app(Backups::class)->make();
        $this->assertTrue($row->ok);
        $this->assertDatabaseMissing('backups', ['file' => 'backups/6']);   // 300 days
        $this->assertDatabaseHas('backups', ['file' => 'backups/1']);       // 5 days
        $this->assertLessThan(8, Backup::count());
        unlink(app(Backups::class)->disk($row));
    }

    public function test_the_leader_of_a_centre_sees_that_centre_only(): void
    {
        [$admin, $guide, $asha, $other] = [$this->person('admin'), $this->person(), $this->person('member', ['name' => 'Asha']), $this->person('member', ['name' => 'Wa pengine'])];
        $form = ['name' => 'Bamaga', 'is_open' => true, 'leader_id' => $guide->id];
        $this->actingAs($guide)->getJson('/api/my-centre')->assertForbidden();
        $this->actingAs($admin)->postJson('/api/centres', $form)->assertOk();
        $this->postJson('/api/centres', ['name' => 'Mbeya', 'leader_id' => null] + $form)->assertOk();
        [$one, $two] = Centre::orderBy('id')->pluck('id')->all();
        $asha->update(['centre_id' => $one]);
        $other->update(['centre_id' => $two]);
        $this->assertSame(1, Notice::where('user_id', $guide->id)->count());
        $r = $this->actingAs($guide)->getJson('/api/my-centre')->assertOk()->assertJsonPath('figures.members', 1)->assertJsonMissingPath('figures.given')->assertJsonCount(1, 'centres');
        $this->assertSame(['Asha'], array_column($r->json('people'), 'name'));
        $this->getJson("/api/my-centre?centre=$two")->assertForbidden();
        $this->getJson('/api/state')->assertJsonPath('state.me.can.centre', true)->assertJsonMissingPath('state.centres.0.leader_id');
        $this->actingAs($admin)->getJson("/api/my-centre?centre=$two")->assertOk()->assertJsonPath('figures.given', 0);
    }
}
