<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Contribution;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Fund;
use App\Models\PrayerRequest;
use App\Models\Project;
use App\Models\Testimony;
use App\Models\User;
use App\Services\Receipts;
use App\Services\WeeklySchedule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Invented people and amounts for trying the system. Only runs with DEMO_MODE=true on an empty system. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('phone', 'like', '+2557000000%')->exists()) {
            return;
        }

        DB::transaction(function () {
            $dept = Department::pluck('id', 'name_en');
            $fund = Fund::pluck('id', 'name_en');
            $n = 0;
            $person = function (string $name, ?string $department, string $role = 'member', string $position = 'member', array $more = []) use (&$n, $dept) {
                $n++;

                return User::create($more + ['name' => $name, 'phone' => '+2557000000'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'password' => Str::random(40), 'role' => $role, 'position' => $position,
                    'department_id' => $department ? $dept[$department] : null, 'region' => ['Dar es Salaam', 'Dodoma', 'Mbeya', 'Mwanza'][$n % 4], 'church' => 'Kanisa la Mfano',
                    'status' => 'active', 'weeks_completed' => 10, 'completed_on' => now()->subDays(20)->toDateString(), 'joined_on' => now()->subDays(300 - $n * 8)->toDateString()]);
            };

            $admin = $person('Msimamizi wa Mfano', null, 'admin');
            $media = $person('Baraka Mfano', 'Media', 'leader', 'leader');
            $treasurer = $person('Catherine Mfano', 'Finance and Resources', 'treasurer', 'leader');
            $building = $person('Paschal Mfano', 'Building Management', 'leader', 'leader');
            $programmes = $person('Kwame Mfano', 'Program Coordination', 'leader', 'leader');
            $members = collect(['Grace Mushi', 'Daniel Kessy', 'Rehema Swai', 'Joseph Mwakyusa', 'Esther Lyimo', 'Samuel Ngowi', 'Happiness Temba', 'Elia Mwambene', 'Upendo Shayo', 'Peter Massawe'])
                ->map(fn ($name, $i) => $person($name, ['Media', 'Program Coordination', 'Prayer', 'Building Management', 'Welfare', 'Finance and Resources', 'Media', null, 'Prayer', null][$i], 'member', 'member', ['weeks_completed' => [6, 10, 4, 8, 10, 2, 7, 1, 9, 3][$i]]));
            $person('Frank Mollel', null, 'member', 'member', ['status' => 'pending', 'weeks_completed' => 0]);
            $person('Janeth Kimaro', null, 'member', 'member', ['status' => 'pending', 'weeks_completed' => 0]);

            $receipts = app(Receipts::class);
            $give = fn (?User $u, string $for, int $amount, int $daysAgo, string $status = 'confirmed') => Contribution::create([
                'user_id' => $u?->id, 'payer_name' => $u ? null : 'Sadaka ya ibada', 'fund_id' => $fund[$for], 'amount' => $amount, 'paid_on' => now()->subDays($daysAgo)->toDateString(),
                'method' => $u ? 'M-Pesa' : 'Cash', 'reference' => $u ? 'MFANO'.Str::upper(Str::random(6)) : null, 'status' => $status,
                'receipt_no' => $status === 'confirmed' ? $receipts->next() : null, 'handled_by' => $status === 'confirmed' ? $treasurer->id : null]);
            for ($m = 5; $m >= 0; $m--) {
                $members->each(fn ($u, $i) => ($i + $m) % 4 ? $give($u, 'Monthly contribution', [10000, 20000, 30000, 20000][$i % 4], $m * 30 + 3 + $i % 6) : null);
                for ($w = 0; $w < 4; $w++) {
                    $give(null, 'Offering', 60000 + (($m * 3 + $w * 5) % 8) * 10000, $m * 30 + 2 + $w * 7);
                }
            }
            $members->each(fn ($u, $i) => $give($u, 'Tent 2027', [250000, 100000, 500000, 50000, 300000, 150000, 100000, 50000, 200000, 400000][$i], 70 - $i * 6));
            $give($members[0], 'Tent 2027', 100000, 1, 'pending');
            $give($members[2], 'Monthly contribution', 30000, 0, 'pending');

            $spend = fn (User $u, string $from, string $what, int $amount, int $daysAgo, string $status) => Expense::create([
                'user_id' => $u->id, 'department_id' => $u->department_id, 'fund_id' => $fund[$from], 'project_id' => Project::where('nature', $from === 'Tent 2027' ? 'building' : 'operations')->value('id'), 'description' => $what, 'amount' => $amount, 'requested_on' => now()->subDays($daysAgo + 2)->toDateString(), 'status' => $status,
                'paid_on' => $status === 'paid' ? now()->subDays($daysAgo)->toDateString() : null, 'approved_by' => $status === 'requested' ? null : $admin->id, 'paid_by' => $status === 'paid' ? $treasurer->id : null]);
            $spend($building, 'Offering', 'Kodi ya ukumbi', 350000, 120, 'paid');
            $spend($media, 'Offering', 'Vifurushi vya intaneti', 60000, 95, 'paid');
            $spend($programmes, 'Monthly contribution', 'Kuchapisha vitini', 120000, 62, 'paid');
            $spend($building, 'Offering', 'Umeme na maji', 95000, 35, 'paid');
            $spend($media, 'Monthly contribution', 'Kipaza sauti', 180000, 8, 'paid');
            $spend($media, 'Monthly contribution', 'Taa za kurekodi', 140000, 1, 'requested');
            $spend($building, 'Offering', 'Viti 20 vya plastiki', 300000, 1, 'requested');
            $spend($programmes, 'Monthly contribution', 'Usafiri wa mwezeshaji', 80000, 2, 'approved');

            foreach ([
                [0, 'purpose', '[Mfano] Nimegundua kusudi langu', 'Kabla ya safari hii nilikuwa nafanya kazi bila kujua kwa nini. Kufikia wiki ya sita nilianza kuona vipawa ambavyo Mungu ameweka ndani yangu.', 'approved'],
                [4, 'family', '[Mfano] Amani imerudi nyumbani', 'Tulijifunza kusameheana na kuomba pamoja. Nyumba yetu imebadilika.', 'approved'],
                [6, 'provision', '[Mfano] Mungu amefungua mlango wa kazi', 'Baada ya miezi minane ya kutafuta, nimepata kazi. Asanteni kwa maombi yenu.', 'pending'],
            ] as [$i, $category, $title, $body, $status]) {
                Testimony::create(['user_id' => $members[$i]->id, 'category' => $category, 'title' => $title, 'body' => $body, 'status' => $status, 'public_consent' => true, 'on_public_page' => $status === 'approved']);
            }
            PrayerRequest::create(['user_id' => $members[7]->id, 'body' => 'Naomba mniombee kwa ajili ya mitihani yangu ya mwisho wa mwaka.', 'visibility' => 'all']);
            PrayerRequest::create(['user_id' => $members[2]->id, 'body' => 'Naomba maombi kwa ajili ya uamuzi muhimu wa familia yetu.', 'visibility' => 'team']);
            Announcement::create(['user_id' => $admin->id, 'title' => 'Kampeni ya hema', 'body' => 'Lengo letu la 2027 ni TZS 30,000,000 kwa ajili ya hema la kisasa. Unaweza kuchangia kiasi chochote.']);

            app(WeeklySchedule::class)->fill(-21, 28);
            foreach (Activity::whereNotNull('weekly_session_id')->where('starts_on', '<', now()->toDateString())->get() as $k => $activity) {
                $activity->people()->attach($members->filter(fn ($u, $i) => ($i + $k) % 3)->mapWithKeys(fn ($u) => [$u->id => ['going' => true, 'attended' => true]]));
            }
        });
    }
}
