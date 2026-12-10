"use client";

import { useSearchParams } from "next/navigation";
import Link from "next/link";
import { CourseCheckout } from "@/features/commerce/checkout";
import { Tabs } from "@/components/ui/navigation";
import { Suspense, useState, type FormEvent } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import { Card, Skeleton, State } from "@/components/ui/data";
import { CourseCards, EnrollmentCard } from "./course-cards";
import {
  dateTime,
  failure,
  links,
  price,
  QueryState,
  StudentPager,
  useStudent,
  useStudentMutation,
  type Course,
  type Enrollment,
  type Page,
  type Progress,
} from "./data";

type Catalogue = {
  courses: Page<Course>;
  categories: { name: string; slug: string }[];
  recommended: Course[];
};
type Detail = {
  course: Course & {
    description: string | null;
    prerequisites: string | null;
    outcomes: string[];
    thumbnail_url: string | null;
    access_days: number | null;
    certificate_eligible: boolean | number;
  };
  modules: {
    id: number;
    title: string;
    lessons: { id: number; title: string; kind: string }[];
  }[];
  action:
    "purchase" | "enroll" | "start" | "continue" | "completed" | "unavailable";
  progress: Progress;
  has_access: boolean;
  checkout_available: boolean;
  expires_at: string | null;
  instructors: { name: string }[];
  skills: string[];
  practical: { title: string; kind: string; due_at: string | null }[];
  quizzes: string[];
};

function CatalogueList() {
  const [filters, setFilters] = useState("");
  const [page, setPage] = useState(1);
  const query = useStudent<Catalogue>("catalogue", `?page=${page}${filters}`);
  function filter(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPage(1);
    const values = new URLSearchParams();
    new FormData(event.currentTarget).forEach((value, name) => {
      if (typeof value === "string" && value.trim())
        values.set(name, value.trim());
    });
    setFilters("&" + values.toString());
  }
  return (
    <div className="student-stack">
      <h1 className="page-title">Explore courses</h1>
      <Card>
        <form className="student-filter-grid" onSubmit={filter}>
          <Field
            id="student-course-search"
            name="q"
            type="search"
            label="Search courses"
            placeholder="Title or topic"
            maxLength={100}
          />
          <Dropdown id="student-category" name="category" label="Category">
            <option value="">All categories</option>
            {query.data?.categories.map((item) => (
              <option key={item.slug} value={item.slug}>
                {item.name}
              </option>
            ))}
          </Dropdown>
          <Dropdown
            id="student-difficulty"
            name="difficulty"
            label="Difficulty"
          >
            <option value="">All levels</option>
            <option value="beginner">Beginner</option>
            <option value="intermediate">Intermediate</option>
            <option value="advanced">Advanced</option>
          </Dropdown>
          <Dropdown id="student-price" name="price" label="Price">
            <option value="">Any price</option>
            <option value="free">Free</option>
            <option value="paid">Paid</option>
          </Dropdown>
          <Dropdown id="student-sort" name="sort" label="Sort by">
            <option value="recent">Newest</option>
            <option value="title">Title</option>
            <option value="duration">Shortest first</option>
          </Dropdown>
          <div>
            <Button type="submit">Apply filters</Button>
          </div>
        </form>
      </Card>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {query.data && !query.error && (
        <>
          <p role="status">
            {query.data.courses.total}{" "}
            {query.data.courses.total === 1 ? "course" : "courses"} found
          </p>
          {query.data.courses.data.length ? (
            <CourseCards courses={query.data.courses.data} />
          ) : (
            <State title="No matching courses">
              Try a broader search or change the filters.
            </State>
          )}
          <StudentPager page={query.data.courses} change={setPage} />
          {query.data.recommended.length > 0 && (
            <section className="content-stack">
              <h2 className="student-section-title">Recommended for you</h2>
              <CourseCards courses={query.data.recommended} />
            </section>
          )}
        </>
      )}
    </div>
  );
}

function CourseDetails({ slug }: { slug: string }) {
  const path = `catalogue/${encodeURIComponent(slug)}`;
  const query = useStudent<Detail>(path);
  const mutation = useStudentMutation<unknown>();
  const [purchase, setPurchase] = useState(false);
  const detail = query.error ? undefined : query.data;
  const course = detail?.course;
  return (
    <div className="student-stack">
      <Link className="text-link" href={links.explore}>
        Back to course catalogue
      </Link>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {detail && course && (
        <>
          <header className="content-stack">
            <h1 className="page-title">{course.title}</h1>
            <p>{course.summary}</p>
          </header>
          <div className="staff-grid">
            <Card className="content-stack">
              <h2>About the course</h2>
              <p className="whitespace-pre-wrap">
                {course.description || course.summary}
              </p>
              <p>
                <strong>Instructor:</strong>{" "}
                {detail.instructors.map((item) => item.name).join(", ") ||
                  "Not listed"}
              </p>
              <p>
                <strong>Prerequisites:</strong>{" "}
                {course.prerequisites || "None listed"}
              </p>
              <p>
                <strong>Skills:</strong>{" "}
                {detail.skills.join(", ") || "None listed"}
              </p>
              <h3>Learning outcomes</h3>
              {course.outcomes.length ? (
                <ul className="article-list">
                  {course.outcomes.map((item, index) => (
                    <li key={index}>{item}</li>
                  ))}
                </ul>
              ) : (
                <p>No outcomes listed.</p>
              )}
            </Card>
            <Card className="content-stack">
              <h2>Access and pricing</h2>
              <p>
                {price(course)} · {course.difficulty}
                {course.duration_minutes
                  ? ` · ${course.duration_minutes} minutes`
                  : ""}
              </p>
              {course.thumbnail_url &&
                /^https?:\/\//.test(course.thumbnail_url) && (
                  <a
                    className="text-link"
                    href={course.thumbnail_url}
                    target="_blank"
                    rel="noreferrer"
                  >
                    View course thumbnail
                  </a>
                )}
              <p>
                {detail.expires_at
                  ? `Your access expires ${dateTime(detail.expires_at)}.`
                  : course.access_days
                    ? `Access lasts ${course.access_days} days from the grant.`
                    : "No scheduled access expiry."}
              </p>
              <p>
                {course.certificate_eligible
                  ? "Certificate eligible after completing the course. An administrator issues the certificate."
                  : "This course does not issue a certificate."}
              </p>
              {detail.action === "enroll" && (
                <div>
                  <Button
                    disabled={mutation.isPending}
                    onClick={() => mutation.mutate({ path: `${path}/enroll` })}
                  >
                    Enroll
                  </Button>
                </div>
              )}
              {detail.action === "purchase" && (
                <div className="content-stack">
                  <div>
                    <Button
                      variant="secondary"
                      onClick={() => setPurchase((value) => !value)}
                      aria-expanded={purchase}
                    >
                      Purchase
                    </Button>
                  </div>
                  {purchase && detail.checkout_available && (
                    <CourseCheckout slug={slug} />
                  )}
                  {purchase && !detail.checkout_available && (
                    <>
                      <p>
                        Online checkout is unavailable. You can request course
                        availability without making a payment.
                      </p>
                      <div>
                        <Button
                          disabled={mutation.isPending || mutation.isSuccess}
                          onClick={() =>
                            mutation.mutate({
                              path: `${path}/purchase-interest`,
                            })
                          }
                        >
                          Request purchase information
                        </Button>
                      </div>
                      {mutation.isSuccess && (
                        <p role="status">Your request was received.</p>
                      )}
                    </>
                  )}
                </div>
              )}
              {detail.progress.resume_lesson_id &&
                detail.has_access &&
                ["start", "continue", "completed"].includes(detail.action) && (
                  <div>
                    {detail.action === "completed" && (
                      <p role="status">Completed</p>
                    )}
                    <Link
                      className="ui-button ui-button--primary"
                      href={links.lesson(detail.progress.resume_lesson_id)}
                    >
                      {detail.action === "completed"
                        ? "Review course"
                        : detail.action === "start"
                          ? "Start learning"
                          : "Continue learning"}
                    </Link>
                  </div>
                )}
              {detail.action === "unavailable" && (
                <p>
                  New enrollment is unavailable.{" "}
                  <Link className="text-link" href="/contact/">
                    Contact support
                  </Link>
                </p>
              )}
              {mutation.error && (
                <p className="ui-field-error" role="alert">
                  {failure(mutation.error)}
                </p>
              )}
            </Card>
          </div>
          <Card className="content-stack">
            <h2>Curriculum</h2>
            {detail.modules.length ? (
              detail.modules.map((module) => (
                <details key={module.id} className="staff-subgroup">
                  <summary>{module.title}</summary>
                  <ol className="article-list">
                    {module.lessons.map((lesson) => (
                      <li key={lesson.id}>
                        {detail.has_access ? (
                          <Link
                            className="text-link"
                            href={links.lesson(lesson.id)}
                          >
                            {lesson.title}
                          </Link>
                        ) : (
                          lesson.title
                        )}{" "}
                        · {lesson.kind}
                        {detail.progress.completed_ids.includes(lesson.id)
                          ? " · Complete"
                          : ""}
                      </li>
                    ))}
                  </ol>
                </details>
              ))
            ) : (
              <p>The curriculum hasn’t been added yet.</p>
            )}
          </Card>
          <Card className="content-stack">
            <h2>Practical requirements</h2>
            {detail.practical.length || detail.quizzes.length ? (
              <ul className="article-list">
                {detail.practical.map((item, index) => (
                  <li key={index}>
                    {item.title} · {item.kind}
                    {item.due_at ? ` · Due ${dateTime(item.due_at)}` : ""}
                  </li>
                ))}
                {detail.quizzes.map((item, index) => (
                  <li key={`quiz-${index}`}>{item} · Quiz overview</li>
                ))}
              </ul>
            ) : (
              <p>There are no listed practical requirements.</p>
            )}
          </Card>
        </>
      )}
    </div>
  );
}

function ExploreContent() {
  const slug = useSearchParams().get("course");
  return slug ? <CourseDetails key={slug} slug={slug} /> : <CatalogueList />;
}

export function ExploreCourses() {
  return (
    <Suspense fallback={<Skeleton label="Loading course discovery" />}>
      <ExploreContent />
    </Suspense>
  );
}

export function MyLearning() {
  const tabs = [
    ["enrolled", "Enrolled"],
    ["in-progress", "In progress"],
    ["completed", "Completed"],
  ];
  return (
    <div className="student-stack">
      <h1 className="page-title">My Learning</h1>
      <Tabs
        label="My Learning status"
        mountInactive={false}
        items={tabs.map(([tab, label]) => ({
          label,
          content: <LibraryPanel key={tab} tab={tab} />,
        }))}
      />
    </div>
  );
}

function LibraryPanel({ tab }: { tab: string }) {
  const [page, setPage] = useState(1);
  const query = useStudent<{ entries: Page<Enrollment> }>(
    "library",
    `?tab=${tab}&page=${page}`,
  );
  const entries = query.data?.entries;
  return (
    <div className="student-stack">
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {entries && !query.error && (
        <>
          {entries.data.length ? (
            <div className="student-card-grid">
              {entries.data.map((item) => (
                <EnrollmentCard key={item.id} item={item} />
              ))}
            </div>
          ) : (
            <State
              title="No courses here yet"
              action={
                <Link className="inline-cta" href={links.explore}>
                  Explore courses
                </Link>
              }
            >
              Courses appear here when they match this filter.
            </State>
          )}
          <StudentPager page={entries} change={setPage} />
        </>
      )}
    </div>
  );
}
