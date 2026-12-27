<?php

/** The "About KDTC" page (/about). First words from kam.or.tz; the administrator changes them under Website and policies. */
$i = fn (string $sw, string $en, string $swText, string $enText, ?string $swNote = null, ?string $enNote = null) => ['name' => ['sw' => $sw, 'en' => $en], 'text' => ['sw' => $swText, 'en' => $enText], 'note' => ['sw' => $swNote, 'en' => $enNote]];

return [
    'story' => [
        'sw' => "Kingdom Discipleship Training Centre (KDTC) ilizaliwa kutokana na safari binafsi ya mwanzilishi wetu, Eng. Kabenda Balete. Yote yalianza alipoandika kitabu chake, 'Maisha ni Zaidi ya Chakula', ambamo alitafakari maswali mazito kuhusu maisha.\n\nBaada ya kuichunguza Biblia nzima, alipata jibu katika Luka 12:23: maisha ni zaidi ya chakula, na mwili ni zaidi ya mavazi. Ufunuo huu ulimfungua macho kuona ukweli wa ndani zaidi: Wakristo wengi, bila kujua, wanaishi kwa kanuni za dunia badala ya mtazamo wa Biblia.\n\nKDTC ilianzishwa ili kujibu hitaji hili. Tunawaandaa waamini kuishi kwa mtazamo wa Biblia, kuenenda katika kusudi la Mungu, na kudhihirisha Ufalme wake hapa duniani.",
        'en' => "Kingdom Discipleship Training Centre (KDTC) was born out of a deep personal journey by our founder, Eng. Kabenda Balete. It all began with the writing of his book, 'Maisha ni Zaidi ya Chakula' ('Living Beyond Survival'), where he wrestled with profound questions about life.\n\nAfter a deep search through the entire Bible, he found the answer in Luke 12:23: life is more than food, and the body more than clothes. This revelation opened his eyes to a deeper truth: many Christians unknowingly live by worldly principles rather than the biblical worldview.\n\nKDTC was founded to respond to this urgent need. We equip believers to live according to a biblical worldview, to walk in alignment with God's purpose, and to manifest the reality of His Kingdom here on earth.",
    ],
    'mission' => ['sw' => 'Hatujengi maarifa tu; tunainua kizazi kinachoongozwa na Ufalme ulio ndani yao.', 'en' => 'We are not just building knowledge; we are raising a generation governed by the Kingdom within.'],
    'verse' => ['sw' => 'Maisha ni zaidi ya chakula, na mwili ni zaidi ya mavazi. Luka 12:23', 'en' => 'Life is more than food, and the body more than clothes. Luke 12:23'],
    'founder' => ['name' => 'Eng. Kabenda Balete', 'title' => ['sw' => 'Mwanzilishi wa huduma', 'en' => 'Ministry founder']],
    'belief' => ['sw' => 'Tunaamini mabadiliko ya kweli hutokea waamini wanapoandaliwa si kwa maarifa tu, bali kwa mtazamo wa Ufalme.', 'en' => 'We believe true transformation happens when believers are equipped not just with knowledge, but with a Kingdom mindset.'],
    'approach' => [
        $i('Kujenga mtazamo wa Biblia', 'Biblical worldview formation', 'Tunawafundisha waamini kuyatafsiri maisha kwa mwanga wa Neno la Mungu.', "Training believers to interpret life through the lens of God's Word."),
        $i('Uanafunzi na ulezi', 'Discipleship and mentorship', 'Tunajenga maisha kwa uanafunzi wa makusudi, ili kumwakisi Kristo katika kila eneo.', 'Building lives through intentional discipleship to reflect Christ in every area.'),
        $i('Kuishi Ufalme kwa vitendo', 'Practical Kingdom living', 'Tunatumia kanuni za Biblia kwenye changamoto halisi za familia, kazi, uongozi na jamii.', 'Applying biblical principles to real-life challenges in family, work, leadership and society.'),
    ],
    'work' => [
        $i('Mafundisho na mafunzo ya Biblia', 'Structured teachings and Bible training', 'Kujenga misingi imara katika Neno la Mungu.', "Building strong foundations in God's Word."),
        $i('Semina za mtazamo wa Kikristo', 'Christian worldview seminars', 'Kuondoa dhana potofu na kuweka wazi mtazamo wa Biblia.', 'Clarifying misconceptions and biblical perspectives.'),
        $i('Ulezi na kukuza uongozi', 'Mentorship and leadership development', 'Kuwakuza viongozi wa kweli wa Ufalme.', 'Developing authentic Kingdom leaders.'),
        $i('Huduma kwa njia ya habari na mtandao', 'Media and digital outreach', 'Kurusha mafundisho kupitia majukwaa ya kidijitali.', 'Broadcasting teachings through digital platforms.'),
        $i('Miradi ya kuwezesha jamii', 'Community empowerment projects', 'Kuonyesha upendo kwa vitendo na hekima ya Ufalme.', 'Reflecting practical love and Kingdom wisdom.'),
        $i('Umisheni wa uinjilisti', 'Global evangelism missions', 'Kuupanua Ufalme wa Mungu katika mataifa.', "Expanding God's Kingdom across nations."),
    ],
    'training' => [
        $i('Mafundisho na mafunzo ya Biblia', 'Structured teachings and Bible training', 'Kozi za mtandaoni na ana kwa ana kuhusu wokovu wa kibiblia, maisha ya Ufalme na ukomavu wa Kikristo.', 'Online and physical courses on biblical salvation, Kingdom living, and Christian maturity.', 'Wiki 12 · Mtandaoni na ana kwa ana · Ngazi zote', '12 weeks · Online and in person · All levels'),
        $i('Darasa la uongozi', 'Leadership masterclass', 'Mafunzo ya vitendo ya kuwaandaa wachungaji, walimu, viongozi wa huduma na wanafunzi wanaochipukia.', 'Practical training for equipping pastors, teachers, ministry leaders, and emerging disciples.', 'Wiki 8 · Warsha za kina · Ngazi ya kati hadi ya juu', '8 weeks · Intensive workshops · Intermediate to advanced'),
        $i('Ushauri wa kiroho, mwongozo na ulezi', 'Spiritual counselling, guidance and mentorship', 'Ulezi wa mtu mmoja mmoja na wa vikundi, kuwalea viongozi watakaowafanya wengine kuwa wanafunzi.', 'One-on-one and group mentoring to nurture leaders who will disciple others.', 'Endelevu · Mmoja mmoja na vikundi · Ngazi zote', 'Ongoing · One-on-one and groups · All levels'),
        $i('Uinjilisti mahali pa kazi', 'Workplace evangelism', 'Kuwafundisha waamini kuunganisha imani na taaluma zao, na kuzifikia sehemu zao za kazi kwa ajili ya Kristo.', 'Training believers to integrate faith into their professional lives and reach their workplaces for Christ.', 'Wiki 6 · Vipindi vya jioni · Ngazi zote', '6 weeks · Evening sessions · All levels'),
        $i('Uinjilisti, umisheni na huduma kwa jamii', 'Evangelism, missions and community outreach', 'Warsha za uinjilisti, kampeni maalum, uinjilisti sokoni, miradi ya hisani na huduma za jamii zenye Injili kiini chake.', 'Evangelism workshops, targeted campaigns, marketplace evangelism, charity projects, and Gospel-centred community impact.', 'Wiki 4 hadi 12 · Njia mchanganyiko · Ngazi zote', '4 to 12 weeks · Mixed delivery · All levels'),
        $i('Ushirika wa wafanyabiashara wa Ufalme', 'Kingdom business fellowship', 'Kuwawezesha waamini kuleta mvuto kwenye soko kwa kanuni za Ufalme.', 'Empowering believers to influence the marketplace through Kingdom principles.', 'Endelevu · Mikutano ya kila mwezi · Wafanyabiashara', 'Ongoing · Monthly meetings · Business professionals'),
        $i('Huduma ya sifa na kuabudu', 'Praise and worship ministry', 'Kuwafundisha na kuwaandaa waabudu, kwaya na wahudumu wa muziki kuwaongoza waamini katika uwepo wa Mungu.', "Training and equipping worshippers, choirs, and music ministers to lead believers into God's presence.", 'Wiki 10 · Warsha za vitendo · Anayeanza hadi ngazi ya juu', '10 weeks · Practical workshops · Beginner to advanced'),
    ],
];
