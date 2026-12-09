<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AccountWorkspaceController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MarketingController;
use App\Http\Controllers\Api\V1\PlatformController;
use App\Http\Controllers\Api\V1\PublicCourseController;
use App\Http\Controllers\Api\V1\RecoveryController;
use App\Http\Middleware\CheckCredentialEpoch;
use App\Http\Middleware\RequireVerifiedEmail;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');
    Route::get('/courses', [PublicCourseController::class, 'index'])->name('api.v1.courses');
    Route::get('/courses/{slug}', [PublicCourseController::class, 'show'])->name('api.v1.course');

    Route::get('/learning/courses', [PlatformController::class, 'courses'])->middleware('throttle:120,1,learning-catalogue');
    Route::post('/auth/tokens', [PlatformController::class, 'issueToken'])->middleware('throttle:6,1,token-issue');
    Route::middleware(['auth:sanctum', CheckAbilities::class.':profile:read', 'throttle:60,1,profile'])->group(function (): void {
        Route::get('/me', [PlatformController::class, 'me'])->middleware(RequireVerifiedEmail::class);
        Route::get('/profiles/{profile}', [PlatformController::class, 'profile'])->middleware(RequireVerifiedEmail::class);
        Route::delete('/auth/tokens/current', [PlatformController::class, 'revokeToken']);
    });

    Route::middleware('throttle:12,1,marketing')->group(function (): void {
        Route::post('/enquiries', [MarketingController::class, 'store'])->name('api.v1.enquiries');
        Route::post('/course-interest', [MarketingController::class, 'store'])->name('api.v1.course-interest');
        Route::post('/newsletter', [MarketingController::class, 'store'])->name('api.v1.newsletter');
    });

    Route::get('/auth/verify/{id}/{hash}', [RecoveryController::class, 'verify'])
        ->whereNumber('id')->middleware(['signed', 'throttle:12,1,verify'])->name('verification.verify');
    Route::post('/auth/forgot-password', [RecoveryController::class, 'forgot'])->middleware('throttle:5,1,recovery');
    Route::post('/auth/reset-password', [RecoveryController::class, 'reset'])->middleware('throttle:6,1,reset');

    Route::prefix('account')->middleware(['web', CheckCredentialEpoch::class])->group(function (): void {
        Route::get('/csrf', [AccountController::class, 'csrf'])->middleware('throttle:30,1,csrf');
        Route::get('/', [AccountController::class, 'show'])->middleware('throttle:60,1,account');
        Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:6,1,login');
        Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:5,1,registration');
        Route::post('/logout', [AccountController::class, 'logout'])->middleware('throttle:12,1,logout');
        Route::post('/verify/resend', [RecoveryController::class, 'resend'])->middleware(['auth:web', 'throttle:3,1,resend']);
        Route::middleware(['auth:web', RequireVerifiedEmail::class, 'throttle:60,1,account-workspace'])->group(function (): void {
            Route::get('/access/{portal}', [AccountWorkspaceController::class, 'access']);
            Route::get('/settings', [AccountWorkspaceController::class, 'settings']);
            Route::post('/profile', [AccountWorkspaceController::class, 'profile']);
            Route::post('/onboarding', [AccountWorkspaceController::class, 'onboarding']);
            Route::get('/sessions', [AccountWorkspaceController::class, 'sessions']);
            Route::post('/sessions/revoke-others', [AccountWorkspaceController::class, 'revokeOtherSessions']);
            Route::post('/tokens/revoke-all', [AccountWorkspaceController::class, 'revokeMobileTokens']);
        });
    });
});
