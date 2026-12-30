<?php

/**
 * Everything the system tells people about. All of it appears inside the app; the administrator chooses what also goes by email,
 * and to which groups (Email notifications page), and by SMS (SMS notifications page: 'sms' and 'quiet' below). 'to' = groups that can get it, 'email' = ticked at the start.
 * The first events are the most important: when the daily limit is near, they go first.
 */
$all = ['admin', 'treasurer', 'leader', 'member'];
$office = ['admin', 'treasurer', 'leader'];

return [
    'limit' => 250,   // emails in a day at the start; many free plans allow 300, and certificates need room too
    // By SMS each one costs money, so few are ticked at the start, and the administrator first has to turn SMS notices on.
    'sms' => ['password' => $all, 'contribution_answer' => $all, 'pledge_due' => $all, 'sign' => $all, 'member_approved' => ['member'], 'activity_cancelled' => $all, 'duty' => $all],
    // An SMS is seen on a locked phone by whoever stands near. These say only what kind of notice it is, never a name or a reason.
    'quiet' => ['care', 'mentor', 'salvation', 'absence', 'prayer', 'testimony_new', 'testimony_answer', 'calling', 'growth', 'partner_new', 'member_left', 'gallery_ask', 'chat_report', 'chat_announce', 'chat_group', 'chat_mention', 'chat_missed'],
    'groups' => ['admin' => ['sw' => 'Wasimamizi', 'en' => 'Administrators'], 'treasurer' => ['sw' => 'Mhazini', 'en' => 'Treasurer'], 'leader' => ['sw' => 'Viongozi', 'en' => 'Leaders'], 'member' => ['sw' => 'Wanachama', 'en' => 'Members']],
    'sections' => ['security' => ['sw' => 'Usalama', 'en' => 'Security'], 'money' => ['sw' => 'Fedha', 'en' => 'Money'], 'people' => ['sw' => 'Wanachama', 'en' => 'Members'], 'classes' => ['sw' => 'Madarasa', 'en' => 'Classes'], 'ministry' => ['sw' => 'Huduma', 'en' => 'Ministry'], 'chat' => ['sw' => 'Mazungumzo', 'en' => 'Chat']],
    'events' => [
        'password' => ['in' => 'security', 'sw' => 'Nenosiri limebadilishwa', 'en' => 'Password changed or reset', 'to' => $all, 'email' => $all],
        'leadership' => ['in' => 'security', 'sw' => 'Uteuzi wa kiongozi au ruhusa kubadilika', 'en' => 'A leader appointed, or permissions changed', 'to' => $all, 'email' => $all],

        'leader_page' => ['in' => 'people', 'sw' => 'Wasifu wa umma wa kiongozi', 'en' => 'Public profile of a leader', 'to' => $office, 'email' => []],
        'backup' => ['in' => 'security', 'sw' => 'Nakala ya akiba haikutengenezwa', 'en' => 'A backup was not made', 'to' => ['admin'], 'email' => ['admin']],
        'account' => ['in' => 'security', 'sw' => 'Akaunti ya KDTC imeongezwa au imebadilishwa', 'en' => 'A KDTC account added or changed', 'to' => $office, 'email' => ['admin', 'treasurer']],
        'contribution_new' => ['in' => 'money', 'sw' => 'Mchango mpya', 'en' => 'New contribution', 'to' => $office, 'email' => ['admin', 'treasurer']],
        'contribution_answer' => ['in' => 'money', 'sw' => 'Risiti: mchango umethibitishwa, umekataliwa au umefutwa', 'en' => 'Receipt: contribution confirmed, declined or voided', 'to' => $all, 'email' => $all],
        'expense_new' => ['in' => 'money', 'sw' => 'Matumizi yanasubiri idhini', 'en' => 'Expense waiting for approval', 'to' => $office, 'email' => $office],
        'budget' => ['in' => 'money', 'sw' => 'Bajeti ya idara: imetumwa, imerudishwa au imeidhinishwa', 'en' => 'Department budget sent, returned or approved', 'to' => $office, 'email' => $office],
        'expense_pay' => ['in' => 'money', 'sw' => 'Matumizi ya kulipa', 'en' => 'Expense to pay', 'to' => $office, 'email' => $office],
        'expense_answer' => ['in' => 'money', 'sw' => 'Matumizi yameidhinishwa, yamekataliwa au yamelipwa', 'en' => 'Expense approved, declined or paid', 'to' => $office, 'email' => $office],
        'pledge_due' => ['in' => 'money', 'sw' => 'Kukumbusha ahadi kabla ya siku yake', 'en' => 'Reminder before a pledge is due', 'to' => $all, 'email' => $all],
        'monthly' => ['in' => 'money', 'sw' => 'Ripoti ya fedha ya kila mwezi', 'en' => 'Monthly financial report', 'to' => $office, 'email' => ['admin', 'treasurer']],
        'pledge_new' => ['in' => 'money', 'sw' => 'Ahadi mpya ya mchango', 'en' => 'New pledge', 'to' => $office, 'email' => []],
        'report' => ['in' => 'money', 'sw' => 'Ripoti ya KDTC imekamilishwa', 'en' => 'KDTC report completed', 'to' => $office, 'email' => ['admin', 'treasurer']],

        'sign' => ['in' => 'ministry', 'sw' => 'Ripoti inasubiri saini yako', 'en' => 'A report is waiting for your signature', 'to' => $all, 'email' => $all],

        'member_new' => ['in' => 'people', 'sw' => 'Mwanachama mpya amejisajili', 'en' => 'New member registered', 'to' => $office, 'email' => ['admin', 'leader']],
        'partner_new' => ['in' => 'people', 'sw' => 'Kanisa au taasisi inaomba ushirika au mafunzo', 'en' => 'A church or organisation asks for partnership or training', 'to' => ['admin'], 'email' => ['admin']],
        'member_approved' => ['in' => 'people', 'sw' => 'Uanachama umeidhinishwa au umekataliwa', 'en' => 'Membership approved or declined', 'to' => ['member'], 'email' => ['member']],
        'member_left' => ['in' => 'people', 'sw' => 'Mwanachama amefuta akaunti yake', 'en' => 'A member deleted their account', 'to' => $office, 'email' => ['admin']],
        'care' => ['in' => 'people', 'sw' => 'Umepewa mwanachama wa kumfuatilia', 'en' => 'A member to follow up was given to you', 'to' => $all, 'email' => $office],

        'mentor' => ['in' => 'people', 'sw' => 'Ulezi wa kiroho: kupewa mlezi au mwanafunzi, na kukumbushwa kukutana', 'en' => 'Discipleship: given a mentor or a disciple, and reminders to meet', 'to' => $all, 'email' => []],
        'group' => ['in' => 'people', 'sw' => 'Vikundi vya nyumbani: kujiunga, mahali pa kukutana, na kukumbushwa kuandika waliohudhuria', 'en' => 'Home groups: joining, where to meet, and reminders to write who came', 'to' => $all, 'email' => []],
        'salvation' => ['in' => 'people', 'sw' => 'Mwanachama yuko tayari kuokoka, au ameokoka', 'en' => 'A member is ready to be saved, or was saved', 'to' => $office, 'email' => ['admin', 'leader']],

        'graduate' => ['in' => 'classes', 'sw' => 'Kuhitimu na cheti kuwa tayari', 'en' => 'Graduation, certificate ready', 'to' => $all, 'email' => $all],
        'class_teacher' => ['in' => 'classes', 'sw' => 'Umepangiwa kufundisha', 'en' => 'You were given a class to teach', 'to' => $all, 'email' => $all],
        'class_joined' => ['in' => 'classes', 'sw' => 'Mwanachama amejiunga na darasa', 'en' => 'A member joined a class', 'to' => $all, 'email' => []],
        'class_test' => ['in' => 'classes', 'sw' => 'Jaribio la kabla au baada ya darasa limefunguliwa', 'en' => 'The test before or after a class is open', 'to' => $all, 'email' => []],
        'class_week' => ['in' => 'classes', 'sw' => 'Wiki mpya ya darasa imefunguliwa', 'en' => 'A new class week is open', 'to' => $all, 'email' => []],

        'activity_cancelled' => ['in' => 'ministry', 'sw' => 'Tukio limefutwa au tarehe imebadilika', 'en' => 'Event cancelled or moved', 'to' => $all, 'email' => $all],
        'announcement' => ['in' => 'ministry', 'sw' => 'Tangazo jipya', 'en' => 'New announcement', 'to' => $all, 'email' => []],
        'gallery' => ['in' => 'ministry', 'sw' => 'Picha mpya za tukio', 'en' => 'New pictures of an event', 'to' => $all, 'email' => []],
        'gallery_ask' => ['in' => 'ministry', 'sw' => 'Mtu anaomba picha iondolewe', 'en' => 'Someone asks for a picture to be removed', 'to' => $office, 'email' => ['admin']],
        'duty' => ['in' => 'ministry', 'sw' => 'Zamu ya kuhudumu: kupangiwa, kukumbushwa na majibu', 'en' => 'Serving roster: a duty given, reminders and answers', 'to' => $all, 'email' => $all],
        'absence' => ['in' => 'ministry', 'sw' => 'Mwanachama hatahudhuria tukio au darasa', 'en' => 'A member will not attend an event or a class', 'to' => $office, 'email' => []],
        'activity_new' => ['in' => 'ministry', 'sw' => 'Tukio jipya kwenye kalenda', 'en' => 'New event on the calendar', 'to' => $all, 'email' => []],
        'prayer' => ['in' => 'ministry', 'sw' => 'Ombi jipya la maombi (maneno yake hayatumwi)', 'en' => 'New prayer request (its words are never sent)', 'to' => $all, 'email' => []],
        'testimony_new' => ['in' => 'ministry', 'sw' => 'Ushuhuda unasubiri idhini', 'en' => 'Testimony waiting for approval', 'to' => $office, 'email' => ['admin']],
        'testimony_answer' => ['in' => 'ministry', 'sw' => 'Jibu la ushuhuda', 'en' => 'Answer about a testimony', 'to' => $all, 'email' => []],
        'task' => ['in' => 'ministry', 'sw' => 'Kazi mpya, au kazi imekamilika', 'en' => 'New task, or a task finished', 'to' => $all, 'email' => $office],
        'calling' => ['in' => 'ministry', 'sw' => 'Matokeo ya wito yamefunguliwa', 'en' => 'Calling result opened', 'to' => $all, 'email' => []],
        'bible_done' => ['in' => 'ministry', 'sw' => 'Mwanachama amemaliza Biblia nzima', 'en' => 'A member finished the whole Bible', 'to' => $all, 'email' => ['admin']],
        'bible' => ['in' => 'ministry', 'sw' => 'Kumbusho la kusoma Biblia', 'en' => 'Bible reading reminder', 'to' => $all, 'email' => []],
        'growth' => ['in' => 'ministry', 'sw' => 'Kumbusho la kujitathmini', 'en' => 'Self-check reminder', 'to' => $all, 'email' => []],
        'chat_report' => ['in' => 'chat', 'sw' => 'Ujumbe umeripotiwa', 'en' => 'A chat message was reported', 'to' => ['admin'], 'email' => ['admin']],
        'chat_announce' => ['in' => 'chat', 'sw' => 'Tangazo kwenye mazungumzo', 'en' => 'Announcement in the chat', 'to' => $all, 'email' => []],
        'chat_group' => ['in' => 'chat', 'sw' => 'Kuongezwa kwenye kikundi, maombi ya kujiunga na majibu yake', 'en' => 'Added to a group, requests to join and their answers', 'to' => $all, 'email' => []],
        'chat_mention' => ['in' => 'chat', 'sw' => 'Umetajwa kwenye mazungumzo', 'en' => 'Mentioned in a chat', 'to' => $all, 'email' => $all],
        'chat_missed' => ['in' => 'chat', 'sw' => 'Ujumbe ambao haujasomwa', 'en' => 'Messages not read yet', 'to' => $all, 'email' => $all],
    ],
];
