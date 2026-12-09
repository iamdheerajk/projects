# F5 Academy database ERD

Each diagram groups the physical foreign keys by the migration that introduces them. Laravel retains the existing users, sessions and password-reset tables. Phase 2 retains its public projection and intake tables.

## Identity

```mermaid
erDiagram
    profiles {
        bigint id PK
        bigint user_id FK,UK
    }
    users ||--o| profiles : "user"
    roles {
        bigint id PK
        string slug UK
    }
    permissions {
        bigint id PK
        string slug UK
    }
    user_roles {
        bigint id PK
        bigint user_id FK
        bigint role_id FK
        bigint assigned_by_id FK
    }
    users ||--o{ user_roles : "user"
    roles ||--o{ user_roles : "role"
    users o|--o{ user_roles : "assigned_by"
    role_permissions {
        bigint id PK
        bigint role_id FK
        bigint permission_id FK
    }
    roles ||--o{ role_permissions : "role"
    permissions ||--o{ role_permissions : "permission"
    notification_preferences {
        bigint id PK
        bigint user_id FK
    }
    users ||--o{ notification_preferences : "user"
    personal_access_tokens {
        bigint id PK
        bigint tokenable_id FK
        string token UK
    }
    users ||--o{ personal_access_tokens : "user"
    skills {
        bigint id PK
        string slug UK
    }
```

## Learning

```mermaid
erDiagram
    categories {
        bigint id PK
        string slug UK
        bigint parent_id FK
    }
    categories o|--o{ categories : "parent"
    courses {
        bigint id PK
        string slug UK
    }
    course_categories {
        bigint id PK
        bigint course_id FK
        bigint category_id FK
    }
    courses ||--o{ course_categories : "course"
    categories ||--o{ course_categories : "category"
    course_instructors {
        bigint id PK
        bigint course_id FK
        bigint instructor_id FK
    }
    courses ||--o{ course_instructors : "course"
    users ||--o{ course_instructors : "instructor"
    modules {
        bigint id PK
        bigint course_id FK
    }
    courses ||--o{ modules : "course"
    video_assets {
        bigint id PK
        string storage_key UK
    }
    lessons {
        bigint id PK
        bigint module_id FK
        bigint video_asset_id FK
    }
    modules ||--o{ lessons : "module"
    video_assets o|--o{ lessons : "video_asset"
    lesson_resources {
        bigint id PK
        bigint lesson_id FK
    }
    lessons ||--o{ lesson_resources : "lesson"
    enrollments {
        bigint id PK
        bigint user_id FK
        bigint course_id FK
    }
    users ||--o{ enrollments : "user"
    courses ||--o{ enrollments : "course"
    course_entitlements {
        bigint id PK
        bigint user_id FK
        bigint course_id FK
    }
    users ||--o{ course_entitlements : "user"
    courses ||--o{ course_entitlements : "course"
    entitlement_events {
        bigint id PK
        bigint course_entitlement_id FK
        bigint actor_id FK
        string operation_key UK
    }
    course_entitlements ||--o{ entitlement_events : "course_entitlement"
    users o|--o{ entitlement_events : "actor"
    lesson_progress {
        bigint id PK
        bigint enrollment_id FK
        bigint lesson_id FK
    }
    enrollments ||--o{ lesson_progress : "enrollment"
    lessons ||--o{ lesson_progress : "lesson"
    learning_sessions {
        bigint id PK
        bigint enrollment_id FK
        bigint lesson_id FK
    }
    enrollments ||--o{ learning_sessions : "enrollment"
    lessons ||--o{ learning_sessions : "lesson"
    learning_goals {
        bigint id PK
        bigint user_id FK
    }
    users ||--o{ learning_goals : "user"
    learning_paths {
        bigint id PK
        string slug UK
    }
    learning_path_courses {
        bigint id PK
        bigint learning_path_id FK
        bigint course_id FK
    }
    learning_paths ||--o{ learning_path_courses : "learning_path"
    courses ||--o{ learning_path_courses : "course"
```

## Commerce

```mermaid
erDiagram
    coupons {
        bigint id PK
        string code UK
    }
    orders {
        bigint id PK
        bigint user_id FK
    }
    users ||--o{ orders : "user"
    order_items {
        bigint id PK
        bigint order_id FK
        bigint course_id FK
    }
    orders ||--o{ order_items : "order"
    courses ||--o{ order_items : "course"
    payments {
        bigint id PK
        bigint order_id FK
    }
    orders ||--o{ payments : "order"
    refunds {
        bigint id PK
        bigint payment_id FK
    }
    payments ||--o{ refunds : "payment"
    coupon_redemptions {
        bigint id PK
        bigint coupon_id FK
        bigint order_id FK,UK
    }
    coupons ||--o{ coupon_redemptions : "coupon"
    orders ||--o| coupon_redemptions : "order"
    payment_webhook_events {
        bigint id PK
    }
```

## Assessment

```mermaid
erDiagram
    rubrics {
        bigint id PK
    }
    rubric_criteria {
        bigint id PK
        bigint rubric_id FK
    }
    rubrics ||--o{ rubric_criteria : "rubric"
    assignments {
        bigint id PK
        bigint lesson_id FK
        bigint rubric_id FK
    }
    lessons ||--o{ assignments : "lesson"
    rubrics o|--o{ assignments : "rubric"
    submissions {
        bigint id PK
        bigint assignment_id FK
        bigint enrollment_id FK
    }
    assignments ||--o{ submissions : "assignment"
    enrollments ||--o{ submissions : "enrollment"
    submission_files {
        bigint id PK
        bigint submission_id FK
        string storage_key UK
    }
    submissions ||--o{ submission_files : "submission"
    submission_reviews {
        bigint id PK
        bigint submission_id FK
        bigint reviewer_id FK
    }
    submissions ||--o{ submission_reviews : "submission"
    users ||--o{ submission_reviews : "reviewer"
    review_scores {
        bigint id PK
        bigint submission_review_id FK
        bigint rubric_criterion_id FK
    }
    submission_reviews ||--o{ review_scores : "submission_review"
    rubric_criteria ||--o{ review_scores : "rubric_criterion"
    quizzes {
        bigint id PK
        bigint lesson_id FK
    }
    lessons ||--o{ quizzes : "lesson"
    questions {
        bigint id PK
        bigint quiz_id FK
    }
    quizzes ||--o{ questions : "quiz"
    question_options {
        bigint id PK
        bigint question_id FK
    }
    questions ||--o{ question_options : "question"
    quiz_attempts {
        bigint id PK
        bigint quiz_id FK
        bigint enrollment_id FK
    }
    quizzes ||--o{ quiz_attempts : "quiz"
    enrollments ||--o{ quiz_attempts : "enrollment"
    quiz_answers {
        bigint id PK
        bigint quiz_attempt_id FK
        bigint question_id FK
        bigint question_option_id FK
    }
    quiz_attempts ||--o{ quiz_answers : "quiz_attempt"
    questions ||--o{ quiz_answers : "question"
    question_options o|--o{ quiz_answers : "question_option"
```

## Engagement

```mermaid
erDiagram
    missions {
        bigint id PK
        string slug UK
    }
    mission_completions {
        bigint id PK
        bigint mission_id FK
        bigint user_id FK
    }
    missions ||--o{ mission_completions : "mission"
    users ||--o{ mission_completions : "user"
    streaks {
        bigint id PK
        bigint user_id FK,UK
    }
    users ||--o| streaks : "user"
    xp_transactions {
        bigint id PK
        bigint user_id FK
        string operation_key UK
    }
    users ||--o{ xp_transactions : "user"
    achievements {
        bigint id PK
        string slug UK
    }
    user_achievements {
        bigint id PK
        bigint user_id FK
        bigint achievement_id FK
    }
    users ||--o{ user_achievements : "user"
    achievements ||--o{ user_achievements : "achievement"
    badges {
        bigint id PK
        string slug UK
    }
    user_badges {
        bigint id PK
        bigint user_id FK
        bigint badge_id FK
    }
    users ||--o{ user_badges : "user"
    badges ||--o{ user_badges : "badge"
    focus_sessions {
        bigint id PK
        bigint user_id FK
        bigint lesson_id FK
    }
    users ||--o{ focus_sessions : "user"
    lessons o|--o{ focus_sessions : "lesson"
```

## Projects

```mermaid
erDiagram
    projects {
        bigint id PK
        bigint owner_id FK
        string slug UK
    }
    users ||--o{ projects : "owner"
    project_skills {
        bigint id PK
        bigint project_id FK
        bigint skill_id FK
    }
    projects ||--o{ project_skills : "project"
    skills ||--o{ project_skills : "skill"
    project_applications {
        bigint id PK
        bigint project_id FK
        bigint user_id FK
    }
    projects ||--o{ project_applications : "project"
    users ||--o{ project_applications : "user"
    project_teams {
        bigint id PK
        bigint project_id FK
    }
    projects ||--o{ project_teams : "project"
    project_members {
        bigint id PK
        bigint project_team_id FK
        bigint user_id FK
    }
    project_teams ||--o{ project_members : "project_team"
    users ||--o{ project_members : "user"
    project_tasks {
        bigint id PK
        bigint project_team_id FK
        bigint assignee_id FK
    }
    project_teams ||--o{ project_tasks : "project_team"
    project_members o|--o{ project_tasks : "assignee"
    project_deliverables {
        bigint id PK
        bigint project_task_id FK
        bigint submitter_id FK
    }
    project_tasks ||--o{ project_deliverables : "project_task"
    project_members ||--o{ project_deliverables : "submitter"
    project_reviews {
        bigint id PK
        bigint project_deliverable_id FK
        bigint reviewer_id FK
    }
    project_deliverables ||--o{ project_reviews : "project_deliverable"
    users ||--o{ project_reviews : "reviewer"
    project_payments {
        bigint id PK
        bigint project_id FK
        bigint payee_id FK
        string reference UK
    }
    projects ||--o{ project_payments : "project"
    users ||--o{ project_payments : "payee"
    project_disputes {
        bigint id PK
        bigint project_id FK
        bigint opened_by_id FK
    }
    projects ||--o{ project_disputes : "project"
    users ||--o{ project_disputes : "opened_by"
```

## Career

```mermaid
erDiagram
    career_content {
        bigint id PK
        bigint author_id FK
        string slug UK
    }
    users ||--o{ career_content : "author"
    reels {
        bigint id PK
        bigint career_article_id FK,UK
        bigint video_asset_id FK
    }
    career_content ||--o| reels : "career_article"
    video_assets ||--o{ reels : "video_asset"
    opportunities {
        bigint id PK
        string slug UK
    }
    internships {
        bigint id PK
        bigint opportunity_id FK,UK
    }
    opportunities ||--o| internships : "opportunity"
    career_roadmaps {
        bigint id PK
        string slug UK
    }
    career_roadmap_steps {
        bigint id PK
        bigint career_roadmap_id FK
        bigint career_article_id FK
    }
    career_roadmaps ||--o{ career_roadmap_steps : "career_roadmap"
    career_content o|--o{ career_roadmap_steps : "career_article"
    career_bookmarks {
        bigint id PK
        bigint user_id FK
        bigint opportunity_id FK
    }
    users ||--o{ career_bookmarks : "user"
    opportunities ||--o{ career_bookmarks : "opportunity"
    career_content_bookmarks {
        bigint id PK
        bigint user_id FK
        bigint career_article_id FK
    }
    users ||--o{ career_content_bookmarks : "user"
    career_content ||--o{ career_content_bookmarks : "career_article"
```

## Communication

```mermaid
erDiagram
    notifications {
        bigint id PK
        bigint user_id FK
    }
    users ||--o{ notifications : "user"
    announcements {
        bigint id PK
        bigint author_id FK
    }
    users ||--o{ announcements : "author"
    automation_events {
        bigint id PK
        string operation_key UK
    }
    webhook_deliveries {
        bigint id PK
        bigint automation_event_id FK
    }
    automation_events ||--o{ webhook_deliveries : "automation_event"
    campaigns {
        bigint id PK
        string slug UK
    }
    communication_consents {
        bigint id PK
        bigint user_id FK
    }
    users ||--o{ communication_consents : "user"
    delivery_logs {
        bigint id PK
        bigint campaign_id FK
        bigint notification_id FK
        bigint user_id FK
    }
    campaigns o|--o{ delivery_logs : "campaign"
    notifications o|--o{ delivery_logs : "notification"
    users ||--o{ delivery_logs : "user"
```

## Professional

```mermaid
erDiagram
    skill_evidence {
        bigint id PK
        bigint user_id FK
        bigint skill_id FK
    }
    users ||--o{ skill_evidence : "user"
    skills ||--o{ skill_evidence : "skill"
    certificates {
        bigint id PK
        bigint user_id FK
        bigint course_id FK
        string serial UK
    }
    users ||--o{ certificates : "user"
    courses ||--o{ certificates : "course"
    portfolios {
        bigint id PK
        bigint user_id FK
        string slug UK
    }
    users ||--o{ portfolios : "user"
    portfolio_items {
        bigint id PK
        bigint portfolio_id FK
        bigint skill_evidence_id FK
    }
    portfolios ||--o{ portfolio_items : "portfolio"
    skill_evidence o|--o{ portfolio_items : "skill_evidence"
```

## Administration

```mermaid
erDiagram
    support_tickets {
        bigint id PK
        bigint user_id FK
        bigint assignee_id FK
    }
    users ||--o{ support_tickets : "user"
    users o|--o{ support_tickets : "assignee"
    audit_logs {
        bigint id PK
        bigint actor_id FK
    }
    users o|--o{ audit_logs : "actor"
    application_settings {
        bigint id PK
        string key UK
        bigint updated_by_id FK
    }
    users o|--o{ application_settings : "updated_by"
    leads {
        bigint id PK
        bigint enquiry_id FK,UK
        bigint user_id FK
    }
    public_enquiries o|--o| leads : "enquiry"
    users o|--o{ leads : "user"
    referrals {
        bigint id PK
        bigint referrer_id FK
        bigint referred_user_id FK,UK
        string code UK
    }
    users ||--o{ referrals : "referrer"
    users o|--o| referrals : "referred_user"
```

## Course editorial fields

```mermaid
erDiagram
    courses ||--o{ course_skills : "describes"
    skills ||--o{ course_skills : "classifies"
    courses {
        bigint id PK
        string slug UK
        string status
        decimal price
        char currency
        int access_days
        bool certificate_eligible
    }
    users {
        bigint id PK
        timestamp suspended_at
    }
```
