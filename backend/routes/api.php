<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AccountWorkspaceController;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Controllers\Api\V1\Admin\BusinessController;
use App\Http\Controllers\Api\V1\Admin\CourseEditorController;
use App\Http\Controllers\Api\V1\Admin\OperationsController;
use App\Http\Controllers\Api\V1\Admin\VideoController;
use App\Http\Controllers\Api\V1\Assessment\AssignmentController;
use App\Http\Controllers\Api\V1\Assessment\QuizController;
use App\Http\Controllers\Api\V1\Assessment\ReviewController;
use App\Http\Controllers\Api\V1\Assessment\SkillsController;
use App\Http\Controllers\Api\V1\Automation\AdminAutomationController;
use App\Http\Controllers\Api\V1\Automation\DeliveryController;
use App\Http\Controllers\Api\V1\Automation\PreferencesController;
use App\Http\Controllers\Api\V1\Automation\PublicationController;
use App\Http\Controllers\Api\V1\Career\CareerController;
use App\Http\Controllers\Api\V1\Career\StudioController as CareerStudioController;
use App\Http\Controllers\Api\V1\Commerce\AdminCommerceController;
use App\Http\Controllers\Api\V1\Commerce\CheckoutController;
use App\Http\Controllers\Api\V1\Commerce\WebhookController;
use App\Http\Controllers\Api\V1\CommunityController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\IdentityController;
use App\Http\Controllers\Api\V1\LessonSupportController;
use App\Http\Controllers\Api\V1\MarketingController;
use App\Http\Controllers\Api\V1\PlatformController;
use App\Http\Controllers\Api\V1\Projects\ManagementController as ProjectManagementController;
use App\Http\Controllers\Api\V1\Projects\ProjectController;
use App\Http\Controllers\Api\V1\Projects\WorkspaceController as ProjectWorkspaceController;
use App\Http\Controllers\Api\V1\PublicCourseController;
use App\Http\Controllers\Api\V1\RecoveryController;
use App\Http\Controllers\Api\V1\Student\CatalogueController;
use App\Http\Controllers\Api\V1\Student\EngagementController;
use App\Http\Controllers\Api\V1\Student\FocusController;
use App\Http\Controllers\Api\V1\Student\LessonWorkController;
use App\Http\Controllers\Api\V1\Student\StudyController;
use App\Http\Controllers\Api\V1\Student\WorkspaceController;
use App\Http\Middleware\CheckCredentialEpoch;
use App\Http\Middleware\RequireLearnerToken;
use App\Http\Middleware\RequireVerifiedEmail;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

Route::prefix('v1')->group(function (): void {
    Route::prefix('automation')->middleware('throttle:240,1,make-automation')->group(function (): void {
        Route::post('/claim', [DeliveryController::class, 'claim']);
        Route::post('/receipt', [DeliveryController::class, 'receipt']);
        Route::post('/unsubscribe/{delivery}', [DeliveryController::class, 'unsubscribe'])->whereUuid('delivery')->middleware('signed')->name('automation.unsubscribe');
    });
    Route::post('/webhooks/razorpay', WebhookController::class)->middleware('throttle:240,1,razorpay-webhooks');
    Route::get('/certificates/{serial}', [IdentityController::class, 'verify'])->whereUuid('serial')->middleware('throttle:60,1,public-identity');
    Route::get('/portfolios/{publicId}', [IdentityController::class, 'portfolio'])->whereUuid('publicId')->middleware('throttle:60,1,public-identity');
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

    Route::middleware(['web', 'auth:web', CheckCredentialEpoch::class, RequireVerifiedEmail::class, 'throttle:120,1,staff'])->group(function (): void {
        Route::get('/community/staff', [CommunityController::class, 'staff']);
        Route::post('/community/staff', [CommunityController::class, 'manage'])->middleware('throttle:12,1,community-staff');
        Route::prefix('project-hub')->group(function (): void {
            Route::get('/marketplace', [ProjectController::class, 'marketplace']);
            Route::get('/mine', [ProjectController::class, 'mine']);
            Route::get('/manage', [ProjectController::class, 'manageIndex']);
            Route::post('/manage', [ProjectController::class, 'save']);
            Route::get('/{project}', [ProjectController::class, 'show'])->whereNumber('project');
            Route::post('/{project}/draft', [ProjectController::class, 'save'])->whereNumber('project');
            Route::post('/{project}/apply', [ProjectController::class, 'apply'])->whereNumber('project');
            Route::post('/{project}/manage/{action}', [ProjectManagementController::class, 'change'])->whereNumber('project');
            Route::get('/{project}/workspace', [ProjectWorkspaceController::class, 'show'])->whereNumber('project');
            Route::post('/{project}/tasks/{task}/{action}', [ProjectWorkspaceController::class, 'taskAction'])->whereNumber(['project', 'task']);
            Route::post('/{project}/disputes', [ProjectWorkspaceController::class, 'dispute'])->whereNumber('project');
            Route::get('/{project}/files/{file}', [ProjectWorkspaceController::class, 'download'])->whereNumber(['project', 'file']);
        });
        Route::prefix('reviews')->group(function (): void {
            Route::get('/', [ReviewController::class, 'queue']);
            Route::get('/assignments/{submission}', [ReviewController::class, 'assignment'])->whereNumber('submission');
            Route::post('/assignments/{submission}', [ReviewController::class, 'reviewAssignment'])->whereNumber('submission');
            Route::get('/assignments/{submission}/files/{file}', [ReviewController::class, 'file'])->whereNumber(['submission', 'file']);
            Route::get('/quizzes/{attempt}', [ReviewController::class, 'quiz'])->whereNumber('attempt');
            Route::post('/quizzes/{attempt}', [ReviewController::class, 'reviewQuiz'])->whereNumber('attempt');
        });
        Route::get('/mentor/tickets', [LessonSupportController::class, 'inbox']);
        Route::post('/mentor/tickets/{ticket}/reply', [LessonSupportController::class, 'reply'])->whereNumber('ticket');
        Route::prefix('editor/courses')->group(function (): void {
            Route::get('/', [CourseEditorController::class, 'index']);
            Route::post('/', [CourseEditorController::class, 'create']);
            Route::get('/lookups', [CourseEditorController::class, 'lookups']);
            Route::get('/{course}', [CourseEditorController::class, 'show'])->whereNumber('course');
            Route::post('/{course}', [CourseEditorController::class, 'update'])->whereNumber('course');
            Route::post('/{course}/resources', [CourseEditorController::class, 'uploadResource'])->whereNumber('course');
            Route::get('/{course}/lessons/{lesson}/video', [CourseEditorController::class, 'previewVideo'])->whereNumber(['course', 'lesson']);
            Route::get('/{course}/lessons/{lesson}/playback', [CourseEditorController::class, 'playback'])->whereNumber(['course', 'lesson']);
            Route::get('/{course}/resources/{resource}', [CourseEditorController::class, 'download'])->whereNumber(['course', 'resource']);
        });
        Route::prefix('admin')->middleware('can:portal.admin')->group(function (): void {
            Route::get('/business', [BusinessController::class, 'report']);
            Route::get('/business/enquiries', [BusinessController::class, 'enquiries']);
            Route::post('/business/enquiries/{lead}', [BusinessController::class, 'save'])->whereNumber('lead');
            Route::get('/career-studio/options', [CareerStudioController::class, 'options']);
            Route::get('/career-studio/content/{entry}/playback', [CareerStudioController::class, 'playback'])->whereNumber('entry');
            Route::get('/career-studio/{group}', [CareerStudioController::class, 'index']);
            Route::post('/career-studio/{group}', [CareerStudioController::class, 'save']);
            Route::get('/career-studio/{group}/{entry}', [CareerStudioController::class, 'show'])->whereNumber('entry');
            Route::post('/career-studio/{group}/{entry}', [CareerStudioController::class, 'save'])->whereNumber('entry');
            Route::post('/career-studio/{group}/{entry}/status', [CareerStudioController::class, 'change'])->whereNumber('entry');
            Route::get('/dashboard', [AdminController::class, 'dashboard']);
            Route::prefix('automation')->group(function (): void {
                Route::get('/', [AdminAutomationController::class, 'overview']);
                Route::get('/logs', [AdminAutomationController::class, 'logs']);
                Route::get('/audience', [AdminAutomationController::class, 'audience'])->middleware('throttle:10,1,automation-audience');
                Route::post('/toggle', [AdminAutomationController::class, 'toggle']);
                Route::post('/scenarios/{scenario}', [AdminAutomationController::class, 'scenario']);
                Route::post('/deliveries/{delivery}/retry', [AdminAutomationController::class, 'retry'])->whereNumber('delivery');
                Route::post('/campaigns', [AdminAutomationController::class, 'campaign'])->middleware('throttle:5,1,automation-campaign');
                Route::post('/publication', PublicationController::class);
            });
            Route::get('/commerce/refunds', [AdminCommerceController::class, 'refunds']);
            Route::post('/commerce/refunds/{refund}', [AdminCommerceController::class, 'decide'])->whereNumber('refund')->middleware('throttle:15,1,commerce-refunds');
            Route::post('/commerce/orders/{order}/reconcile', [AdminCommerceController::class, 'reconcile'])->whereNumber('order')->middleware('throttle:15,1,commerce-reconcile');
            Route::get('/commerce/coupons', [AdminCommerceController::class, 'coupons']);
            Route::post('/commerce/coupons', [AdminCommerceController::class, 'saveCoupon']);
            Route::post('/commerce/coupons/{coupon}/disable', [AdminCommerceController::class, 'disableCoupon'])->whereNumber('coupon');
            Route::post('/commerce/access', [AdminCommerceController::class, 'access']);
            Route::get('/project-skill-tags', [SkillsController::class, 'projects']);
            Route::get('/project-skill-tags/options', [SkillsController::class, 'options']);
            Route::post('/project-skill-tags/{project}', [SkillsController::class, 'tag'])->whereNumber('project');
            Route::get('/users', [AdminController::class, 'users']);
            Route::get('/users/{user}', [AdminController::class, 'user'])->whereNumber('user');
            Route::post('/users/{user}', [AdminController::class, 'updateUser'])->whereNumber('user');
            Route::get('/records/{resource}', [OperationsController::class, 'index']);
            Route::post('/records/{resource}', [OperationsController::class, 'change']);
            Route::post('/videos', [OperationsController::class, 'uploadVideo']);
            Route::post('/video-uploads', [VideoController::class, 'initiate'])->middleware('throttle:12,1,video-uploads');
            Route::post('/video-uploads/{video}/complete', [VideoController::class, 'complete'])->whereNumber('video');
            Route::post('/video-uploads/{video}/change', [VideoController::class, 'change'])->whereNumber('video');
            Route::get('/videos/{video}/playback', [VideoController::class, 'playback'])->whereNumber('video');
            Route::get('/videos/{video}', [OperationsController::class, 'previewVideo'])->whereNumber('video');
        });
    });

    $learnerRoutes = function (): void {
        Route::get('/passport', [IdentityController::class, 'passport']);
        Route::get('/certificates', [IdentityController::class, 'certificates']);
        Route::get('/portfolio', [IdentityController::class, 'edit']);
        Route::post('/portfolio', [IdentityController::class, 'save']);
        Route::get('/career/reels/{entry}/playback', [CareerController::class, 'playback'])->whereNumber('entry');
        Route::post('/career/roadmaps/{entry}/steps/{step}', [CareerController::class, 'progress'])->whereNumber(['entry', 'step']);
        Route::get('/career/{view}', [CareerController::class, 'index']);
        Route::get('/career/{view}/{entry}', [CareerController::class, 'show'])->whereNumber('entry');
        Route::post('/career/{view}/{entry}/bookmark', [CareerController::class, 'bookmark'])->whereNumber('entry');
        Route::get('/community/courses', [CommunityController::class, 'courses']);
        Route::get('/community/tickets', [CommunityController::class, 'tickets']);
        Route::post('/community/tickets', [CommunityController::class, 'openTicket'])->middleware('throttle:5,1,community-support');
        Route::get('/community/mentor', [CommunityController::class, 'mentor']);
        Route::get('/community/{course}', [CommunityController::class, 'feed'])->whereNumber('course');
        Route::post('/community/{course}', [CommunityController::class, 'write'])->whereNumber('course')->middleware('throttle:8,1,discussion-write');
        Route::get('/dashboard', [WorkspaceController::class, 'dashboard']);
        Route::get('/engagement', [EngagementController::class, 'show']);
        Route::post('/engagement/preferences', [EngagementController::class, 'preferences']);
        Route::get('/catalogue', [CatalogueController::class, 'index']);
        Route::get('/catalogue/{slug}', [CatalogueController::class, 'show']);
        Route::post('/catalogue/{slug}/enroll', [CatalogueController::class, 'enroll']);
        Route::post('/catalogue/{slug}/purchase-interest', [CatalogueController::class, 'purchaseInterest'])->middleware('throttle:10,1,student-purchase');
        Route::get('/orders', [CheckoutController::class, 'history']);
        Route::get('/library', [StudyController::class, 'library']);
        Route::get('/lessons/{lesson}', [StudyController::class, 'lesson'])->whereNumber('lesson');
        Route::post('/lessons/{lesson}/start', [StudyController::class, 'start'])->whereNumber('lesson');
        Route::post('/lessons/{lesson}/progress', [StudyController::class, 'save'])->whereNumber('lesson');
        Route::get('/lessons/{lesson}/resources/{resource}', [StudyController::class, 'resource'])->whereNumber(['lesson', 'resource']);
        Route::get('/lessons/{lesson}/video', [StudyController::class, 'video'])->whereNumber('lesson');
        Route::get('/lessons/{lesson}/playback', [StudyController::class, 'playback'])->whereNumber('lesson');
        Route::post('/lessons/{lesson}/playback-samples', [StudyController::class, 'playbackSample'])->whereNumber('lesson')
            ->middleware('throttle:30,1,playback-metrics');
        Route::get('/lessons/{lesson}/notes', [LessonWorkController::class, 'notes'])->whereNumber('lesson');
        Route::post('/lessons/{lesson}/notes', [LessonWorkController::class, 'saveNotes'])->whereNumber('lesson');
        Route::get('/lessons/{lesson}/quizzes/{quiz}', [QuizController::class, 'show'])->whereNumber(['lesson', 'quiz']);
        Route::post('/lessons/{lesson}/quizzes/{quiz}', [QuizController::class, 'legacyGrade'])->whereNumber(['lesson', 'quiz'])->middleware('throttle:12,1,quiz');
        Route::post('/lessons/{lesson}/quizzes/{quiz}/attempts', [QuizController::class, 'start'])->whereNumber(['lesson', 'quiz'])->middleware('throttle:12,1,quiz-start');
        Route::get('/lessons/{lesson}/quizzes/{quiz}/attempts/{attempt}', [QuizController::class, 'result'])->whereNumber(['lesson', 'quiz', 'attempt']);
        Route::post('/lessons/{lesson}/quizzes/{quiz}/attempts/{attempt}', [QuizController::class, 'update'])->whereNumber(['lesson', 'quiz', 'attempt']);
        Route::get('/lessons/{lesson}/support', [LessonSupportController::class, 'student'])->whereNumber('lesson');
        Route::post('/lessons/{lesson}/support', [LessonSupportController::class, 'ask'])->whereNumber('lesson')->middleware('throttle:6,1,lesson-support');
        Route::get('/panels/{panel}', [WorkspaceController::class, 'panel']);
        Route::get('/skills/options', [SkillsController::class, 'options']);
        Route::post('/skills/self-declare', [SkillsController::class, 'declare']);
        Route::get('/assignments/{assignment}', [AssignmentController::class, 'show'])->whereNumber('assignment');
        Route::post('/assignments/{assignment}', [AssignmentController::class, 'change'])->whereNumber('assignment');
        Route::post('/assignments/{assignment}/files', [AssignmentController::class, 'upload'])->whereNumber('assignment')->middleware('throttle:15,1,assessment-upload');
        Route::post('/assignments/{assignment}/files/{file}/remove', [AssignmentController::class, 'remove'])->whereNumber(['assignment', 'file']);
        Route::get('/assignments/{assignment}/submissions/{submission}/files/{file}', [AssignmentController::class, 'download'])->whereNumber(['assignment', 'submission', 'file']);
        Route::post('/assignments/{assignment}/submit', [WorkspaceController::class, 'submit'])->whereNumber('assignment');
        Route::post('/notifications/{notification}/read', [WorkspaceController::class, 'readNotification'])->whereNumber('notification');
        Route::get('/focus', [FocusController::class, 'show']);
        Route::post('/focus', [FocusController::class, 'change']);
    };
    Route::prefix('student')->middleware(['web', 'auth:web', CheckCredentialEpoch::class, RequireVerifiedEmail::class, 'can:onboarding.manage-own', 'throttle:120,1,student'])->group(function () use ($learnerRoutes): void {
        $learnerRoutes();
        Route::post('/checkout/{slug}/quote', [CheckoutController::class, 'quote'])->middleware('throttle:20,1,checkout-quote');
        Route::post('/checkout/{slug}/order', [CheckoutController::class, 'place'])->middleware('throttle:10,1,checkout-order');
        Route::get('/orders/{order}', [CheckoutController::class, 'show'])->whereNumber('order');
        Route::post('/orders/{order}/reconcile', [CheckoutController::class, 'refresh'])->whereNumber('order')->middleware('throttle:10,1,checkout-refresh');
        Route::post('/orders/{order}/cancel', [CheckoutController::class, 'cancel'])->whereNumber('order');
        Route::post('/orders/{order}/verify', [CheckoutController::class, 'verify'])->whereNumber('order')->middleware('throttle:20,1,checkout-callback');
        Route::post('/orders/{order}/refunds', [CheckoutController::class, 'refund'])->whereNumber('order')->middleware('throttle:6,1,checkout-refund');
    });

    Route::prefix('mobile')->middleware(['auth:sanctum', RequireLearnerToken::class, RequireVerifiedEmail::class, 'can:onboarding.manage-own', 'throttle:120,1,mobile'])->group(function () use ($learnerRoutes): void {
        $learnerRoutes();
        Route::get('/profile', [AccountWorkspaceController::class, 'settings']);
        Route::post('/profile', [AccountWorkspaceController::class, 'profile']);
        Route::get('/projects', [ProjectController::class, 'marketplace']);
        Route::get('/projects/mine', [ProjectController::class, 'mine']);
        Route::get('/projects/{project}', [ProjectController::class, 'show'])->whereNumber('project');
        Route::post('/projects/{project}/apply', [ProjectController::class, 'apply'])->whereNumber('project');
        Route::get('/projects/{project}/workspace', [ProjectWorkspaceController::class, 'show'])->whereNumber('project');
        Route::post('/projects/{project}/tasks/{task}/{action}', [ProjectWorkspaceController::class, 'taskAction'])->whereNumber(['project', 'task']);
    });

    Route::prefix('account')->middleware(['web', CheckCredentialEpoch::class])->group(function (): void {
        Route::get('/csrf', [AccountController::class, 'csrf'])->middleware('throttle:30,1,csrf');
        Route::get('/', [AccountController::class, 'show'])->middleware('throttle:60,1,account');
        Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:6,1,login');
        Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:5,1,registration');
        Route::post('/logout', [AccountController::class, 'logout'])->middleware('throttle:12,1,logout');
        Route::post('/verify/resend', [RecoveryController::class, 'resend'])->middleware(['auth:web', 'throttle:3,1,resend']);
        Route::middleware(['auth:web', RequireVerifiedEmail::class, 'throttle:60,1,account-workspace'])->group(function (): void {
            Route::get('/access/{portal}', [AccountWorkspaceController::class, 'access']);
            Route::get('/announcements', [AccountWorkspaceController::class, 'announcements']);
            Route::get('/communication', [PreferencesController::class, 'show']);
            Route::post('/communication/web-push', [PreferencesController::class, 'subscribe']);
            Route::post('/communication', [PreferencesController::class, 'save']);
            Route::get('/settings', [AccountWorkspaceController::class, 'settings']);
            Route::post('/profile', [AccountWorkspaceController::class, 'profile']);
            Route::post('/onboarding', [AccountWorkspaceController::class, 'onboarding']);
            Route::get('/sessions', [AccountWorkspaceController::class, 'sessions']);
            Route::post('/sessions/revoke-others', [AccountWorkspaceController::class, 'revokeOtherSessions']);
            Route::post('/tokens/revoke-all', [AccountWorkspaceController::class, 'revokeMobileTokens']);
        });
    });
});
