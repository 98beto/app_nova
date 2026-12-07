<?php

use App\Http\Controllers\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\PromotionController as AdminPromotionController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Api\V1\Auth\RegisteredUserController;
use App\Http\Controllers\DeveloperAccountController;
use App\Http\Controllers\DeveloperApplicationController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->group(function (): void {
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('guest');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('guest');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy']);
        Route::get('/user', [AuthenticatedSessionController::class, 'show'])->middleware('active');
    });
});

Route::prefix('v1')->group(function (): void {
    Route::get('/applications', [StoreController::class, 'index']);
    Route::get('/applications/{application}', [StoreController::class, 'show']);
    Route::get('/categories', [StoreController::class, 'categories']);
    Route::get('/payments/config', [PaymentController::class, 'config']);
    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::middleware('role:user,developer')->group(function (): void {
            Route::get('/library', [LibraryController::class, 'index']);
            Route::get('/profile', [ProfileController::class, 'show']);
            Route::patch('/profile', [ProfileController::class, 'update']);
            Route::post('/applications/{application}/downloads', [DownloadController::class, 'store']);
            Route::put('/applications/{application}/review', [ReviewController::class, 'update']);
            Route::put('/reviews/{review}/like', [ReviewController::class, 'like']);
            Route::post('/applications/{application}/purchase', [PaymentController::class, 'purchase']);
            Route::post('/payments/{payment}/capture', [PaymentController::class, 'capture']);
            Route::get('/purchases', [PaymentController::class, 'index']);
        });
        Route::middleware('role:developer')->group(function (): void {
            Route::get('/developer/account', [DeveloperAccountController::class, 'show']);
            Route::post('/developer/activation', [PaymentController::class, 'activation']);
            Route::get('/developer/applications', [DeveloperApplicationController::class, 'index']);
            Route::get('/developer/applications/{application}', [DeveloperApplicationController::class, 'show']);
            Route::post('/developer/applications', [DeveloperApplicationController::class, 'store']);
            Route::put('/developer/applications/{application}', [DeveloperApplicationController::class, 'update']);
        });
        Route::middleware('role:admin')->prefix('admin')->group(function (): void {
            Route::get('/dashboard', [AdminDashboardController::class, 'index']);
            Route::get('/analytics', [AdminDashboardController::class, 'analytics']);
            Route::get('/applications', [AdminApplicationController::class, 'index']);
            Route::post('/applications', [AdminApplicationController::class, 'store']);
            Route::get('/applications/{application}', [AdminApplicationController::class, 'show']);
            Route::put('/applications/{application}/status', [AdminApplicationController::class, 'moderate']);
            Route::get('/users', [AdminUserController::class, 'index']);
            Route::patch('/users/{user}', [AdminUserController::class, 'update']);
            Route::get('/promotions', [AdminPromotionController::class, 'index']);
            Route::post('/promotions', [AdminPromotionController::class, 'store']);
            Route::patch('/promotions/{promotion}', [AdminPromotionController::class, 'update']);
            Route::get('/reports', [AdminReportController::class, 'index']);
            Route::get('/reports/{report}', [AdminReportController::class, 'download']);
        });
    });
});
