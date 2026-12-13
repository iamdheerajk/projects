# Career Studio

Students can open **Career Studio** at `/student/career/`. It includes nine Academy starter guides and a five-step portfolio roadmap. Written guides cover resumes, interviews, LinkedIn, GitHub portfolios, communication, etiquette, industry research, technical learning plans and internship preparation.

## Learner experience

- **Guides** can be searched by title or filtered by topic, including technical and productivity tips. Published, staff-authored entries support bookmarks and sharing.
- **Reels** are grouped into named collections that staff order deliberately. Students open one reel and load its player. The feed uses pages. Each reel uses the existing adaptive player, signed HLS delivery, and caption tracks.
- **Opportunity board** supports internships, jobs, hackathons, workshops, events and project opportunities. Each listing shows its original source, date reviewed, and eligibility. It shows deadlines, location and compensation where supplied. The board also links to Academy Project Hub. The Academy provides guidance and listings for independent review.
- **Roadmaps** connect courses, skills, assessments, projects and professional milestones. Progress is a private learner checklist. Academy resource links follow their usual access requirements. Steps can link to a specific resource or the corresponding Academy library.

Shared links point to Career Studio entries. An existing verified Academy session and the entry’s audience permissions are required to open one.

## Content operations

1. Open **Admin → Career content** at `/admin/career/`. Select guides and reels, opportunities or roadmaps. Save a draft and preview the saved material.
2. Select an audience. Choices are all students, students with active course access, or students who selected career as an interest. Audience controls apply to discovery, details, bookmarks, playback and notifications.
3. For a reel, use the existing R2 upload and processing workflow and supply WebVTT captions to the video worker. A selectable asset must be ready, portrait-oriented, captioned and at most three minutes long. Name its collection and set the position within that collection.
4. For an opportunity, check the original HTTPS source and its details, then record that review in the editor before publishing. Update or archive listings if the source changes. Expired listings leave the learner board automatically. Source review is performed by staff and recorded in the database.
5. Publish now or schedule a future release. Use **Return to draft** to edit or unschedule. Confirm the intended audience before releasing. Changing a published roadmap step resets completion for that step. Unchanged steps keep their completion.
6. Apply database migrations and run Laravel’s existing scheduler. `career:publish` checks due releases each minute. Release validation and the automation outbox write run in the same transaction. Video availability can be checked using the saved staff preview.

Older published articles continue to respect Academy visibility. Older opportunities need a source review in the Career Studio workflow before they appear on the verified board. The starter content includes no job or internship listings.

## Make.com and cloud delivery

The existing `career_reel` and `internship` scenarios are reused. New opt-in scenarios cover `career.guide.published`, `career.opportunity.published` and `career.roadmap.published`. Enable and configure them in the automation center. The dispatcher checks the current entry state, its audience and marketing consent before releasing a delivery. See the [Make.com setup guide](automation.md).

Private video uses the existing worker, R2 objects and playback edge. The Studio issues playback grants after access checks. Grants already issued continue through their existing token lifetime. See the [video operating guide](../video-pipeline/README.md).
