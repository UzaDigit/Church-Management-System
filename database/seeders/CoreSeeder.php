<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Department;
use App\Models\Fund;
use App\Models\Lesson;
use App\Models\Project;
use App\Models\User;
use App\Models\WeeklySession;
use Illuminate\Database\Seeder;

/** KDTC's own departments, funds, weekly timetable and 2027 programmes. Runs once: it skips tables that have rows. */
class CoreSeeder extends Seeder
{
    public function run(): void
    {
        // Only for a system nobody uses yet. Later, what was deleted on purpose (funds, projects, events) must not come back with the next release.
        if (Department::exists() && User::where('role', 'admin')->exists()) {
            return;
        }

        if (! Department::exists()) {
            foreach ([
                ['Uratibu wa Programu', 'Program Coordination', 'programmes'], ['Utawala', 'Administration', null], ['Usimamizi wa Jengo', 'Building Management', 'building'],
                ['Media', 'Media', null], ['Ustawi', 'Welfare', 'welfare'], ['Maombi', 'Prayer', 'prayer'], ['Fedha na Rasilimali', 'Finance and Resources', null],
            ] as [$sw, $en, $kind]) {
                Department::create(['name_sw' => $sw, 'name_en' => $en, 'kind' => $kind]);
            }
        }

        if (! Fund::exists()) {
            foreach ([
                ['Mchango wa kila mwezi', 'Monthly contribution', 0, false], ['Sadaka', 'Offering', 0, false], ['Hema 2027', 'Tent 2027', 30000000, true],
                ['Kadosh Gathering', 'Kadosh Gathering', 0, false], ['Vituo vya kanisa washirika', 'Church partner centres', 0, false], ['Ustawi', 'Welfare', 0, false],
            ] as [$sw, $en, $goal, $campaign]) {
                Fund::create(['name_sw' => $sw, 'name_en' => $en, 'goal' => $goal, 'is_campaign' => $campaign]);
            }
        }

        self::projects();

        // Safari ya Kugundua Kusudi, the ten weeks
        if (! Lesson::exists()) {
            foreach ([
                ['Mimi ni nani?', 'Who am I?', 'Mwanzo 1:27'], ['Kusudi liliharibika', 'Purpose was broken', 'Isaya 53:6'], ['Kristo anaturejesha', 'Christ restores us', 'Luka 19:10'],
                ['Deni limelipwa', 'The debt is paid', 'Yohana 19:30'], ['Mwanzo mpya', 'A new beginning', 'Warumi 6:4'], ['Huendi peke yako', 'You are not alone', 'Warumi 8:14'],
                ['Kanuni za Ufalme', 'Kingdom principles', 'Warumi 14:17'], ['Umeitwa kwa kusudi', 'Called for a purpose', 'Waefeso 2:10'], ['Shinda vikwazo', 'Overcome obstacles', 'Waebrania 12:1–2'], ['Tazama umilele', 'Look to eternity', 'Ufunuo 21:3'],
            ] as $i => [$sw, $en, $verse]) {
                Lesson::create(['week' => $i + 1, 'title_sw' => $sw, 'title_en' => $en, 'verse' => $verse, 'verse_en' => ['Genesis 1:27', 'Isaiah 53:6', 'Luke 19:10', 'John 19:30', 'Romans 6:4', 'Romans 8:14', 'Romans 14:17', 'Ephesians 2:10', 'Hebrews 12:1–2', 'Revelation 21:3'][$i]]);
            }
        }

        if (! WeeklySession::exists()) {
            WeeklySession::create(['weekday' => 0, 'start_time' => '16:30', 'title_sw' => 'Uanafunzi wa Jumapili', 'title_en' => 'Sunday discipleship', 'place_sw' => 'Kituoni', 'place_en' => 'At the centre']);
            WeeklySession::create(['weekday' => 4, 'start_time' => '20:30', 'title_sw' => 'Uanafunzi wa mtandaoni', 'title_en' => 'Online discipleship', 'place_sw' => 'Mtandaoni', 'place_en' => 'Online']);
        }

        if (! Activity::whereNull('weekly_session_id')->exists()) {
            $department = Department::where('kind', 'programmes')->value('id');
            foreach ([
                ['2027-02-01', 'Mahusiano na Familia', 'Relationships and Family', 'Namna Sahihi ya Kuchagua Mwenzi wa Maisha', 'How to choose a life partner rightly'],
                ['2027-04-01', 'Kerygma Days', 'Kerygma Days', 'Kujifunza Namna ya Kupeleka Ujumbe Maalum wa Injili', 'Learning how to deliver the message of the Gospel'],
                ['2027-06-01', 'Elimu ya Ujasiriamali na Biashara', 'Entrepreneurship and Business', 'Juni hadi Julai, kwa kushirikiana na LBS Foundation', 'June to July, with LBS Foundation'],
                ['2027-06-01', 'Wiki 10 za Mabadiliko', '10 Weeks of Transformation', 'Juni hadi Julai: Safari ya Kugundua Kusudi', 'June to July: Purpose Discovery Journey'],
                ['2027-08-01', 'Semina na Pongezi kwa Wahitimu', 'Seminar and Graduation', 'Event maalum ya kuwapongeza wahitimu', 'Honouring those who completed the journey'],
                ['2027-12-01', 'Kadosh Gathering', 'Kadosh Gathering', 'Mkutano maalum kwa ajili ya ushirika na kujengwa kiroho', 'A gathering for fellowship and spiritual growth'],
            ] as [$date, $sw, $en, $detailsSw, $detailsEn]) {
                Activity::create(['starts_on' => $date, 'month_only' => true, 'is_public' => true, 'title_sw' => $sw, 'title_en' => $en, 'details_sw' => $detailsSw, 'details_en' => $detailsEn, 'department_id' => $department]);
            }
        }
    }

    /** The first projects, each on the fund it uses. Skipped when a project exists. */
    public static function projects(): void
    {
        if (Project::exists()) {
            return;
        }
        $first = Fund::orderBy('id')->value('id');
        foreach ([
            ['Uendeshaji', 'Operations', 'operations', 'Monthly contribution', 0], ['Hema 2027', 'Tent 2027', 'building', 'Tent 2027', 30000000], ['Kadosh Gathering', 'Kadosh Gathering', 'event', 'Kadosh Gathering', 0],
            ['Vituo vya kanisa washirika', 'Church partner centres', 'outreach', 'Church partner centres', 0], ['Ustawi wa wanachama', 'Member welfare', 'welfare', 'Welfare', 0],
        ] as [$sw, $en, $nature, $fund, $budget]) {
            $fundId = Fund::where('name_en', $fund)->value('id') ?? ($nature === 'operations' ? $first : null);
            if ($fundId) {
                Project::create(['name_sw' => $sw, 'name_en' => $en, 'nature' => $nature, 'fund_id' => $fundId, 'budget' => $budget]);
            }
        }
    }
}
