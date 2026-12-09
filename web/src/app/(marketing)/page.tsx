import Image from "next/image";
import Link from "next/link";
import {
  ArrowRight,
  BookOpen,
  Braces,
  BriefcaseBusiness,
  Check,
  ChevronRight,
  FolderKanban,
  GraduationCap,
} from "lucide-react";
import { buttonClass } from "@/components/ui/controls";
import {
  CourseCards,
  FAQList,
  JsonLd,
  SectionHeading,
  categories,
} from "@/features/marketing/components/content";
import { MarketingForm } from "@/features/marketing/components/forms";
import { ExploreCourses } from "@/features/marketing/components/tracking";
import { getCourses } from "@/features/marketing/services/catalogue";
import { faq } from "@/features/marketing/services/content";
import { publicMetadata, siteOrigin } from "@/features/marketing/services/seo";

export const metadata = publicMetadata(
  "F5 Academy | Learn by building",
  "Learn practical tech skills, build portfolio-ready projects, and explore eligible career and paid project opportunities.",
  "/",
);

const steps = [
  {
    title: "Learn the skill",
    body: "Follow a course with a clear outcome and focused lessons.",
    icon: BookOpen,
  },
  {
    title: "Practice by doing",
    body: "Apply what you learn in exercises and build a real project.",
    icon: Braces,
  },
  {
    title: "Show your work",
    body: "Document your decisions and add the result to your portfolio.",
    icon: FolderKanban,
  },
  {
    title: "Explore opportunities",
    body: "Find out which briefs or career opportunities fit your skills.",
    icon: BriefcaseBusiness,
  },
];

export default async function Home() {
  const featured = (await getCourses())
    .filter((course) => course.featured)
    .slice(0, 3);

  return (
    <>
      {siteOrigin && (
        <JsonLd
          data={{
            "@context": "https://schema.org",
            "@type": "EducationalOrganization",
            name: "F5 Academy",
            url: siteOrigin,
            logo: `${siteOrigin}/academy-mark.webp`,
          }}
        />
      )}
      <div className="site-wrap">
        <section
          className="academy-hero marketing-hero"
          aria-labelledby="academy-title"
        >
          <Image
            src="/academy-studio.webp"
            alt=""
            fill
            unoptimized
            preload
            sizes="(min-width: 80rem) 1152px, 100vw"
          />
          <div>
            <span className="hero-kicker">
              <span /> Project-based tech education
            </span>
            <h1 id="academy-title">
              Learn by building.
              <br />
              <span>Show what you can do.</span>
            </h1>
            <p>
              Learn practical tech skills, build projects for your portfolio,
              and explore eligible career and paid project opportunities.
            </p>
            <div className="marketing-hero-actions">
              <ExploreCourses placement="home_hero" />
              <Link className="hero-secondary" href="#journey">
                See how it works <ChevronRight size={17} aria-hidden />
              </Link>
            </div>
          </div>
        </section>

        <section
          className="journey"
          id="journey"
          aria-label="Your learning journey"
        >
          {steps.map(({ title, body, icon: Icon }) => (
            <div key={title}>
              <span className="journey-icon">
                <Icon size={20} strokeWidth={1.8} aria-hidden />
              </span>
              <div>
                <h2>{title}</h2>
                <p>{body}</p>
              </div>
            </div>
          ))}
        </section>

        <section className="marketing-section" id="featured">
          <SectionHeading
            title="Featured courses"
            action={
              <Link className="inline-cta" href="/courses/">
                View catalogue <ArrowRight size={17} aria-hidden />
              </Link>
            }
          >
            Choose a skill and see what you’ll build with it.
          </SectionHeading>
          {featured.length ? (
            <CourseCards courses={featured} />
          ) : (
            <p className="intro-copy">
              Check the catalogue for current course outlines.
            </p>
          )}
        </section>

        <section className="marketing-section category-section">
          <SectionHeading title="Explore by skill" />
          <div className="category-grid">
            {categories.map(({ name, icon: Icon, tone }) => (
              <Link
                className={`category-link tone-${tone}`}
                key={name}
                href={`/courses/?category=${encodeURIComponent(name)}`}
              >
                <span className="category-glyph">
                  <Icon size={20} aria-hidden />
                </span>
                <strong>{name}</strong>
                <ChevronRight size={16} aria-hidden />
              </Link>
            ))}
          </div>
        </section>

        <section className="marketing-section marketing-split">
          <Image
            className="marketing-photo"
            src="/academy-project.webp"
            alt="Illustration of a laptop prototype beside wireframe notes"
            width={960}
            height={640}
            unoptimized
          />
          <div>
            <span className="section-label">Hands-on learning</span>
            <h2>Build something worth showing.</h2>
            <p>
              Practice against a project brief, test your decisions, and
              document what changed. Your portfolio shows both the finished work
              and how you got there.
            </p>
            <ul className="check-list">
              <li>
                <Check size={18} aria-hidden /> Start with a brief and a clear
                outcome.
              </li>
              <li>
                <Check size={18} aria-hidden /> Use feedback to improve the next
                version.
              </li>
              <li>
                <Check size={18} aria-hidden /> Share a demo, repository, or
                case study.
              </li>
            </ul>
            <Link className="inline-cta" href="/learning-paths/">
              Find a learning path <ArrowRight size={17} aria-hidden />
            </Link>
          </div>
        </section>

        <section
          className="marketing-section opportunity-band"
          aria-label="Projects and career development"
        >
          <div>
            <span className="journey-icon">
              <FolderKanban size={22} aria-hidden />
            </span>
            <h2>Learn-to-Earn projects</h2>
            <p>
              Explore project briefs when your skills and the brief align. Some
              opportunities may be paid. Eligibility, selection, and
              availability vary.
            </p>
            <Link className="inline-cta" href="/projects/">
              Explore project opportunities <ArrowRight size={17} aria-hidden />
            </Link>
          </div>
          <div>
            <span className="journey-icon">
              <BriefcaseBusiness size={22} aria-hidden />
            </span>
            <h2>Professional development</h2>
            <p>
              Turn your projects into talking points for a portfolio or an
              interview. Get clearer on what you can demonstrate and what to
              practice next.
            </p>
            <Link className="inline-cta" href="/career-development/">
              Explore career development <ArrowRight size={17} aria-hidden />
            </Link>
          </div>
        </section>

        <section className="marketing-section marketing-split mentor-split">
          <div>
            <span className="section-label">Instructor showcase</span>
            <h2>Guidance for the work you’re building.</h2>
            <p>
              See the teaching approach behind the Academy. Instructors guide
              practice with worked examples, focused briefs, and feedback you
              can use to revise your work.
            </p>
            <Link className="inline-cta" href="/about/">
              Meet the Academy <ArrowRight size={17} aria-hidden />
            </Link>
          </div>
          <Image
            className="marketing-photo"
            src="/academy-workshop.webp"
            alt="Illustration of learners collaborating in a coding workshop"
            width={960}
            height={640}
            unoptimized
          />
        </section>

        <section className="marketing-section story-panel">
          <GraduationCap size={32} strokeWidth={1.6} aria-hidden />
          <div>
            <h2>Student success stories</h2>
            <p>
              We’ll share verified learner stories with permission. In the
              meantime, see the kind of work a course project can help you
              demonstrate.
            </p>
          </div>
          <Link className={buttonClass("secondary")} href="/projects/">
            See project examples <ArrowRight size={17} aria-hidden />
          </Link>
        </section>

        <section className="marketing-section home-faq">
          <SectionHeading
            title="Questions before you start?"
            action={
              <Link className="inline-cta" href="/faq/">
                All FAQs <ArrowRight size={17} aria-hidden />
              </Link>
            }
          />
          <FAQList items={faq.slice(0, 4)} />
        </section>

        <section className="marketing-section conversion-band">
          <div>
            <h2>Start with a skill you want to build.</h2>
            <p>
              Find a course that fits where you are now and what you want to
              make next.
            </p>
          </div>
          <ExploreCourses placement="home_footer" />
        </section>

        <section className="marketing-section newsletter-band">
          <div>
            <h2>Stay in the loop</h2>
            <p>
              Sign up for updates on courses, workshops, and project
              opportunities.
            </p>
            <Link className="text-link" href="/privacy/">
              Privacy policy
            </Link>
          </div>
          <MarketingForm kind="newsletter" />
        </section>
      </div>
    </>
  );
}
