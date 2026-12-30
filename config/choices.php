<?php

/**
 * The lists people choose from, which an administrator may change in System setup (App\Support\Choices). These are the starting ones.
 * in = where the setup page shows it; used = the columns that hold the key (json: a list of keys); fixed = the system itself uses it, so it can
 * be renamed but not switched off. A key is stored in the records: never change one that is here.
 */
return [
    // Who a person is at KDTC (User::title), not what they may do. free: also what came with the system may be removed, when nobody holds it.
    'offices' => ['in' => 'people', 'sw' => 'Vyeo vya KDTC', 'en' => 'KDTC titles', 'used' => ['users.office_key'], 'fixed' => [], 'free' => true, 'items' => [
        'executive' => ['Mkurugenzi Mtendaji', 'Executive Director'], 'secretary' => ['Katibu Mkuu', 'General Secretary'], 'treasurer' => ['Mhazini', 'Treasurer'], 'chair' => ['Mwenyekiti', 'Chairperson'],
        'advisor' => ['Mshauri', 'Advisor'], 'coordinator' => ['Mratibu wa programu', 'Programme Coordinator']]],
    'natures' => ['in' => 'money', 'sw' => 'Aina za miradi', 'en' => 'Kinds of projects', 'used' => ['projects.nature'], 'fixed' => ['other'], 'items' => [
        'operations' => ['Uendeshaji', 'Operations'], 'building' => ['Ujenzi', 'Building'], 'event' => ['Tukio', 'Event'], 'training' => ['Mafunzo', 'Training'],
        'outreach' => ['Huduma na vituo', 'Outreach'], 'welfare' => ['Ustawi', 'Welfare'], 'other' => ['Nyingine', 'Other']]],
    // Buying property is not a cost of that day: App\Services\Accounting puts it on the balance sheet.
    'expense_kinds' => ['in' => 'money', 'sw' => 'Aina za matumizi', 'en' => 'Kinds of expenses', 'used' => ['expenses.category'], 'fixed' => ['property', 'other'], 'items' => [
        'rent' => ['Kodi ya ukumbi au ofisi', 'Rent'], 'utilities' => ['Umeme, maji na usafi', 'Electricity, water and cleaning'], 'internet' => ['Intaneti na simu', 'Internet and phone'], 'transport' => ['Usafiri na malazi', 'Transport and lodging'],
        'food' => ['Chakula na vinywaji', 'Food and drinks'], 'materials' => ['Vifaa vidogo na uchapishaji', 'Small supplies and printing'], 'pay' => ['Posho na malipo ya watu', 'Allowances and pay'], 'welfare' => ['Msaada kwa wahitaji', 'Help to people in need'],
        'repairs' => ['Matengenezo', 'Repairs'], 'publicity' => ['Matangazo na media', 'Publicity and media'], 'charges' => ['Makato ya benki na simu', 'Bank and mobile charges'], 'property' => ['Kununua mali (viti, vyombo, kiwanja)', 'Buying property (chairs, equipment, land)'], 'other' => ['Mengine', 'Other']]],
    // Here the key is also what is written on receipts and in the Excel files.
    'methods' => ['in' => 'money', 'sw' => 'Njia za malipo', 'en' => 'Ways of paying', 'used' => ['contributions.method', 'accounts.method'], 'fixed' => ['Cash', 'Bank'], 'named' => true, 'items' => [
        'M-Pesa' => ['M-Pesa', 'M-Pesa'], 'Airtel Money' => ['Airtel Money', 'Airtel Money'], 'Mixx by Yas' => ['Mixx by Yas', 'Mixx by Yas'], 'HaloPesa' => ['HaloPesa', 'HaloPesa'], 'Bank' => ['Benki', 'Bank'], 'Cash' => ['Taslimu', 'Cash']]],
    'conditions' => ['in' => 'money', 'sw' => 'Hali za mali', 'en' => 'Conditions of property', 'used' => ['assets.condition'], 'fixed' => ['good', 'repair', 'broken'], 'items' => [
        'good' => ['Nzuri', 'Good'], 'repair' => ['Inahitaji matengenezo', 'Needs repair'], 'broken' => ['Imeharibika', 'Broken']]],
    'care' => ['in' => 'people', 'sw' => 'Sababu za ufuatiliaji', 'en' => 'Reasons for follow-up', 'used' => ['follow_ups.reason'], 'fixed' => ['absent', 'salvation', 'encourage'], 'items' => [
        'absent' => ['Hajahudhuria', 'Has been absent'], 'new' => ['Mwanachama mpya', 'New member'], 'salvation' => ['Wokovu', 'Salvation'], 'visit' => ['Kutembelewa', 'Visit'], 'encourage' => ['Kutiwa moyo', 'Encouragement'], 'other' => ['Nyingine', 'Other']]],
    'absence' => ['in' => 'people', 'sw' => 'Sababu za kutohudhuria', 'en' => 'Reasons for not attending', 'used' => ['absences.reason'], 'fixed' => ['other'], 'items' => [
        'travel' => ['Safari', 'Travelling'], 'illness' => ['Ugonjwa', 'Illness'], 'work' => ['Kazi', 'Work'], 'study' => ['Masomo au mtihani', 'Studies or an exam'], 'family' => ['Jambo la kifamilia', 'A family matter'], 'transport' => ['Usafiri', 'Transport'], 'other' => ['Nyingine', 'Other']]],
    'duties' => ['in' => 'people', 'sw' => 'Zamu za kuhudumu', 'en' => 'Duties on the serving roster', 'used' => ['duties.role'], 'fixed' => ['other'], 'items' => [
        'lead' => ['Kuongoza ibada', 'Leading the service'], 'preach' => ['Kuhubiri', 'Preaching'], 'teach' => ['Kufundisha', 'Teaching'], 'worship' => ['Kuongoza sifa', 'Leading worship'], 'prayer' => ['Kuongoza maombi', 'Leading prayer'], 'usher' => ['Kupokea watu', 'Ushering'],
        'media' => ['Media na sauti', 'Media and sound'], 'offering' => ['Sadaka', 'Offering'], 'clean' => ['Usafi na maandalizi', 'Cleaning and preparation'], 'other' => ['Nyingine', 'Other']]],
    'groups' => ['in' => 'people', 'sw' => 'Aina za vikundi vya mazungumzo', 'en' => 'Kinds of chat groups', 'used' => ['conversations.purpose'], 'fixed' => ['other', 'home'], 'items' => [
        'choir' => ['Kwaya', 'Choir'], 'ushers' => ['Wahudumu', 'Ushers'], 'youth' => ['Vijana', 'Youth'], 'bible' => ['Kusoma Biblia', 'Bible study'], 'prayer' => ['Waombaji', 'Prayer warriors'], 'leaders' => ['Viongozi', 'Leaders'], 'class' => ['Darasa', 'Class'], 'home' => ['Kikundi cha nyumbani', 'Home group'], 'other' => ['Nyingine', 'Other']]],
    'reports' => ['in' => 'people', 'sw' => 'Sababu za kuripoti ujumbe', 'en' => 'Reasons for reporting a message', 'used' => ['message_reports.reason'], 'fixed' => ['other'], 'items' => [
        'insult' => ['Matusi au dharau', 'Insults or contempt'], 'indecent' => ['Maneno au picha zisizofaa', 'Indecent words or pictures'], 'money' => ['Anaomba fedha au anatapeli', 'Asks for money or cheats'], 'threat' => ['Vitisho au unyanyasaji', 'Threats or harassment'], 'false' => ['Mafundisho au habari za uongo', 'False teaching or news'], 'other' => ['Nyingine', 'Other']]],
    'testimonies' => ['in' => 'people', 'sw' => 'Mada za shuhuda', 'en' => 'Subjects of testimonies', 'used' => ['testimonies.category'], 'fixed' => [], 'items' => [
        'purpose' => ['Kusudi', 'Purpose'], 'growth' => ['Ukuaji wa kiroho', 'Spiritual growth'], 'family' => ['Familia', 'Family'], 'healing' => ['Uponyaji', 'Healing'], 'provision' => ['Riziki', 'Provision'], 'salvation' => ['Wokovu', 'Salvation']]],
    'umbrellas' => ['in' => 'partners', 'sw' => 'Jumuiya za makanisa na taasisi', 'en' => 'Bodies churches and organisations are under', 'used' => ['partner_applications.umbrella', 'centres.umbrella'], 'fixed' => ['other', 'none'], 'items' => [
        'cct' => ['CCT: Jumuiya ya Kikristo Tanzania', 'CCT: Christian Council of Tanzania'], 'cpct' => ['CPCT: Baraza la Makanisa ya Kipentekoste Tanzania', 'CPCT: Council of Pentecostal Churches of Tanzania'],
        'tec' => ['TEC: Baraza la Maaskofu Katoliki Tanzania', 'TEC: Tanzania Episcopal Conference (Catholic)'], 'sda' => ['Kanisa la Waadventista Wasabato', 'Seventh-day Adventist Church'],
        'bakwata' => ['BAKWATA: Baraza Kuu la Waislamu Tanzania', 'BAKWATA: National Muslim Council of Tanzania'], 'other' => ['Umoja mwingine', 'Another body'], 'none' => ['Hatuko chini ya umoja wowote', 'Not under any body']]],
    'equipment' => ['in' => 'partners', 'sw' => 'Vifaa vya mahali pa mafunzo', 'en' => 'Equipment at a place of training', 'used' => ['partner_applications.equipment'], 'json' => true, 'fixed' => [], 'items' => [
        'projector' => ['Projekta au skrini', 'Projector or screen'], 'sound' => ['Vyombo vya sauti', 'Sound system'], 'internet' => ['Intaneti', 'Internet'], 'power' => ['Umeme', 'Electricity'], 'chairs' => ['Viti vya kutosha', 'Enough chairs']]],
    // The items of these three are in config/calling.php.
    'heart' => ['in' => 'teaching', 'sw' => 'Wito: moyo na mzigo', 'en' => 'Calling: heart', 'used' => ['calling_assessments.heart_tags'], 'json' => true, 'fixed' => []],
    'abilities' => ['in' => 'teaching', 'sw' => 'Wito: ujuzi', 'en' => 'Calling: abilities', 'used' => ['calling_assessments.ability_tags'], 'json' => true, 'fixed' => []],
    'experiences' => ['in' => 'teaching', 'sw' => 'Wito: uliyopitia', 'en' => 'Calling: experiences', 'used' => ['calling_assessments.experience_tags'], 'json' => true, 'fixed' => []],
];
