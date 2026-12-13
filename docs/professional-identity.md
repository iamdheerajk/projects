# Professional student identity

Students open **My Skills**, **Certificates** or **Portfolio** from the student sidebar. Administrators issue and revoke credentials under **Admin → Operations → Certificates**.

## Skill passport and readiness

Completed course tags establish learned skills. Assignment reviews record assessed skills, reviewer-verified skills, feedback and individual assessment scores. The passport shows the strongest available evidence label for each skill and its underlying work. A self-declaration is labelled separately. Approved project contributions with a permission record supply project context and practical evidence. The three readiness indicators count completed enrollments, distinct reviewer-verified skills and approved project contributions. No hiring prediction is calculated.

## Issuing and verifying

For a course, enter a completed enrollment ID. The course must have certificate eligibility enabled. For a project, enter a project portfolio item ID. The project must be completed and the learner must have an approved deliverable with recorded permission. Issuance locks the relevant records, reuses an existing valid credential and records the operation in the admin audit trail. Each new credential gets a random serial and a snapshot of the name and title. Migration 22 backfills existing certificates from names and titles available during migration.

The owner downloads a PDF from the Certificates page. Its QR and clickable URL open the public verification page on the website origin. Serve the production export on the permanent public HTTPS domain before distributing PDFs. Verification performs a live API lookup and returns only status, recipient, title, issue date and serial. Revocation updates that lookup immediately and removes the credential from public portfolios. Previously downloaded files continue to link to the current record.

## Publication and privacy

Professional profiles begin private. The student supplies their introduction, education and optional GitHub and LinkedIn profile links, selects individual evidence entries, then explicitly enables publication. Saving with publication disabled withdraws the link. A UUID identifies the public portfolio. The public endpoint resolves selected items against currently eligible, owner-scoped records on every read. Course assignment responses, URLs, uploads, reviewer feedback, client files and permission references are excluded. Managers must clear the project title and summary for public use before recording permission. Students should enter only information they intend to share in free-text fields.

## Deployment

Apply Laravel migrations and deploy the updated static export with its configured API origin. PDF fonts and QR generation load on download and run locally in the browser. Verification and portfolios require a reachable API. Asset caching may follow the existing hosting configuration; public identity API responses use no-store. Back up identity data before rollback. The migration refuses to discard project credential associations while project certificates exist.
