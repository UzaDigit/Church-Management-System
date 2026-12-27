<?php

/** The "About KDTC" page (/about). First words from kam.or.tz; the administrator changes them under Website and policies. */
$i = fn (string $icon, string $sw, string $en, string $swText, string $enText) => ['icon' => $icon, 'name' => ['sw' => $sw, 'en' => $en], 'text' => ['sw' => $swText, 'en' => $enText]];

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
        $i('idea', 'Kujenga mtazamo wa Biblia', 'Biblical worldview formation', 'Tunawafundisha waamini kuyatafsiri maisha kwa mwanga wa Neno la Mungu.', "Training believers to interpret life through the lens of God's Word."),
        $i('people', 'Uanafunzi na ulezi', 'Discipleship and mentorship', 'Tunajenga maisha kwa uanafunzi wa makusudi, ili kumwakisi Kristo katika kila eneo.', 'Building lives through intentional discipleship to reflect Christ in every area.'),
        $i('home', 'Kuishi Ufalme kwa vitendo', 'Practical Kingdom living', 'Tunatumia kanuni za Biblia kwenye changamoto halisi za familia, kazi, uongozi na jamii.', 'Applying biblical principles to real-life challenges in family, work, leadership and society.'),
    ],
    'work' => [
        $i('book', 'Mafundisho na mafunzo ya Biblia', 'Structured teachings and Bible training', 'Kujenga misingi imara katika Neno la Mungu.', "Building strong foundations in God's Word."),
        $i('idea', 'Semina za mtazamo wa Kikristo', 'Christian worldview seminars', 'Kuondoa dhana potofu na kuweka wazi mtazamo wa Biblia.', 'Clarifying misconceptions and biblical perspectives.'),
        $i('people', 'Ulezi na kukuza uongozi', 'Mentorship and leadership development', 'Kuwakuza viongozi wa kweli wa Ufalme.', 'Developing authentic Kingdom leaders.'),
        $i('media', 'Huduma kwa njia ya habari na mtandao', 'Media and digital outreach', 'Kurusha mafundisho kupitia majukwaa ya kidijitali.', 'Broadcasting teachings through digital platforms.'),
        $i('heart', 'Miradi ya kuwezesha jamii', 'Community empowerment projects', 'Kuonyesha upendo kwa vitendo na hekima ya Ufalme.', 'Reflecting practical love and Kingdom wisdom.'),
        $i('world', 'Umisheni wa uinjilisti', 'Global evangelism missions', 'Kuupanua Ufalme wa Mungu katika mataifa.', "Expanding God's Kingdom across nations."),
    ],
    'when' => ['sw' => 'Mafunzo haya hutolewa kulingana na maombi na kalenda yetu ya mwaka. Yanaombwa na kanisa au taasisi ya kidini pekee, si mtu binafsi.', 'en' => 'These trainings are given on request and according to our annual calendar. Only a church or a faith-based organisation can request them, not an individual.'],
    // Why each topic is taught.
    'training' => [
        $i('book', 'Mafundisho na mafunzo ya Biblia', 'Structured teachings and Bible training', 'Mkristo hawezi kukua bila msingi. Tunafundisha wokovu, maisha ya Ufalme na ukomavu wa Kikristo ili imani yako isimame juu ya Neno, si juu ya mazoea.', 'No Christian grows without a foundation. We teach salvation, Kingdom living and Christian maturity so that your faith stands on the Word and not on habit.'),
        $i('school', 'Darasa la uongozi', 'Leadership masterclass', 'Kanisa hukua kadiri viongozi wake wanavyokua. Tunawaandaa wachungaji, walimu na viongozi wa huduma waongoze kwa tabia ya Kristo.', 'A church grows as its leaders grow. We prepare pastors, teachers and ministry leaders to lead with the character of Christ.'),
        $i('counsel', 'Ushauri wa kiroho, mwongozo na ulezi', 'Spiritual counselling, guidance and mentorship', 'Hakuna anayekua peke yake. Kila mwanafunzi anahitaji mtu wa kumwongoza, ili naye aweze kuwafanya wengine kuwa wanafunzi.', 'No one grows alone. Every disciple needs someone to guide them, so that they too can disciple others.'),
        $i('work', 'Uinjilisti mahali pa kazi', 'Workplace evangelism', 'Watu wengi hutumia muda mwingi kazini kuliko kanisani. Tunafundisha waamini kuishi imani yao kazini na kumtambulisha Kristo hapo.', 'Many people spend more time at work than in church. We teach believers to live their faith at work and make Christ known there.'),
        $i('announce', 'Uinjilisti, umisheni na huduma kwa jamii', 'Evangelism, missions and community outreach', 'Yesu alituagiza tuende. Tunafundisha kuipeleka Injili kwa maneno na kwa matendo ya upendo yanayogusa jamii.', 'Jesus told us to go. We teach believers to carry the Gospel in words and in acts of love that touch the community.'),
        $i('business', 'Ushirika wa wafanyabiashara wa Ufalme', 'Kingdom business fellowship', 'Biashara pia ni sehemu ya kumtumikia Mungu. Tunafundisha kanuni za Ufalme ili waamini wafanye biashara kwa uaminifu na kuleta mvuto sokoni.', 'Business is also a place to serve God. We teach Kingdom principles so that believers trade with integrity and influence the marketplace.'),
        $i('music', 'Huduma ya sifa na kuabudu', 'Praise and worship ministry', 'Kuabudu ni zaidi ya kuimba. Tunawaandaa waabudu, kwaya na wahudumu wa muziki wawe na moyo wa ibada kabla ya kuwaongoza wengine.', 'Worship is more than singing. We prepare worshippers, choirs and music ministers to have a heart of worship before they lead others.'),
    ],
];
