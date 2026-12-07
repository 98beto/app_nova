<?php

use App\Enums\UserRole;
use App\Http\Controllers\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\PromotionController as AdminPromotionController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DeveloperAccountController;
use App\Http\Controllers\DeveloperApplicationController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\StoreController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request): RedirectResponse {
    /** @var User|null $user */
    $user = $request->user();

    if ($user === null) {
        return redirect()->route('store');
    }

    return redirect()->route(match ($user->role) {
        UserRole::User => 'store',
        UserRole::Developer => 'store',
        UserRole::Admin => 'admin.dashboard',
    });
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');
});

Route::middleware('auth')->group(function (): void {
    Route::delete('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::middleware('active')->group(function (): void {
        Route::get('/developer/dashboard', [DeveloperApplicationController::class, 'index'])
            ->middleware('role:developer')
            ->name('developer.dashboard');
        Route::middleware('role:developer')->group(function (): void {
            Route::get('/developer/applications', [DeveloperApplicationController::class, 'index'])->name('developer.applications.index');
            Route::get('/developer/applications/create', [DeveloperApplicationController::class, 'create'])->name('developer.applications.create');
            Route::get('/developer/applications/{application}', [DeveloperApplicationController::class, 'show'])->name('developer.applications.show');
            Route::get('/developer/applications/{application}/edit', [DeveloperApplicationController::class, 'edit'])->name('developer.applications.edit');
            Route::post('/developer/applications', [DeveloperApplicationController::class, 'store'])->name('developer.applications.store');
            Route::put('/developer/applications/{application}', [DeveloperApplicationController::class, 'update'])->name('developer.applications.update');
            Route::get('/developer/account', [DeveloperAccountController::class, 'show'])->name('developer.account');
            Route::post('/developer/activation', [PaymentController::class, 'activation'])->name('developer.activation');
        });
        Route::middleware('role:user,developer')->group(function (): void {
            Route::get('/library', [LibraryController::class, 'index'])->name('library.index');
            Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
            Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::post('/store/{application}/downloads', [DownloadController::class, 'store'])->name('downloads.store');
            Route::put('/store/{application}/review', [ReviewController::class, 'update'])->name('reviews.update');
            Route::put('/reviews/{review}/like', [ReviewController::class, 'like'])->name('reviews.like');
            Route::post('/store/{application}/purchase', [PaymentController::class, 'purchase'])->name('purchases.start');
            Route::post('/payments/{payment}/capture', [PaymentController::class, 'capture'])->name('payments.capture');
            Route::get('/purchases', [PaymentController::class, 'index'])->name('purchases.index');
        });
        Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function (): void {
            Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
            Route::get('/analytics', [AdminDashboardController::class, 'analytics'])->name('analytics');
            Route::get('/applications', [AdminApplicationController::class, 'index'])->name('applications.index');
            Route::get('/applications/create', [AdminApplicationController::class, 'create'])->name('applications.create');
            Route::post('/applications', [AdminApplicationController::class, 'store'])->name('applications.store');
            Route::get('/applications/{application}', [AdminApplicationController::class, 'show'])->name('applications.show');
            Route::put('/applications/{application}/status', [AdminApplicationController::class, 'moderate'])->name('applications.moderate');
            Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
            Route::patch('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
            Route::get('/promotions', [AdminPromotionController::class, 'index'])->name('promotions.index');
            Route::post('/promotions', [AdminPromotionController::class, 'store'])->name('promotions.store');
            Route::patch('/promotions/{promotion}', [AdminPromotionController::class, 'update'])->name('promotions.update');
            Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/{report}', [AdminReportController::class, 'download'])->name('reports.download');
        });
    });
});

Route::get('/store', [StoreController::class, 'index'])->name('store');
Route::get('/store/{application}', [StoreController::class, 'show'])->name('store.show');
