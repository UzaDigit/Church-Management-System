<?php

/**
 * Numbers KDTC works by, which an administrator may change in System setup (App\Support\Operating). [where, start, smallest, largest, step, Swahili, English]
 */
return [
    'graduate_weeks' => ['teaching', 7, 1, 10, 1, 'Masomo ya kuhudhuria ili kuhitimu, kwa kila darasa', 'Lessons to take before graduating, in every class'],
    'test_pass' => ['teaching', 75, 30, 100, 1, 'Jaribio la darasa: alama ya kufaulu, asilimia', 'Test of a class: pass mark, percent'],
    'test_each' => ['teaching', 2, 1, 5, 1, 'Jaribio la darasa: maswali ya kila somo kwa kila jaribio', 'Test of a class: questions of each lesson at every try'],
    'pretest_days' => ['teaching', 7, 0, 60, 1, 'Jaribio la awali: siku kabla ya darasa kuanza ambapo linajifungua lenyewe', 'Pre-Test: days before the class starts when it opens by itself'],
    'meeting_hours' => ['teaching', 3, 1, 12, 1, 'Saa ambazo kitufe cha mkutano wa mtandaoni kinabaki wazi', 'Hours the button of an online meeting stays open'],
    'bible_late' => ['teaching', 3, 1, 60, 1, 'Biblia: siku za kuchelewa kabla ya kuitwa amechelewa', 'Bible: days behind before someone counts as behind'],
    'bible_stopped' => ['teaching', 14, 3, 120, 1, 'Biblia: siku bila kusoma kabla ya kuitwa amesimama', 'Bible: days without reading before someone counts as stopped'],
    'growth_days' => ['teaching', 90, 30, 365, 1, 'Ukuaji: siku kabla ya kujitathmini tena', 'Growth: days before the next self-check'],
    'growth_low' => ['teaching', 3, 1.5, 4.5, 0.1, 'Ukuaji: chini ya hapa anahitaji msaada', 'Growth: below this needs help'],
    'growth_strong' => ['teaching', 4, 2, 5, 0.1, 'Ukuaji: kuanzia hapa yuko imara', 'Growth: from this on is strong'],
    'growth_area' => ['teaching', 2, 1, 4, 0.1, 'Ukuaji: eneo likiwa hapa au chini, mtu aangaliwe', 'Growth: an area at this or below needs attention'],
    'growth_drop' => ['teaching', 0.5, 0.1, 3, 0.1, 'Ukuaji: matokeo yakishuka kiasi hiki, mtu aangaliwe', 'Growth: a fall of this much needs attention'],
    'missed_sessions' => ['people', 3, 1, 12, 1, 'Vipindi vya kukosa kabla ya kufuatiliwa', 'Sessions missed before a member is followed up'],
    'steady_sessions' => ['people', 4, 1, 60, 1, 'Vipindi ndani ya siku 90 ili kuitwa anahudhuria mara kwa mara', 'Sessions in 90 days to count as attending regularly'],
    'mentor_quiet' => ['people', 21, 7, 120, 1, 'Ulezi wa kiroho: siku bila kukutana kabla ya mlezi kukumbushwa', 'Discipleship: days without meeting before the mentor is reminded'],
    'group_from' => ['people', 10, 2, 500, 1, 'Vikundi vya mikoa: wanachama wa mkoa mmoja wanaotosha mfumo kuunda kikundi', 'Groups of the regions: members of one region that are enough for the system to make a group'],
    'testimony_min' => ['people', 30, 5, 200, 1, 'Maneno machache zaidi ya ushuhuda', 'Fewest words of a testimony'],
    'testimony_max' => ['people', 120, 40, 400, 1, 'Maneno mengi zaidi ya ushuhuda', 'Most words of a testimony'],
    'upload_video' => ['more', 500, 20, 2000, 1, 'Ukubwa wa video, MB', 'Largest video, MB'],
    'upload_audio' => ['more', 150, 5, 500, 1, 'Ukubwa wa sauti, MB', 'Largest audio, MB'],
    'upload_document' => ['more', 50, 1, 300, 1, 'Ukubwa wa hati, MB', 'Largest document, MB'],
    'chat_image' => ['more', 8, 1, 25, 1, 'Mazungumzo: ukubwa wa picha, MB', 'Chat: largest picture, MB'],
    'chat_voice' => ['more', 10, 1, 50, 1, 'Mazungumzo: ukubwa wa sauti, MB', 'Chat: largest voice note, MB'],
    'chat_file' => ['more', 20, 1, 100, 1, 'Mazungumzo: ukubwa wa hati, MB', 'Chat: largest document, MB'],
];
