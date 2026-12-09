<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MarketingController;
use App\Http\Controllers\Api\V1\PublicCourseController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');
    Route::get('/courses', [PublicCourseController::class, 'index'])->name('api.v1.courses');
    Route::get('/courses/{slug}', [PublicCourseController::class, 'show'])->name('api.v1.course');

    Route::middleware('throttle:12,1,marketing')->group(function (): void {
        Route::post('/enquiries', [MarketingController::class, 'store'])->name('api.v1.enquiries');
        Route::post('/course-interest', [MarketingController::class, 'store'])->name('api.v1.course-interest');
        Route::post('/newsletter', [MarketingController::class, 'store'])->name('api.v1.newsletter');
    });

    Route::prefix('account')->middleware('web')->group(function (): void {
        Route::get('/csrf', [AccountController::class, 'csrf'])->middleware('throttle:30,1,csrf');
        Route::get('/', [AccountController::class, 'show'])->middleware('throttle:60,1,account');
        Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:6,1,login');
        Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:5,1,registration');
        Route::post('/logout', [AccountController::class, 'logout'])->middleware('throttle:12,1,logout');
    });
});
