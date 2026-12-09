<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'credential_epoch' => 'integer',
            'suspended_at' => 'datetime',
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class, 'user_id');
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class, 'user_id');
    }

    public function userRolesAssignedBy(): HasMany
    {
        return $this->hasMany(UserRole::class, 'assigned_by_id');
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class, 'user_id');
    }

    public function courseInstructors(): HasMany
    {
        return $this->hasMany(CourseInstructor::class, 'instructor_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'user_id');
    }

    public function courseEntitlements(): HasMany
    {
        return $this->hasMany(CourseEntitlement::class, 'user_id');
    }

    public function entitlementEvents(): HasMany
    {
        return $this->hasMany(EntitlementEvent::class, 'actor_id');
    }

    public function learningGoals(): HasMany
    {
        return $this->hasMany(LearningGoal::class, 'user_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    public function submissionReviews(): HasMany
    {
        return $this->hasMany(SubmissionReview::class, 'reviewer_id');
    }

    public function missionCompletions(): HasMany
    {
        return $this->hasMany(MissionCompletion::class, 'user_id');
    }

    public function streak(): HasOne
    {
        return $this->hasOne(Streak::class, 'user_id');
    }

    public function xpTransactions(): HasMany
    {
        return $this->hasMany(XpTransaction::class, 'user_id');
    }

    public function userAchievements(): HasMany
    {
        return $this->hasMany(UserAchievement::class, 'user_id');
    }

    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class, 'user_id');
    }

    public function focusSessions(): HasMany
    {
        return $this->hasMany(FocusSession::class, 'user_id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_id');
    }

    public function projectApplications(): HasMany
    {
        return $this->hasMany(ProjectApplication::class, 'user_id');
    }

    public function projectMembers(): HasMany
    {
        return $this->hasMany(ProjectMember::class, 'user_id');
    }

    public function projectReviews(): HasMany
    {
        return $this->hasMany(ProjectReview::class, 'reviewer_id');
    }

    public function projectPayments(): HasMany
    {
        return $this->hasMany(ProjectPayment::class, 'payee_id');
    }

    public function projectDisputes(): HasMany
    {
        return $this->hasMany(ProjectDispute::class, 'opened_by_id');
    }

    public function careerContent(): HasMany
    {
        return $this->hasMany(CareerArticle::class, 'author_id');
    }

    public function careerBookmarks(): HasMany
    {
        return $this->hasMany(CareerBookmark::class, 'user_id');
    }

    public function careerContentBookmarks(): HasMany
    {
        return $this->hasMany(CareerContentBookmark::class, 'user_id');
    }

    public function academyNotifications(): HasMany
    {
        return $this->hasMany(AcademyNotification::class, 'user_id');
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'author_id');
    }

    public function communicationConsents(): HasMany
    {
        return $this->hasMany(CommunicationConsent::class, 'user_id');
    }

    public function deliveryLogs(): HasMany
    {
        return $this->hasMany(DeliveryLog::class, 'user_id');
    }

    public function skillEvidence(): HasMany
    {
        return $this->hasMany(SkillEvidence::class, 'user_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'user_id');
    }

    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class, 'user_id');
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'user_id');
    }

    public function supportTicketsAssignee(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'assignee_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    public function applicationSettings(): HasMany
    {
        return $this->hasMany(ApplicationSetting::class, 'updated_by_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'user_id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    public function referral(): HasOne
    {
        return $this->hasOne(Referral::class, 'referred_user_id');
    }
}
