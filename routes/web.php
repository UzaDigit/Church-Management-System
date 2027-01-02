<?php

use App\Http\Controllers\AbsenceController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\CentreController;
use App\Http\Controllers\CodeController;
use App\Http\Controllers\BibleController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CallingController;
use App\Http\Controllers\CareController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatGroupController;
use App\Http\Controllers\ChoiceController;
use App\Http\Controllers\ClassController;
use App\Http\Controllers\ContributionController;
use App\Http\Controllers\DepartmentReportController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\GrowthController;
use App\Http\Controllers\LeadershipController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\NumberController;
use App\Http\Controllers\OrganisationReportController;
use App\Http\Controllers\PaperController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PartnerPageController;
use App\Http\Controllers\InfoController;
use App\Http\Controllers\LeaderController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PledgeController;
use App\Http\Controllers\PrayerController;
use App\Http\Controllers\LoginRecordController;
use App\Http\Controllers\ProgrammeController;
use App\Http\Controllers\PublicClassController;
use App\Http\Controllers\RecordController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportShareController;
use App\Http\Controllers\ReportSignatureController;
use App\Http\Controllers\DutyController;
use App\Http\Controllers\HomeGroupController;
use App\Http\Controllers\MentorController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\SeriesController;
use App\Http\Controllers\SafariController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TestimonyController;
use App\Models\LoginRecord;
use App\Services\StateBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The JSON routes live here, not in routes/api.php, because the Vue app uses Laravel's own session and CSRF protection.
Route::prefix('api')->group(function () {
    Route::get('state', function (Request $request, StateBuilder $state) {
        $request->user() && LoginRecord::visit($request, $request->user());

        return ['state' => $state->for($request->user())];
    });
    Route::get('public/gallery', [GalleryController::class, 'index']);
    Route::get('public/gallery/{album}', [GalleryController::class, 'show'])->whereNumber('album');
    Route::get('public/classes', [PublicClassController::class, 'index']);
    Route::get('public/lessons/{week}', [PublicClassController::class, 'lesson'])->whereNumber('week');
    Route::get('public/leaders', [LeaderController::class, 'index']);
    Route::get('public/programmes', [ProgrammeController::class, 'index']);
    Route::get('public/info', [InfoController::class, 'show']);
    Route::get('public/legal/{name}', [SiteController::class, 'legal'])->whereIn('name', SiteController::TEXTS);
    Route::get('public/safari', [SafariController::class, 'words']);
    Route::post('public/safari/yes', [SafariController::class, 'yes'])->middleware('throttle:8,60,safari-yes');
    Route::post('public/safari/question', [SafariController::class, 'question'])->middleware('throttle:10,60,safari-ask');
    Route::post('public/safari/finished', [SafariController::class, 'finished'])->middleware('throttle:20,60,safari-end');
    Route::get('public/partners', [PartnerPageController::class, 'index']);
    Route::post('public/partners', [PartnerController::class, 'store'])->middleware('throttle:partners');
    Route::post('public/visit', [NumberController::class, 'visit'])->middleware('throttle:60,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('password/forgot', [CodeController::class, 'forgot'])->middleware('throttle:code');
    Route::post('password/reset', [CodeController::class, 'reset'])->middleware('throttle:login');
    Route::post('demo', [AuthController::class, 'demo']);
    Route::post('realtime/left', [ChatController::class, 'left']);   // only from the live server, with its key

    Route::middleware('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('membership/again', [AuthController::class, 'again'])->middleware('throttle:10,60');   // declined, and asks once more
        Route::post('safari/question', [SafariController::class, 'question'])->middleware('throttle:10,60,safari');
        Route::put('about/salvation', [AuthController::class, 'salvation']);   // also while waiting for approval
        Route::put('password', [AuthController::class, 'password'])->middleware('throttle:20,15');
        Route::post('phone/code', [CodeController::class, 'checkPhone'])->middleware('throttle:3,15,phone-code');
        Route::post('phone/confirm', [CodeController::class, 'confirmPhone'])->middleware('throttle:15,15,phone-try');
    });

    Route::middleware(['auth', 'active'])->group(function () {
        Route::put('about', [AuthController::class, 'about']);
        Route::put('profile', [AuthController::class, 'profile']);
        Route::delete('account', [AuthController::class, 'destroy'])->middleware('throttle:10,15');

        Route::post('contributions', [ContributionController::class, 'store']);
        Route::post('contributions/{contribution}/withdraw', [ContributionController::class, 'withdraw']);
        Route::post('activities/{activity}/going', [ActivityController::class, 'going']);
        Route::post('activities/{activity}/attendance', [ActivityController::class, 'attendance']);
        Route::get('activities/topic/{topic}', [ActivityController::class, 'topic'])->where('topic', '(event|class)-[0-9]{1,9}');
        Route::post('activities', [ActivityController::class, 'store']);
        Route::put('activities/{activity}', [ActivityController::class, 'update']);
        Route::delete('activities/{activity}', [ActivityController::class, 'destroy']);

        Route::post('testimonies', [TestimonyController::class, 'store']);
        Route::put('testimonies/{testimony}', [TestimonyController::class, 'update']);
        Route::delete('testimonies/{testimony}', [TestimonyController::class, 'destroy']);
        Route::post('testimonies/{testimony}/show-photo', [TestimonyController::class, 'showPhoto']);
        Route::post('testimonies/{testimony}/amen', [TestimonyController::class, 'amen']);

        Route::post('prayers', [PrayerController::class, 'store']);
        Route::post('prayers/{prayer}/praying', [PrayerController::class, 'praying']);
        Route::post('prayers/{prayer}/answered', [PrayerController::class, 'answered']);
        Route::delete('prayers/{prayer}', [PrayerController::class, 'destroy']);

        Route::get('my-public-profile', [LeaderController::class, 'mine']);
        Route::put('my-public-profile', [LeaderController::class, 'saveMine']);
        Route::post('photo', [PhotoController::class, 'store'])->middleware('throttle:20,10');
        Route::delete('photo', [PhotoController::class, 'destroy']);
        Route::post('notices/read', [SetupController::class, 'readNotices']);

        Route::post('my-place', [LoginRecordController::class, 'phone'])->middleware('throttle:30,60,my-place');
        Route::delete('my-place', [LoginRecordController::class, 'stop']);
        Route::get('my-logins', [LoginRecordController::class, 'mine']);
        Route::middleware('can:admin')->group(function () {
            Route::get('logins', [LoginRecordController::class, 'index']);
            Route::put('safari/words', [SafariController::class, 'save']);
            Route::get('logins/{member}', [LoginRecordController::class, 'member'])->whereNumber('member');
        });
        Route::get('my-centre', [CentreController::class, 'show']);
        Route::get('absences', [AbsenceController::class, 'mine']);
        Route::post('absences', [AbsenceController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('absences/{absence}', [AbsenceController::class, 'destroy']);
        Route::get('absences/all', [AbsenceController::class, 'index']);
        Route::get('attendance', [AttendanceController::class, 'index']);
        Route::post('attendance', [AttendanceController::class, 'tick']);
        // Checked in the controller: whoever manages events, or was given the gallery.
        Route::post('gallery', [GalleryController::class, 'save']);
        Route::put('gallery/{album}', [GalleryController::class, 'save'])->whereNumber('album');
        Route::put('gallery/{album}/shown', [GalleryController::class, 'showTo']);
        Route::delete('gallery/{album}', [GalleryController::class, 'destroy'])->whereNumber('album');
        Route::post('gallery/{album}/upload', [GalleryController::class, 'upload']);
        Route::post('gallery/{album}/photos', [GalleryController::class, 'store']);
        Route::put('gallery/photos/{photo}', [GalleryController::class, 'photo']);
        Route::delete('gallery/photos/{photo}', [GalleryController::class, 'remove']);
        Route::post('gallery/photos/{photo}/ask', [GalleryController::class, 'ask'])->middleware('throttle:10,60,gallery-ask');

        Route::get('classes', [ClassController::class, 'index']);
        Route::get('classes/sources', [ClassController::class, 'sources']);
        Route::post('classes', [ClassController::class, 'save']);
        Route::put('classes/{class}', [ClassController::class, 'save']);
        Route::put('classes/{class}/students', [ClassController::class, 'students']);
        Route::get('classes/{class}/posters/{lang}', [ClassController::class, 'posters'])->whereIn('lang', ['sw', 'en']);
        Route::put('classes/{class}/week', [ClassController::class, 'mark']);
        Route::post('classes/{class}/enrol', [ClassController::class, 'enrol']);
        Route::put('classes/{class}/weeks/{week}', [ClassController::class, 'saveWeek'])->whereNumber('week');
        Route::put('classes/{class}/weeks/{week}/picture', [ClassController::class, 'picture'])->whereNumber('week');
        Route::post('classes/{class}/weeks/{week}/activate', [ClassController::class, 'activate'])->whereNumber('week');
        Route::post('classes/{class}/weeks/{week}/done', [ClassController::class, 'claim'])->whereNumber('week');
        Route::delete('classes/{class}/weeks/{week}/materials/{resource}', [ClassController::class, 'removeMaterial'])->whereNumber('week');

        Route::prefix('chat')->group(function () {
            Route::get('/', [ChatController::class, 'index']);
            Route::get('people', [ChatController::class, 'people']);
            Route::get('people/{member}/photo', [ChatController::class, 'personPhoto'])->whereNumber('member');
            Route::get('search', [ChatController::class, 'search'])->middleware('throttle:40,1,chat-search');
            Route::get('changes', [ChatController::class, 'changes']);
            Route::get('session', [ChatController::class, 'session']);
            Route::get('waiting', [ChatController::class, 'waiting']);
            Route::post('all-members', [ChatGroupController::class, 'announcements']);   // everyone, unless the rules of the chat say otherwise
            Route::post('received', [ChatController::class, 'received']);
            Route::post('direct', [ChatController::class, 'direct'])->middleware('throttle:60,60,chat-direct');
            Route::put('settings', [ChatController::class, 'settings']);
            Route::post('block/{member}', [ChatController::class, 'block'])->whereNumber('member');
            Route::get('push', [ChatController::class, 'pushKey']);
            Route::post('push', [ChatController::class, 'subscribe'])->middleware('throttle:30,60,chat-push');
            Route::delete('push', [ChatController::class, 'unsubscribe']);
            Route::put('messages/{message}', [ChatController::class, 'update'])->whereNumber('message');
            Route::delete('messages/{message}', [ChatController::class, 'destroy'])->whereNumber('message');
            Route::post('messages/{message}/react', [ChatController::class, 'react'])->whereNumber('message')->middleware('throttle:120,1,chat-react');
            Route::post('messages/{message}/pin', [ChatController::class, 'pin'])->whereNumber('message');
            Route::post('messages/{message}/report', [ChatController::class, 'report'])->whereNumber('message')->middleware('throttle:20,60,chat-report');
            Route::get('files/{message}', [ChatController::class, 'file'])->whereNumber('message');

            Route::middleware('can:admin')->group(function () {
                Route::get('admin', [ChatGroupController::class, 'index']);
                Route::put('admin/setting', [ChatGroupController::class, 'setting']);
                Route::put('admin/reports/{report}', [ChatGroupController::class, 'review'])->whereNumber('report');
                Route::post('groups', [ChatGroupController::class, 'save']);
                Route::delete('{conversation}', [ChatGroupController::class, 'destroy'])->whereNumber('conversation');
                Route::post('{conversation}/archive', [ChatGroupController::class, 'archive'])->whereNumber('conversation');
                Route::post('{conversation}/members', [ChatGroupController::class, 'add'])->whereNumber('conversation');
                Route::put('{conversation}/members/{member}/leader', [ChatGroupController::class, 'lead'])->whereNumber(['conversation', 'member']);
            });

            // Everything below is for people of that conversation only; the controllers check it (App\Services\Chat).
            Route::whereNumber('conversation')->prefix('{conversation}')->group(function () {
                Route::get('/', [ChatController::class, 'show']);
                Route::put('/', [ChatGroupController::class, 'save']);
                Route::get('messages', [ChatController::class, 'messages']);
                Route::post('messages', [ChatController::class, 'store'])->middleware('throttle:60,1,chat-send');
                Route::post('upload', [ChatController::class, 'upload'])->middleware('throttle:60,10,chat-upload');
                Route::post('read', [ChatController::class, 'read']);
                Route::post('mute', [ChatController::class, 'mute']);
                Route::post('ask', [ChatController::class, 'ask'])->middleware('throttle:20,60,chat-ask');
                Route::post('leave', [ChatController::class, 'leave']);
                Route::get('picture', [ChatController::class, 'picture']);
                Route::get('audience', [ChatController::class, 'audience']);
                Route::delete('members/{member}', [ChatGroupController::class, 'remove'])->whereNumber('member');
                Route::put('members/{member}/silence', [ChatGroupController::class, 'silence'])->whereNumber('member');
                Route::post('requests/{member}', [ChatGroupController::class, 'answer'])->whereNumber('member');
            });
        });

        Route::get('pledges', [PledgeController::class, 'index']);
        Route::post('pledges', [PledgeController::class, 'store']);
        Route::delete('pledges/{pledge}', [PledgeController::class, 'destroy']);

        Route::get('calling', [CallingController::class, 'index']);
        Route::get('calling/members', [CallingController::class, 'members']);
        Route::post('calling', [CallingController::class, 'store'])->middleware('throttle:20,60');
        Route::delete('calling/{assessment}', [CallingController::class, 'destroy']);
        Route::get('bible/search', [BibleController::class, 'search'])->middleware('throttle:60,1');
        Route::get('bible/versions', [BibleController::class, 'versions']);
        Route::put('bible/versions', [BibleController::class, 'versions']);
        Route::get('bible', [BibleController::class, 'index']);
        Route::post('bible', [BibleController::class, 'start']);
        Route::post('bible/again', [BibleController::class, 'again']);
        Route::put('bible/read', [BibleController::class, 'read']);
        Route::get('bible/report', [BibleController::class, 'report']);
        Route::post('bible/remind', [BibleController::class, 'remind']);
        Route::get('bible/report/{member}', [BibleController::class, 'person']);
        Route::get('growth', [GrowthController::class, 'index']);
        Route::get('growth/analysis', [GrowthController::class, 'analysis']);
        Route::post('growth/remind', [GrowthController::class, 'remind']);
        Route::put('growth/{check}', [GrowthController::class, 'share']);
        Route::post('growth', [GrowthController::class, 'store']);
        Route::delete('growth/{check}', [GrowthController::class, 'destroy']);

        Route::get('library', [LibraryController::class, 'index']);
        Route::post('library/upload', [LibraryController::class, 'upload'])->middleware('throttle:60,60');
        Route::post('library', [LibraryController::class, 'store']);
        Route::put('library/series/{series}', [SeriesController::class, 'update']);
        Route::delete('library/series/{series}', [SeriesController::class, 'destroy']);
        Route::put('library/{resource}', [LibraryController::class, 'update'])->whereNumber('resource');
        Route::put('library/{resource}/thumb', [LibraryController::class, 'setThumb']);
        Route::put('library/{resource}/poster', [LibraryController::class, 'setPoster'])->whereNumber('resource');
        Route::put('library/series/{series}/poster', [LibraryController::class, 'setSeriesPoster']);
        Route::delete('library/{resource}', [LibraryController::class, 'destroy']);

        Route::get('tasks', [TaskController::class, 'index']);
        Route::post('tasks', [TaskController::class, 'store']);
        Route::put('tasks/{task}', [TaskController::class, 'update']);
        Route::post('tasks/{task}/finish', [TaskController::class, 'finish']);
        Route::delete('tasks/{task}', [TaskController::class, 'destroy']);

        Route::get('mentors', [MentorController::class, 'index']);
        Route::get('mentors/all', [MentorController::class, 'all']);
        Route::post('mentors/ask', [MentorController::class, 'ask']);
        Route::post('mentors', [MentorController::class, 'store']);
        Route::post('mentors/{mentorship}/end', [MentorController::class, 'end']);
        Route::put('mentors/{mentorship}/next', [MentorController::class, 'plan']);
        Route::post('mentors/{mentorship}/meetings', [MentorController::class, 'meeting']);
        Route::put('mentors/{mentorship}/meetings/{meeting}', [MentorController::class, 'meeting']);
        Route::delete('mentors/{mentorship}/meetings/{meeting}', [MentorController::class, 'forget']);

        Route::get('home-groups', [HomeGroupController::class, 'index']);
        Route::post('home-groups', [HomeGroupController::class, 'save']);
        Route::put('home-groups/guardian', [HomeGroupController::class, 'guard']);
        Route::put('home-groups/{group}', [HomeGroupController::class, 'save']);
        Route::delete('home-groups/{group}', [HomeGroupController::class, 'destroy']);
        Route::post('home-groups/{group}/join', [HomeGroupController::class, 'join']);
        Route::put('home-groups/{group}/members', [HomeGroupController::class, 'members']);
        Route::post('home-groups/{group}/plans', [HomeGroupController::class, 'propose']);
        Route::put('home-groups/{group}/plans/{plan}/come', [HomeGroupController::class, 'come']);
        Route::put('home-groups/{group}/plans/{plan}/choose', [HomeGroupController::class, 'choose']);
        Route::delete('home-groups/{group}/plans/{plan}', [HomeGroupController::class, 'drop']);
        Route::put('home-groups/{group}/meeting', [HomeGroupController::class, 'meeting']);
        Route::delete('home-groups/{group}/meetings/{meeting}', [HomeGroupController::class, 'forget']);

        Route::get('duties', [DutyController::class, 'index']);
        Route::post('activities/{activity}/duties', [DutyController::class, 'store']);
        Route::post('activities/{activity}/duties/copy', [DutyController::class, 'copy']);
        Route::post('duties/{duty}/answer', [DutyController::class, 'answer']);
        Route::delete('duties/{duty}', [DutyController::class, 'destroy']);

        Route::get('classes/{class}/test', [TestController::class, 'show']);
        Route::post('classes/{class}/test', [TestController::class, 'answer']);
        Route::get('class-comparison', [TestController::class, 'comparison']);
        Route::get('classes/{class}/pretest', [TestController::class, 'pre']);
        Route::post('classes/{class}/pretest', [TestController::class, 'answerPre']);
        Route::put('classes/{class}/pretest', [TestController::class, 'openPre']);
        Route::get('classes/{class}/test/all', [TestController::class, 'manage']);
        Route::put('classes/{class}/test/open', [TestController::class, 'openAfter']);
        Route::put('classes/{class}/test', [TestController::class, 'save']);
        Route::delete('classes/{class}/test', [TestController::class, 'reset']);

        Route::get('care', [CareController::class, 'index']);
        Route::post('care', [CareController::class, 'store']);
        Route::put('care/{follow}', [CareController::class, 'assign']);
        Route::post('care/{follow}/finish', [CareController::class, 'finish']);

        Route::middleware('can:staff')->group(function () {
            Route::get('budgets', [BudgetController::class, 'index']);
            Route::put('budgets/plan', [BudgetController::class, 'plan']);
            // Checked in the controller: administrators, and whoever handles the money.
            Route::put('budgets', [BudgetController::class, 'share']);
            Route::post('budgets/return', [BudgetController::class, 'giveBack']);
            Route::post('budgets/approve', [BudgetController::class, 'approve']);
            Route::post('announcements', [AnnouncementController::class, 'store']);
            Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy']);
            Route::get('expenses', [ExpenseController::class, 'index']);
            Route::post('expenses', [ExpenseController::class, 'store']);
            Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve']);
            Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject']);
            Route::post('expenses/{expense}/withdraw', [ExpenseController::class, 'withdraw']);
        });

        // Checked in the controller: administrators, and the building leader and assistants.
        Route::get('assets', [AssetController::class, 'index']);
        Route::get('assets/bills', [AssetController::class, 'bills']);
        Route::post('assets', [AssetController::class, 'save']);
        Route::put('assets/{asset}', [AssetController::class, 'save']);
        Route::delete('assets/{asset}', [AssetController::class, 'destroy']);

        Route::middleware('can:see-finance')->group(function () {
            Route::get('contributions', [ContributionController::class, 'index']);
            // Checked in the controller: whoever handles the money, never the giver.
            Route::post('contributions/{contribution}/confirm', [ContributionController::class, 'confirm']);
            Route::post('contributions/{contribution}/reject', [ContributionController::class, 'reject']);
            Route::get('accounts', [AccountController::class, 'index']);
            Route::get('accounts/{account}/ledger', [AccountController::class, 'ledger'])->whereNumber('account');
            Route::get('statement', [ReportController::class, 'statement']);
            Route::get('accounting', [AccountingController::class, 'show'])->middleware('can:accounting');
        });

        Route::middleware('can:finance')->group(function () {
            Route::post('contributions/record', [ContributionController::class, 'record']);
            Route::post('account-moves', [AccountController::class, 'move']);
            Route::delete('account-moves/{move}', [AccountController::class, 'cancelMove']);
            Route::put('accounts/assign', [AccountController::class, 'assign']);
            Route::post('contributions/{contribution}/void', [ContributionController::class, 'void']);
            Route::post('expenses/{expense}/pay', [ExpenseController::class, 'pay']);
            Route::put('expenses/{expense}/kind', [AccountingController::class, 'sort']);
            Route::post('debts', [AccountingController::class, 'debt']);
            Route::post('debts/{debt}/payments', [AccountingController::class, 'pay']);
            Route::delete('debts/{debt}', [AccountingController::class, 'drop']);
            Route::delete('debt-payments/{payment}', [AccountingController::class, 'unpay']);
        });

        Route::middleware('can:members')->group(function () {
            Route::get('members/details', [MemberController::class, 'details']);
            Route::put('members/{member}/details', [MemberController::class, 'saveDetails']);
            Route::post('members', [MemberController::class, 'store']);
            Route::put('members/{member}', [MemberController::class, 'update']);
            Route::put('members/{member}/status', [MemberController::class, 'status']);
            Route::delete('members/{member}', [MemberController::class, 'destroy']);
            Route::post('members/{member}/approve', [MemberController::class, 'approve']);
            Route::post('members/{member}/decline', [MemberController::class, 'decline']);
            Route::post('members/{member}/reset-password', [MemberController::class, 'resetPassword']);
        });

        Route::middleware('can:testimonies')->group(function () {
            Route::post('testimonies/{testimony}/approve', [TestimonyController::class, 'approve']);
            Route::post('testimonies/{testimony}/reject', [TestimonyController::class, 'reject']);
            Route::post('testimonies/{testimony}/photo', [TestimonyController::class, 'approvePhoto']);
            Route::post('testimonies/{testimony}/publish', [TestimonyController::class, 'publish']);
        });

        Route::middleware('can:projects')->group(function () {
            Route::post('projects', [SetupController::class, 'saveProject']);
            Route::put('projects/{project}', [SetupController::class, 'saveProject']);
        });
        Route::get('department-report', [DepartmentReportController::class, 'mine']);
        Route::put('department-report', [DepartmentReportController::class, 'write']);
        Route::middleware('can:report')->group(function () {
            Route::get('department-reports', [DepartmentReportController::class, 'board']);
            Route::post('department-reports/remind', [DepartmentReportController::class, 'remind'])->middleware('throttle:10,10');
            Route::post('department-reports/back', [DepartmentReportController::class, 'giveBack']);
        });
        Route::get('source/{kind}', [ReportController::class, 'source'])->middleware('throttle:240,1');
        Route::get('analytics/{section}', [ReportController::class, 'analytics'])->whereIn('section', \App\Services\Analytics::SECTIONS);
        Route::prefix('papers/{kind}')->whereIn('kind', ['statement', 'accounting', 'analytics', 'comparison', 'calling', 'giftings', 'receipt'])->group(function () {
            Route::get('/', [PaperController::class, 'show']);
            Route::post('/', [PaperController::class, 'sign'])->middleware('throttle:30,10');
            Route::delete('/', [PaperController::class, 'unsign']);
            Route::post('ask', [PaperController::class, 'ask'])->middleware('throttle:20,10');
        });
        Route::get('kdtc-report', [OrganisationReportController::class, 'show'])->middleware('can:see-report');
        Route::get('my-signature', [\App\Http\Controllers\OwnSignatureController::class, 'show']);
        Route::delete('my-signature', [\App\Http\Controllers\OwnSignatureController::class, 'destroy']);
        Route::get('sign-reports', [ReportSignatureController::class, 'mine']);
        Route::get('sign-reports/{report}', [ReportSignatureController::class, 'open'])->whereNumber('report');
        Route::post('sign-reports/{report}', [ReportSignatureController::class, 'sign'])->whereNumber('report');
        Route::get('shared-reports', [ReportShareController::class, 'mine']);
        Route::get('shared-reports/{report}', [ReportShareController::class, 'open'])->whereNumber('report');
        Route::put('kdtc-report', [OrganisationReportController::class, 'save'])->middleware('can:report');

        Route::middleware('can:admin')->group(function () {
            Route::get('audit', [AuditController::class, 'index']);
            Route::get('overview', [ReportController::class, 'overview']);
            Route::get('records', [RecordController::class, 'index']);
            Route::get('records-bin', [RecordController::class, 'bin']);
            Route::get('records-history', [RecordController::class, 'history']);
            Route::post('records-bin/{bin}', [RecordController::class, 'restore']);
            Route::delete('records-bin/{bin}', [RecordController::class, 'forget']);
            Route::get('records/{type}', [RecordController::class, 'rows']);
            Route::put('records/{type}/{id}', [RecordController::class, 'update'])->whereNumber('id');
            Route::post('records/{type}/{id}/switch', [RecordController::class, 'switch'])->whereNumber('id');
            Route::delete('records/{type}/{id}', [RecordController::class, 'destroy'])->whereNumber('id');
            Route::get('certificates', [CertificateController::class, 'index']);
            Route::put('certificates/start', [CertificateController::class, 'start']);
            Route::put('certificates/mail', [CertificateController::class, 'mail']);
            Route::post('certificates/test', [CertificateController::class, 'test'])->middleware('throttle:10,60');
            Route::put('certificates/{certificate}', [CertificateController::class, 'update']);
            Route::post('certificates/{certificate}/email', [CertificateController::class, 'email']);
            Route::post('certificates/{certificate}/whatsapp', [CertificateController::class, 'whatsapp']);
            Route::get('automation', [AutomationController::class, 'index']);
            Route::put('automation', [AutomationController::class, 'save']);
            Route::post('automation/backup', [AutomationController::class, 'backup'])->middleware('throttle:5,60,backup');
            Route::get('sms', [SmsController::class, 'index']);
            Route::get('sms/log', [SmsController::class, 'sent']);
            Route::put('sms', [SmsController::class, 'save']);
            Route::put('sms/connection', [SmsController::class, 'connect']);
            Route::put('sms/{member}', [SmsController::class, 'person'])->whereNumber('member');
            Route::post('sms/retry', [SmsController::class, 'retry'])->middleware('throttle:10,10');
            Route::post('sms/test', [SmsController::class, 'test'])->middleware('throttle:5,60,sms-test');
            Route::get('emails', [EmailController::class, 'index']);
            Route::get('emails/log', [EmailController::class, 'sent']);
            Route::put('emails', [EmailController::class, 'save']);
            Route::put('emails/{member}', [EmailController::class, 'person']);
            Route::post('emails/retry', [EmailController::class, 'retry'])->middleware('throttle:10,10');
            Route::post('emails/test', [EmailController::class, 'test'])->middleware('throttle:10,60');
            Route::get('leadership', [LeadershipController::class, 'index']);
            Route::post('leadership', [LeadershipController::class, 'save']);
            Route::put('leadership/{leadership}', [LeadershipController::class, 'save']);
            Route::put('leadership/{leadership}/name', [LeadershipController::class, 'rename']);
            Route::delete('leadership/{leadership}', [LeadershipController::class, 'destroy']);
            Route::put('members/{member}/leadership', [LeadershipController::class, 'appoint']);
            Route::put('members/{member}/office', [LeadershipController::class, 'office']);
            Route::post('setup/{kind}/{id}/switch', [SetupController::class, 'switch'])->whereIn('kind', ['funds', 'projects', 'centres'])->whereNumber('id');
            Route::delete('setup/{kind}/{id}', [SetupController::class, 'remove'])->whereIn('kind', ['funds', 'projects', 'centres', 'departments'])->whereNumber('id');
            Route::post('departments', [SetupController::class, 'saveDepartment']);
            Route::put('departments/{department}', [SetupController::class, 'saveDepartment']);
            Route::post('accounts', [AccountController::class, 'save']);
            Route::put('accounts/{account}', [AccountController::class, 'save'])->whereNumber('account');
            Route::delete('accounts/{account}', [AccountController::class, 'destroy']);
            Route::post('funds', [SetupController::class, 'saveFund']);
            Route::put('funds/{fund}', [SetupController::class, 'saveFund']);
            Route::put('kdtc-report/signatures', [ReportSignatureController::class, 'choose']);
            Route::post('kdtc-report/signatures/remind', [ReportSignatureController::class, 'remind'])->middleware('throttle:20,10');
            Route::get('kdtc-report/shares', [ReportShareController::class, 'index']);
            Route::post('kdtc-report/shares', [ReportShareController::class, 'store'])->middleware('throttle:30,10');
            Route::post('kdtc-report/shares/{share}/email', [ReportShareController::class, 'email'])->middleware('throttle:60,10');
            Route::post('kdtc-report/shares/{share}/whatsapp', [ReportShareController::class, 'whatsapp']);
            Route::delete('kdtc-report/shares/{share}', [ReportShareController::class, 'destroy']);
            Route::post('kdtc-report/complete', [OrganisationReportController::class, 'complete']);
            Route::post('kdtc-report/reopen', [OrganisationReportController::class, 'reopen']);
            Route::get('settings/choices', [ChoiceController::class, 'index']);
            Route::put('settings/choices/{list}', [ChoiceController::class, 'save'])->whereAlpha('list');
            Route::put('settings/rules', [ChoiceController::class, 'rules']);
            Route::put('settings/lessons/{key?}', [ChoiceController::class, 'lessons']);
            Route::get('settings/site', [SiteController::class, 'show']);
            Route::get('settings/leaders', [LeaderController::class, 'all']);
            Route::post('settings/leaders', [LeaderController::class, 'store']);
            Route::put('settings/leaders/{leader}', [LeaderController::class, 'update']);
            Route::post('settings/leaders/{leader}/remind', [LeaderController::class, 'remind']);
            Route::post('settings/leaders/{leader}/up', [LeaderController::class, 'up']);
            Route::delete('settings/leaders/{leader}', [LeaderController::class, 'destroy']);
            Route::put('settings/info', [InfoController::class, 'save']);
            Route::post('settings/founder-photo', [InfoController::class, 'savePhoto']);
            Route::put('programmes/{kind}/{id}', [ProgrammeController::class, 'update'])->whereIn('kind', ['weekly', 'activity'])->whereNumber('id');
            Route::put('settings/front', [SiteController::class, 'saveFront']);
            Route::put('settings/about', [SiteController::class, 'saveAbout']);
            Route::put('settings/contact', [SiteController::class, 'saveContact']);
            Route::put('settings/legal/{name}', [SiteController::class, 'saveLegal'])->whereIn('name', SiteController::TEXTS);
            Route::get('partners', [PartnerController::class, 'index']);
            Route::get('partners/profiles', [PartnerPageController::class, 'all']);
            Route::put('partners/profiles/{centre}', [PartnerPageController::class, 'update']);
            Route::get('partners/{partner}/logo', [PartnerController::class, 'logo']);
            Route::post('partners/{partner}/approve', [PartnerController::class, 'approve']);
            Route::post('partners/{partner}/decline', [PartnerController::class, 'decline']);
            Route::delete('partners/{partner}', [PartnerController::class, 'destroy']);
            Route::get('settings/numbers', [NumberController::class, 'index']);
            Route::put('settings/numbers', [NumberController::class, 'save']);
            Route::put('settings/calling', [SetupController::class, 'callingGift']);
            Route::post('calling/open/{member}', [CallingController::class, 'open']);
            Route::post('centres', [SetupController::class, 'saveCentre']);
            Route::put('centres/{centre}', [SetupController::class, 'saveCentre']);
            Route::post('weekly', [SetupController::class, 'saveWeekly']);
            Route::put('weekly/{session}', [SetupController::class, 'saveWeekly']);
            Route::post('weekly/{session}/switch', [SetupController::class, 'switchWeekly']);
            Route::delete('weekly/{session}', [SetupController::class, 'endWeekly']);
        });
    });
});

Route::middleware(['auth', 'active'])->prefix('export')->group(function () {
    Route::get('budget.csv', [BudgetController::class, 'export']);
    Route::get('calling-sample.docx', [CallingController::class, 'word']);
    Route::get('calling/{assessment}.docx', [CallingController::class, 'word']);
    Route::get('class-comparison/{class}.docx', [TestController::class, 'word'])->whereNumber('class');
    Route::get('giftings.docx', [CallingController::class, 'overviewWord']);
    Route::get('backup/{backup}', [AutomationController::class, 'download'])->whereNumber('backup')->middleware('can:admin');
    Route::get('certificate-sample', [CertificateController::class, 'sampleFile'])->middleware('can:admin');
    Route::get('certificate/{certificate}', [CertificateController::class, 'file']);
    Route::get('bible.csv', [BibleController::class, 'csv']);
    Route::get('members.csv', [ExportController::class, 'members'])->middleware('can:members');
    Route::get('contributions.csv', [ExportController::class, 'contributions'])->middleware('can:see-finance');
    Route::get('shared-report/{report}.docx', [ReportShareController::class, 'openWord'])->whereNumber('report');
    Route::get('analytics.{format}', [ReportController::class, 'analyticsFile'])->whereIn('format', ['docx', 'xlsx'])->middleware('throttle:30,10');
    Route::get('kdtc-report.docx', [OrganisationReportController::class, 'word'])->middleware('can:see-report');
    Route::get('statement.docx', [ReportController::class, 'statementWord'])->middleware('can:see-finance');
    Route::get('accounting.docx', [AccountingController::class, 'word'])->middleware('can:accounting');
    Route::get('accounting.xlsx', [AccountingController::class, 'excel'])->middleware('can:accounting');
    Route::get('statement.csv', [ReportController::class, 'statementCsv'])->middleware('can:see-finance');
    Route::get('accounts/{account}.csv', [AccountController::class, 'csv'])->whereNumber('account')->middleware('can:see-finance');
    Route::get('expenses.csv', [ExportController::class, 'expenses'])->middleware('can:see-finance');
});

Route::get('photos/leaders/{leader}', [LeaderController::class, 'photo']);
Route::get('photos/partners/{centre}', [PartnerPageController::class, 'logo']);
Route::get('photos/founder', [InfoController::class, 'photo']);
Route::get('photos/testimonies/{testimony}', [PhotoController::class, 'testimony']);
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('files/certificate-design', [CertificateController::class, 'design']);
    Route::get('files/library/{resource}', [LibraryController::class, 'file']);
    Route::get('files/library/{resource}/thumb', [LibraryController::class, 'thumb']);
});
Route::get('photos/members/{member}', [PhotoController::class, 'member'])->middleware(['auth', 'active']);

// Pictures on the public page.
Route::get('picha/programu/{kind}/{id}/{lang?}', [ProgrammeController::class, 'show'])->where('lang', 'en')->whereIn('kind', ['weekly', 'activity', 'class'])->whereNumber('id');
Route::get('picha/somo/{week}', [PublicClassController::class, 'weekPicture']);
Route::get('picha/mfululizo/{series}', [SeriesController::class, 'picture']);
Route::get('picha/kifaa/{resource}', [PublicClassController::class, 'itemPicture'])->middleware('throttle:120,1');

// The member's own link, sent by email or WhatsApp.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('cheti/mfano', [CertificateController::class, 'sampleShow']);
    Route::get('cheti/mfano/pdf', [CertificateController::class, 'sampleShared']);
    Route::get('cheti/{token}', [CertificateController::class, 'show'])->whereAlphaNumeric('token');
    Route::get('cheti/{token}/pdf', [CertificateController::class, 'shared'])->whereAlphaNumeric('token');
});

// Every other address opens the Vue app, which draws the right screen.
Route::get('/somo/{week}', [PublicClassController::class, 'lessonPage'])->whereNumber('week');
Route::get('/darasa/{class}', [ShareController::class, 'studyClass'])->whereNumber('class');
Route::get('/maktaba/{series?}', [ShareController::class, 'library'])->whereNumber('series');
Route::get('/maktaba/somo/{item}', [ShareController::class, 'item'])->whereNumber('item');
Route::get('/safari', [SafariController::class, 'page']);
Route::get('/gallery/{album}', [GalleryController::class, 'page'])->whereNumber('album');
Route::get('/gallery/{album}/cover.jpg', [GalleryController::class, 'cover'])->whereNumber('album');
Route::view('/{any?}', 'app')->where('any', '^(?!api/|export/|photos/|files/|up$).*');
