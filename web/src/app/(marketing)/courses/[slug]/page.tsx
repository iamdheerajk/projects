import { notFound } from "next/navigation";
import Link from "next/link";
import { CheckCircle2, ChevronRight } from "lucide-react";
import { buttonClass } from "@/components/ui/controls";
import { JsonLd, PageIntro } from "@/features/marketing/components/content";
import { MarketingForm } from "@/features/marketing/components/forms";
import { ShareCourse } from "@/features/marketing/components/share-course";
import { CourseView } from "@/features/marketing/components/tracking";
import { getCourses } from "@/features/marketing/services/catalogue";
import { publicMetadata, siteOrigin } from "@/features/marketing/services/seo";

type Props = { params: Promise<{ slug: string }> };
export const dynamicParams = false;

export async function generateStaticParams() {
  const courses = await getCourses();
  // Next's static exporter needs one parameter, even for an empty catalogue.
  // This reserved slug falls through to notFound() and is never linked.
  return courses.length
    ? courses.map(({ slug }) => ({ slug }))
    : [{ slug: "_empty" }];
}

async function courseFor(params: Props["params"]) {
  const { slug } = await params;
  const course = (await getCourses()).find((item) => item.slug === slug);
  if (!course) notFound();
  return course;
}

export async function generateMetadata({ params }: Props) {
  const course = await courseFor(params);
  return publicMetadata(
    `${course.title} | F5 Academy`,
    course.summary,
    `/courses/${course.slug}/`,
  );
}

export default async function CoursePage({ params }: Props) {
  const course = await courseFor(params);
  return (
    <article className="site-wrap marketing-page">
      <CourseView slug={course.slug} />
      {siteOrigin && (
        <JsonLd
          data={{
            "@context": "https://schema.org",
            "@type": "Course",
            name: course.title,
            description: course.summary,
            url: `${siteOrigin}/courses/${course.slug}/`,
            provider: {
              "@type": "EducationalOrganization",
              name: "F5 Academy",
              url: siteOrigin,
            },
          }}
        />
      )}
      <PageIntro
        title={course.title}
        description={course.summary}
        parent={{ label: "Courses", href: "/courses/" }}
      />
      <div className="course-detail-grid">
        <div className="article-sections">
          <section>
            <p className="course-meta">
              {course.category} · {course.level}
            </p>
            <h2>About this course</h2>
            <p>{course.description}</p>
          </section>
          <section>
            <h2>What you’ll learn</h2>
            <ul className="check-list">
              {course.outcomes.map((outcome) => (
                <li key={outcome}>
                  <CheckCircle2 size={18} aria-hidden /> {outcome}
                </li>
              ))}
            </ul>
          </section>
          <section>
            <h2>Course outline</h2>
            <ol className="outline-list">
              {course.modules.map((module) => (
                <li key={module}>{module}</li>
              ))}
            </ol>
          </section>
          <section>
            <h2>Portfolio project</h2>
            <p>{course.project}</p>
          </section>
          <section>
            <h2>What you’ll need</h2>
            <p>{course.prerequisites}</p>
          </section>
          {course.slug === "web-development-foundations" && (
            <div>
              <Link className={buttonClass("secondary")} href="/learn/">
                Try a sample lesson <ChevronRight size={16} aria-hidden />
              </Link>
            </div>
          )}
        </div>
        <aside
          className="course-interest"
          aria-labelledby="course-interest-title"
        >
          <h2 id="course-interest-title">Interested in this course?</h2>
          <Link
            className={buttonClass("primary")}
            href={`/student/explore/?course=${encodeURIComponent(course.slug)}`}
          >
            View course access
          </Link>
          <p>
            Request an update about availability. This doesn’t reserve a place.
          </p>
          {course.thumbnail_url &&
            /^https?:\/\//.test(course.thumbnail_url) && (
              <p>
                <a
                  className="text-link"
                  href={course.thumbnail_url}
                  target="_blank"
                  rel="noreferrer"
                >
                  View course thumbnail
                </a>
              </p>
            )}
          {course.duration_minutes && (
            <p>Estimated study time: {course.duration_minutes} minutes.</p>
          )}
          {course.price && course.currency && (
            <p>
              Listed price: {course.currency} {course.price}. Request
              availability below.
            </p>
          )}
          {course.access_days && (
            <p>Access duration: {course.access_days} days.</p>
          )}
          {course.certificate_eligible && (
            <p>Certificate eligible on completion.</p>
          )}
          <MarketingForm kind="course" course={course.slug} />
          <ShareCourse slug={course.slug} title={course.title} />
        </aside>
      </div>
    </article>
  );
}
