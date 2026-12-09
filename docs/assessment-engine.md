# Assessments and practical skill evidence

## Authoring and student flow

Use **Course builder → Practical assessments** in the instructor or admin portal. A quiz can mix multiple choice, multiple select, true or false, fill-in-the-blank and short answer. Configure a time limit, a maximum number of attempts and a pass mark. The new quiz form starts at ten minutes, three attempts and a 70% pass mark. Clear an optional limit to make it unlimited. A quiz with learner attempts retains its definition and scoring settings.

Learners open a knowledge check from a lesson. The server creates or resumes an attempt, checks the deadline and counts attempts. Moving between questions saves the current answers, and **Save answers** saves without navigating. Final submission requires confirmation. At timeout, the server grades the last saved answers. Drawn-out connections can leave a learner’s latest unsaved selection outside that final snapshot. Answers and scores remain associated with the learner’s enrollment.

Each question carries equal weight. Multiple select requires an exact match. Fill-in-the-blank accepts author-defined alternatives with case and whitespace normalization. Short answers get a correct/incorrect decision and feedback from the assigned instructor or an administrator. Mixed quizzes that need manual decisions stay under review until the final score is available. Student question data contains prompts and options. Explanations and per-question grading feedback appear after submission.

## Assignment evidence

An assignment can request written work, a GitHub repository, a live HTTPS project, screenshots, documents or code. The editor stores code as text for instructor review. The platform treats repository and project links as learner-supplied references. Opening one uses the browser and does not send it to a server-side fetcher.

Learners start and save a draft, add or remove evidence, then confirm submission. Up to six files of 10 MiB each are accepted per draft, subject to PHP and hosting request limits. Supported types are PNG, JPEG, WebP, PDF, DOCX, text and Markdown. The authenticated download routes serve attachments from private storage under the applicable student or course policy. Configure PHP `upload_max_filesize` and `post_max_size` to accommodate that limit. Treat downloaded evidence as untrusted and open it using current workstation software.

The instructor queue supports **Submitted → Under review → Revision requested, Approved or Graded**. Revision opens a new attempt and copies text, links and code. Earlier submissions, files and feedback remain visible in history. Add files again to attach them to the new revision. Revision requests allow resubmission after the original deadline. Draft writes and staff decisions compare a revision number so that an older tab cannot silently overwrite a newer decision.

## Review and verification

Open **Assessment reviews** from the instructor or admin portal. Instructors see submissions and short answers for their assigned courses. Admins can review across courses. Rubric points are checked against each criterion maximum and normalized to a score out of 100. Reviewers can leave criterion comments, give overall feedback, request revision, approve, or publish a grade.

Admins can tag projects in **Project skills**. An assignment can have its own skills and inherit skills from a linked project. Accepted submissions create assessed evidence. Reviewers can explicitly verify linked skills demonstrated by the submission. **My Skills** shows self-declared, assessed and instructor-verified entries with distinct labels.

New assignments default to requiring instructor acceptance for lesson completion in the builder. Earlier assignments keep their submission-based behavior. Existing quiz and assignment results remain valid. Legacy text-only submission and single-choice quiz APIs remain available for compatible definitions. Updated routes and request contracts are in [OpenAPI](openapi.json).

## Deployment

Apply the Laravel migration before deploying the frontend. Keep Laravel private file storage outside the public web root and include it in your backup and retention policy. Run the database tests on SQLite and MySQL or MariaDB and the frontend build, lint, type and test commands.
