<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContributionController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\PrayerController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\TestimonyController;
use App\Services\StateBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The JSON routes live here, not in routes/api.php, because the Vue app uses Laravel's own session and CSRF protection.
Route::prefix('api')->group(function () {
    Route::get('state', fn (Request $request, StateBuilder $state) => ['state' => $state->for($request->user())]);
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('demo', [AuthController::class, 'demo']);

    Route::middleware('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::put('password', [AuthController::class, 'password'])->middleware('throttle:20,15');
    });

    Route::middleware(['auth', 'active'])->group(function () {
        Route::put('profile', [AuthController::class, 'profile']);
        Route::delete('account', [AuthController::class, 'destroy'])->middleware('throttle:10,15');

        Route::post('contributions', [ContributionController::class, 'store']);
        Route::post('activities/{activity}/going', [ActivityController::class, 'going']);
        Route::post('activities/{activity}/attendance', [ActivityController::class, 'attendance']);
        Route::post('activities', [ActivityController::class, 'store']);
        Route::delete('activities/{activity}', [ActivityController::class, 'destroy']);

        Route::post('testimonies', [TestimonyController::class, 'store']);
        Route::put('testimonies/{testimony}', [TestimonyController::class, 'update']);
        Route::delete('testimonies/{testimony}', [TestimonyController::class, 'destroy']);
        Route::post('testimonies/{testimony}/amen', [TestimonyController::class, 'amen']);

        Route::post('prayers', [PrayerController::class, 'store']);
        Route::post('prayers/{prayer}/praying', [PrayerController::class, 'praying']);
        Route::post('prayers/{prayer}/answered', [PrayerController::class, 'answered']);
        Route::delete('prayers/{prayer}', [PrayerController::class, 'destroy']);

        Route::middleware('can:staff')->group(function () {
            Route::post('announcements', [AnnouncementController::class, 'store']);
            Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy']);
            Route::post('expenses', [ExpenseController::class, 'store']);
            Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve']);
            Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject']);
        });

        Route::get('contributions', [ContributionController::class, 'index'])->middleware('can:see-finance');

        Route::middleware('can:finance')->group(function () {
            Route::post('contributions/record', [ContributionController::class, 'record']);
            Route::post('contributions/{contribution}/confirm', [ContributionController::class, 'confirm']);
            Route::post('contributions/{contribution}/reject', [ContributionController::class, 'reject']);
            Route::post('contributions/{contribution}/void', [ContributionController::class, 'void']);
            Route::post('expenses/{expense}/pay', [ExpenseController::class, 'pay']);
        });

        Route::middleware('can:admin')->group(function () {
            Route::post('members', [MemberController::class, 'store']);
            Route::put('members/{member}', [MemberController::class, 'update']);
            Route::post('members/{member}/approve', [MemberController::class, 'approve']);
            Route::post('members/{member}/decline', [MemberController::class, 'decline']);
            Route::post('members/{member}/reset-password', [MemberController::class, 'resetPassword']);
            Route::post('testimonies/{testimony}/approve', [TestimonyController::class, 'approve']);
            Route::post('testimonies/{testimony}/reject', [TestimonyController::class, 'reject']);
            Route::post('testimonies/{testimony}/publish', [TestimonyController::class, 'publish']);
            Route::post('departments', [SetupController::class, 'saveDepartment']);
            Route::put('departments/{department}', [SetupController::class, 'saveDepartment']);
            Route::post('funds', [SetupController::class, 'saveFund']);
            Route::put('funds/{fund}', [SetupController::class, 'saveFund']);
            Route::put('weekly/{session}', [SetupController::class, 'weekly']);
        });
    });
});

Route::middleware(['auth', 'active'])->prefix('export')->group(function () {
    Route::get('members.csv', [ExportController::class, 'members'])->middleware('can:admin');
    Route::get('contributions.csv', [ExportController::class, 'contributions'])->middleware('can:see-finance');
    Route::get('expenses.csv', [ExportController::class, 'expenses'])->middleware('can:see-finance');
});

// Every other address opens the Vue app, which draws the right screen.
Route::view('/{any?}', 'app')->where('any', '^(?!api/|export/|up$).*');
