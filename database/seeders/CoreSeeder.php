<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Department;
use App\Models\Fund;
use App\Models\WeeklySession;
use Illuminate\Database\Seeder;

/** KDTC's own departments, funds, weekly timetable and 2027 programmes. Runs once: it skips tables that have rows. */
class CoreSeeder extends Seeder
{
    public function run(): void
    {
        if (! Department::exists()) {
            foreach ([
                ['Uratibu wa Programu', 'Program Coordination', 'programmes'], ['Utawala', 'Administration', null], ['Usimamizi wa Jengo', 'Building Management', null],
                ['Media', 'Media', null], ['Ustawi', 'Welfare', null], ['Maombi', 'Prayer', 'prayer'], ['Fedha na Rasilimali', 'Finance and Resources', null],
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

        if (! WeeklySession::exists()) {
            WeeklySession::create(['weekday' => 0, 'start_time' => '16:30', 'title_sw' => 'Discipleship ya Jumapili', 'title_en' => 'Sunday discipleship', 'place_sw' => 'Kituoni', 'place_en' => 'At the centre']);
            WeeklySession::create(['weekday' => 4, 'start_time' => '20:30', 'title_sw' => 'Discipleship ya mtandaoni', 'title_en' => 'Online discipleship', 'place_sw' => 'Mtandaoni', 'place_en' => 'Online']);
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
}
