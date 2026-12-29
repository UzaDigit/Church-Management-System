<?php

/**
 * The parts of the KDTC report, in their order. The administrator chooses which of them a member may read, or puts in a file.
 * figures = what the part takes from OrganisationReport::build; texts = what leaders wrote. money = shown with a warning.
 * Whatever is not listed here never leaves the server for a member (App\Support\ReportParts).
 */
return [
    'message' => ['sw' => 'Ujumbe wa kiongozi', 'en' => 'Message from the leader', 'texts' => ['message']],
    'summary' => ['sw' => 'Muhtasari', 'en' => 'Summary', 'figures' => ['headline']],
    'achievements' => ['sw' => 'Mafanikio makuu', 'en' => 'Main achievements', 'texts' => ['achievements']],
    'leadership' => ['sw' => 'Uongozi na menejimenti', 'en' => 'Leadership and management', 'figures' => ['leaders']],
    'members' => ['sw' => 'Uanachama', 'en' => 'Membership', 'figures' => ['members', 'profile']],
    'growth' => ['sw' => 'Ukuaji wa kiroho', 'en' => 'Spiritual growth', 'figures' => ['growth']],
    'classes' => ['sw' => 'Madarasa na vyeti', 'en' => 'Classes and certificates', 'figures' => ['classes', 'certificates', 'tests']],
    'together' => ['sw' => 'Ulezi wa kiroho, vikundi vya nyumbani na kuhudumu', 'en' => 'One-to-one discipleship, home groups and serving', 'figures' => ['together']],
    'community' => ['sw' => 'Shuhuda, maombi, Biblia, maktaba na mawasiliano', 'en' => 'Testimonies, prayer, Bible, library and communication', 'figures' => ['community', 'bible', 'library', 'calling', 'care', 'reach']],
    'salvation' => ['sw' => 'Wokovu', 'en' => 'Salvation', 'figures' => ['salvation']],
    'activities' => ['sw' => 'Shughuli na programu', 'en' => 'Activities and programmes', 'figures' => ['activities'], 'texts' => ['activities']],
    'partners' => ['sw' => 'Makanisa na taasisi washirika', 'en' => 'Partner churches and organisations', 'figures' => ['partners']],
    'projects' => ['sw' => 'Miradi', 'en' => 'Projects', 'figures' => ['projects'], 'texts' => ['projects']],
    'departments' => ['sw' => 'Idara', 'en' => 'Departments', 'figures' => ['departments', 'department_reports'], 'texts' => ['departments']],
    'finance' => ['sw' => 'Fedha, ahadi na mali', 'en' => 'Finances, pledges and property', 'figures' => ['finance', 'pledges', 'assets', 'budget'], 'money' => true],
    'challenges' => ['sw' => 'Changamoto', 'en' => 'Challenges', 'texts' => ['challenges']],
    'lessons' => ['sw' => 'Tuliyojifunza', 'en' => 'What we learned', 'texts' => ['lessons']],
    'plans' => ['sw' => 'Mipango ya kipindi kijacho', 'en' => 'Plans for the next period', 'figures' => ['coming'], 'texts' => ['plans']],
    'thanks' => ['sw' => 'Shukrani', 'en' => 'Thanks', 'texts' => ['thanks']],
];
