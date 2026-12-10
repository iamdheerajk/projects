# Project Hub

Students use **Projects** to browse opportunities, inspect requirements, apply, and follow decisions. Project managers use **Project manager** from their account. Administrators can access the same workspace through the admin navigation. The API requires a verified account. Project managers only manage their own projects, while administrators can manage across the Academy.

## Project lifecycle

1. Save a draft with the category, requirements, application and project deadlines, terms, and one or more milestones. Each milestone includes a deadline and the work required for approval. Add optional GitHub repository links, which Academy shares only with managers and selected participants.
2. Choose unpaid or a supported two-decimal currency. A paid milestone specifies a fixed amount per selected participant. A paid listing requires a positive milestone amount. Publish after checking the terms. Published application terms, requirements, skill criteria and compensation are locked.
3. Students filter the marketplace by category, compensation, skill or keyword. Verified skill requirements are enforced when students apply and when managers select participants. Related assessed skills contribute to the match summary. Self-declared skills and personal characteristics carry no eligibility weight.
4. Students explicitly accept the terms and can include a portfolio or work-sample URL. The application stores the accepted timestamp and a snapshot of skill evidence levels. Managers review applications, create teams and select eligible applicants into a team. They can close discovery and applications while continuing work with existing applicants and participants.
5. Managers create and assign tasks, optionally linked to milestones. Each selected participant gets at most one task per paid milestone. Team members see their own team board, members and task comments. Use the board controls to start tasks, submit work, make revisions, and review approvals. Managers can reassign unstarted tasks. Each accepted review is retained with its deliverable version.
6. Complete the project after tasks and all milestones have approved work, each participant has approved work for every paid milestone, and all disputes are resolved. Work completion and outside payment settlement are separate. Existing Project Hub workflows emit published, selected and completed events for the automation outbox.

Older project records remain available to students under **Previously published projects** and retain the previous administration and automation workflows. The Project Hub catalogue includes records created with Project Hub requirements and milestones. Existing Phase 12 automation actions cannot bypass approval or team selection for those records.

## Deliverables and evidence

Deliverables can include a work summary, HTTPS work sample, and up to three private attachments of 5 MB each. Accepted extension and detected file type must be supported. Serve files as downloads from authenticated endpoints. Back up the Laravel private storage disk with the application database. cPanel must allow a 5 MB file upload and at least a 16 MB total POST when all three attachments are used.

Managers may create private portfolio evidence only after approving a submission and attesting that the rights holder permits the specific text. Record the permission reference and a shareable summary. Raw submissions, repository links and client attachments stay in the project workspace. GitHub links open the referenced repository with the viewer’s existing GitHub access.

## Compensation and disputes

The commercial agreement identifies the compensation per milestone and participant, criteria for approval, and the manager’s payment obligations. Academy records these states:

| State | Meaning |
| --- | --- |
| Awaiting approval | Assigned milestone work has not been approved. |
| Approved, awaiting external payment | The manager approved the work and can record outside settlement when confirmed. |
| Paid externally | An authorized manager recorded an external transaction reference for the agreed amount. |

Recording settlement uses the approved milestone value and project currency. A database uniqueness rule enforces one payment per milestone and payee. External references are unique and retries reuse the record. The audit log identifies the manager and the payment record. Keep any supporting bank or provider documentation in the authorized financial system and enter only its reference in Academy.

Students can open a private dispute about work or compensation. Managers can read it and record a confirmed resolution. An open dispute blocks payment recording for that participant and closure of the project. The system tracks outside payments. It does not hold funds, run escrow or initiate payouts.

## Deployment and API

Run the Laravel migration and publish the normal static Next.js export. New authenticated endpoints live under `/api/v1/project-hub`. Project and task IDs travel in route parameters. The browser routes use query parameters so both work with the current cPanel static export. See [OpenAPI](openapi.json) for route contracts. The project manager role uses the existing permission assignments.
