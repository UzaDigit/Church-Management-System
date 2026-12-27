<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['about_sw', 'about_en', 'coordinator', 'coordinator_phone', 'picture_version'];

    public function up(): void
    {
        foreach (['activities', 'weekly_sessions'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->text('about_sw')->nullable();
                $table->text('about_en')->nullable();
                $table->string('coordinator', 120)->nullable();
                $table->string('coordinator_phone', 30)->nullable();
                $table->unsignedBigInteger('picture_version')->nullable();
            });
        }
        // Apart from the rows, because the calendar reads a year of them at a time.
        Schema::create('programme_pictures', function (Blueprint $table) {
            $table->string('of', 40)->primary();   // activity-5, weekly-2
            $table->text('data');
        });
        // What a visitor signed up for before becoming a member.
        Schema::table('users', fn (Blueprint $table) => $table->foreignId('wants_activity_id')->nullable()->constrained('activities')->nullOnDelete());

        foreach ($this->words() as $table => $rows) {
            foreach ($rows as $title => [$sw, $en]) {
                DB::table($table)->where('title_sw', $title)->when($table === 'activities', fn ($q) => $q->whereNull('weekly_session_id'))->whereNull('about_sw')->update(['about_sw' => $sw, 'about_en' => $en]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('wants_activity_id'));
        Schema::dropIfExists('programme_pictures');
        foreach (['activities', 'weekly_sessions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
        }
    }

    /** First words for the programmes KDTC already has; its people change them on the calendar. */
    private function words(): array
    {
        return [
            'activities' => [
                'Mahusiano na Familia' => ["Kuchagua mwenzi wa maisha ni moja ya maamuzi makubwa utakayofanya. Programu hii inakusaidia kuuona uhusiano kwa mtazamo wa Biblia kabla ya kuingia kwenye ndoa.\n\nInawafaa vijana, wachumba na yeyote anayejiandaa kwa ndoa.", "Choosing a life partner is one of the biggest decisions you will make. This programme helps you see relationships through the Bible before you enter marriage.\n\nIt suits young people, couples who are engaged, and anyone preparing for marriage."],
                'Kerygma Days' => ["Siku za kujifunza jinsi ya kupeleka ujumbe wa Injili kwa usahihi na kwa ujasiri.\n\nInawafaa wahubiri, walimu, wainjilisti na kila mwamini anayetaka kumshuhudia Kristo.", "Days for learning how to deliver the message of the Gospel accurately and boldly.\n\nThey suit preachers, teachers, evangelists, and every believer who wants to witness for Christ."],
                'Elimu ya Ujasiriamali na Biashara' => ["Mafunzo ya kuanzisha na kuendesha biashara kwa kanuni za Ufalme, kwa kushirikiana na LBS Foundation.\n\nYanawafaa wenye biashara na wanaotaka kuanza.", "Training on starting and running a business by Kingdom principles, together with LBS Foundation.\n\nIt suits those who have a business and those who want to begin."],
                'Wiki 10 za Mabadiliko' => ["Wiki kumi za Safari ya Kugundua Kusudi: kujua wewe ni nani, kwa nini upo, na jinsi ya kuliishi kusudi la Mungu.\n\nAnayehudhuria angalau madarasa 7 kati ya 10 anahitimu na kupata cheti.", "Ten weeks of the Purpose Discovery Journey: knowing who you are, why you are here, and how to live God's purpose.\n\nThose who take at least 7 of the 10 classes graduate and receive a certificate."],
                'Semina na Pongezi kwa Wahitimu' => ["Siku ya kumshukuru Mungu na kuwapongeza waliohitimu Safari ya Kugundua Kusudi, pamoja na semina ya kuwaandaa kwa hatua inayofuata.\n\nWahitimu, familia zao na wanachama wote wanakaribishwa.", "A day to thank God and honour those who completed the Purpose Discovery Journey, with a seminar that prepares them for the next step.\n\nGraduates, their families and all members are welcome."],
                'Kadosh Gathering' => ["Mkutano wa mwaka wa familia ya KDTC: siku ya shukrani, ushirika na kujengwa kiroho.\n\nWanachama wote na wageni wao wanakaribishwa.", "The yearly gathering of the KDTC family: a day of thanksgiving, fellowship and spiritual growth.\n\nAll members and their guests are welcome."],
            ],
            'weekly_sessions' => [
                'Uanafunzi wa Jumapili' => ['Tunakutana kituoni kila Jumapili kujifunza Neno, kuuliza maswali na kuomba pamoja.', 'We meet at the centre every Sunday to learn the Word, ask questions and pray together.'],
                'Uanafunzi wa mtandaoni' => ['Kwa walio mbali na kituo: tunajifunza Neno pamoja mtandaoni kila Alhamisi, popote ulipo.', 'For those far from the centre: we learn the Word together online every Thursday, wherever you are.'],
            ],
        ];
    }
};
