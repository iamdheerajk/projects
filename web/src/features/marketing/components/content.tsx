import Link from "next/link";
import type { ReactNode } from "react";
import { ArrowRight, Braces, Layers3, Palette, Terminal } from "lucide-react";
import { Breadcrumbs } from "@/components/ui/navigation";
import type { Course } from "../services/catalogue";

export const categories = [
  { name: "Web development", icon: Layers3, tone: "purple" },
  { name: "Programming", icon: Braces, tone: "green" },
  { name: "Design", icon: Palette, tone: "amber" },
  { name: "Developer tools", icon: Terminal, tone: "blue" },
];

export function categoryStyle(name: string) {
  return (
    categories.find((category) => category.name === name) ?? {
      icon: Layers3,
      tone: "purple",
    }
  );
}

export function CourseCard({ course }: { course: Course }) {
  const { icon: Icon, tone } = categoryStyle(course.category);
  return (
    <article className={`course-card tone-${tone}`}>
      <div className="course-art" aria-hidden="true">
        <div className="course-orbit" />
        <span className="course-glyph">
          <Icon strokeWidth={1.6} size={31} />
        </span>
      </div>
      <div className="course-card-body">
        <p className="course-meta">
          {course.category} <span aria-hidden="true">·</span> {course.level}
        </p>
        <h3>
          <Link href={`/courses/${course.slug}/`}>{course.title}</Link>
        </h3>
        <p>{course.summary}</p>
        <Link
          className="course-link"
          aria-label={`View course: ${course.title}`}
          href={`/courses/${course.slug}/`}
        >
          View course <ArrowRight size={16} aria-hidden />
        </Link>
      </div>
    </article>
  );
}

export function CourseCards({ courses }: { courses: Course[] }) {
  return (
    <div className="course-grid">
      {courses.map((course) => (
        <CourseCard course={course} key={course.slug} />
      ))}
    </div>
  );
}

export function SectionHeading({
  title,
  children,
  action,
}: {
  title: string;
  children?: ReactNode;
  action?: ReactNode;
}) {
  return (
    <div className="marketing-section-heading">
      <div>
        <h2>{title}</h2>
        {children && <p>{children}</p>}
      </div>
      {action}
    </div>
  );
}

export function PageIntro({
  title,
  description,
  parent,
}: {
  title: string;
  description: string;
  parent?: { label: string; href: string };
}) {
  return (
    <header className="marketing-page-intro">
      <Breadcrumbs
        items={[
          { label: "Home", href: "/" },
          ...(parent ? [parent] : []),
          { label: title },
        ]}
      />
      <h1>{title}</h1>
      <p>{description}</p>
    </header>
  );
}

export function FAQList({
  items,
}: {
  items: { question: string; answer: string }[];
}) {
  return (
    <div className="faq-list">
      {items.map((item) => (
        <details key={item.question}>
          <summary>{item.question}</summary>
          <p>{item.answer}</p>
        </details>
      ))}
    </div>
  );
}

export function JsonLd({ data }: { data: Record<string, unknown> }) {
  return (
    <script
      type="application/ld+json"
      dangerouslySetInnerHTML={{
        __html: JSON.stringify(data).replace(/</g, "\\u003c"),
      }}
    />
  );
}
