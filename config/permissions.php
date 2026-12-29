<?php

/**
 * What a leadership category may be allowed to do. The administrator ticks these on the Leadership page.
 * The rules that use the keys are in app/Models/User.php. A few things always stay with administrators: see 'admin_only'.
 * money = shown with a warning, because it touches KDTC's money.
 */
return [
    'groups' => [
        'people' => ['sw' => 'Watu', 'en' => 'People', 'items' => [
            'department' => ['sw' => 'Kuongoza idara yake: timu, matangazo ya idara, kazi, na kuomba fedha', 'en' => 'Lead their own department: team, department announcements, tasks and money requests'],
            'members' => ['sw' => 'Kuidhinisha na kusimamia wanachama wa kawaida', 'en' => 'Approve and manage ordinary members'],
            'care' => ['sw' => 'Ufuatiliaji wa wanachama wote, na kuwapa walezi wa kiroho', 'en' => 'Care and follow-up of all members, and giving them mentors'],
            'groups' => ['sw' => 'Kuunda na kusimamia vikundi vyote vya nyumbani', 'en' => 'Make and manage all home groups'],
            'prayer' => ['sw' => 'Kuona maombi ya "timu ya maombi tu"', 'en' => 'See requests meant for the prayer team only'],
            'testimonies' => ['sw' => 'Kuidhinisha shuhuda na kuziweka kwa umma', 'en' => 'Approve testimonies and put them on the public page'],
            'announce' => ['sw' => 'Kuweka matangazo kwa wanachama wote', 'en' => 'Post announcements to all members'],
        ]],
        'ministry' => ['sw' => 'Huduma', 'en' => 'Ministry', 'items' => [
            'activities' => ['sw' => 'Matukio, mahudhurio na zamu za idara yake', 'en' => 'Events, attendance and serving roster of their own department'],
            'activities_all' => ['sw' => 'Matukio, mahudhurio na zamu zote kwenye kalenda', 'en' => 'All events, attendance and serving rosters on the calendar'],
            'attendance' => ['sw' => 'Operator: kuthibitisha waliokuja kwenye matukio na madarasa yote', 'en' => 'Operator: tick who came to every event and class'],
            'bible' => ['sw' => 'Kuona ripoti ya usomaji wa Biblia na kuwakumbusha wanachama', 'en' => 'See the Bible reading report and remind members'],
            'gallery' => ['sw' => 'Picha za matukio yote, na kuziweka kwenye tovuti', 'en' => 'Pictures of all events, and putting them on the website'],
            'library' => ['sw' => 'Kuongeza vitu kwenye Maktaba', 'en' => 'Add to the Library'],
            'giftings' => ['sw' => 'Kuona vipawa vya wanachama wa idara yake', 'en' => 'See the giftings of their own department'],
            'giftings_all' => ['sw' => 'Kuona vipawa vya wanachama wote', 'en' => 'See the giftings of all members'],
        ]],
        'money' => ['sw' => 'Fedha na mali', 'en' => 'Money and property', 'items' => [
            'finance_see' => ['sw' => 'Kuona fedha zote, ripoti za fedha na bajeti', 'en' => 'See all money, financial reports and the budget', 'money' => true],
            'finance_handle' => ['sw' => 'Kuthibitisha michango na kulipa matumizi', 'en' => 'Confirm contributions and pay expenses', 'money' => true],
            'expenses_approve' => ['sw' => 'Kuidhinisha maombi ya fedha', 'en' => 'Approve money requests', 'money' => true],
            'projects' => ['sw' => 'Kufungua na kubadilisha miradi', 'en' => 'Open and change projects', 'money' => true],
            'assets' => ['sw' => 'Kusimamia mali za KDTC', 'en' => 'Manage KDTC property'],
            'report' => ['sw' => 'Kuandika Ripoti ya KDTC (inaonyesha fedha pia)', 'en' => 'Write the KDTC report (it also shows the finances)', 'money' => true],
        ]],
    ],
    // Having the first gives the second as well.
    'implies' => ['activities_all' => ['activities'], 'giftings_all' => ['giftings'], 'finance_handle' => ['finance_see']],
    'admin_only' => ['sw' => 'Kuteua viongozi, ruhusa, mipangilio, madarasa, uchambuzi wa ukuaji wa kiroho, na kukamilisha Ripoti ya KDTC hubaki kwa msimamizi mkuu.', 'en' => 'Appointing leaders, permissions, setup, classes, spiritual growth analysis and completing the KDTC report stay with the administrator.'],
];
