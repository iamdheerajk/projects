"use client";

import { useState, type ReactNode } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import { Card } from "@/components/ui/data";
import { staffDownload } from "@/features/marketing/services/public-api";
import {
  Confirm,
  Feedback,
  Pager,
  StaffForm,
  TextArea,
  useStaffAction,
  useStaffRead,
  type Page,
} from "./shared";

type Named = { id: number; name: string };
type Lookups = {
  categories: Named[];
  skills: Named[];
  instructors: Named[];
  videos: { id: number; storage_key: string }[];
};
type Row = { id: number; title: string };
type Quiz = Row & {
  questions: {
    prompt: string;
    question_options: { body: string; is_correct: boolean }[];
  }[];
};
type Lesson = Row & {
  body: string | null;
  video_asset_id: number | null;
  lesson_resources: Row[];
  assignments: (Row & {
    kind: string;
    instructions: string;
    due_at?: string | null;
  })[];
  quizzes: Quiz[];
};
type Module = Row & { lessons: Lesson[] };
type Course = Row & {
  slug: string;
  status: string;
  summary: string;
  description: string | null;
  thumbnail_url: string | null;
  difficulty: string;
  duration_minutes: number | null;
  prerequisites: string | null;
  outcomes: string[];
  skill_ids: number[];
  course_categories: { category_id: number }[];
  course_instructors: { instructor_id: number }[];
  modules: Module[];
  price: string;
  currency: string;
  access_days: number | null;
  certificate_eligible: boolean | number;
};
type Select = { id: number; name: string };
type Save = (action: string, values: Record<string, unknown>) => void;
const steps = [
  "Course information",
  "Curriculum",
  "Lesson content",
  "Practical assessments",
  "Pricing and access",
  "Preview and publish",
];
const split = (value: FormDataEntryValue | null) =>
  String(value ?? "")
    .split("\n")
    .map((line) => line.trim())
    .filter(Boolean);
const entries = (form: FormData) => Object.fromEntries(form.entries());

function Choice({
  id,
  name,
  label,
  items,
  value,
}: {
  id: string;
  name: string;
  label: string;
  items: Select[];
  value?: number | null;
}) {
  return (
    <Dropdown id={id} name={name} label={label} defaultValue={value ?? ""}>
      <option value="">None</option>
      {items.map((item) => (
        <option key={item.id} value={item.id}>
          {item.name}
        </option>
      ))}
    </Dropdown>
  );
}

function Reorder({
  label,
  rows,
  onReorder,
  disabled,
}: {
  label: string;
  rows: Row[];
  onReorder: (ids: number[]) => void;
  disabled: boolean;
}) {
  const [dragged, setDragged] = useState<number>();
  function move(from: number, to: number) {
    if (disabled || from < 0 || to < 0 || to >= rows.length || from === to)
      return;
    const ids = rows.map((row) => row.id);
    const [id] = ids.splice(from, 1);
    ids.splice(to, 0, id);
    onReorder(ids);
  }
  return (
    <ol aria-label={label}>
      {rows.map((row, index) => (
        <li
          key={row.id}
          className="staff-drag-row"
          draggable={!disabled}
          onDragStart={(event) => {
            event.dataTransfer.setData("text/plain", String(row.id));
            setDragged(row.id);
          }}
          onDragEnd={() => setDragged(undefined)}
          onDragOver={(event) => {
            if (dragged !== undefined) event.preventDefault();
          }}
          onDrop={(event) => {
            event.preventDefault();
            move(
              rows.findIndex((item) => item.id === dragged),
              index,
            );
            setDragged(undefined);
          }}
        >
          <span>
            {index + 1}. {row.title}
          </span>
          <Button
            variant="quiet"
            disabled={disabled || index === 0}
            onClick={() => move(index, index - 1)}
            aria-label={`Move ${row.title} up`}
          >
            ↑
          </Button>
          <Button
            variant="quiet"
            disabled={disabled || index === rows.length - 1}
            onClick={() => move(index, index + 1)}
            aria-label={`Move ${row.title} down`}
          >
            ↓
          </Button>
        </li>
      ))}
    </ol>
  );
}

function Information({
  course,
  lookups,
  save,
  admin,
  busy,
}: {
  course: Course;
  lookups: Lookups;
  save: Save;
  admin: boolean;
  busy: boolean;
}) {
  return (
    <StaffForm
      disabled={busy}
      label="Save course information"
      onSave={(form) =>
        save("information", {
          ...entries(form),
          outcomes: split(form.get("outcomes")),
          skill_ids: form.getAll("skill_ids"),
        })
      }
    >
      <Field
        id="info-title"
        name="title"
        label="Title"
        defaultValue={course.title}
        maxLength={180}
        required
      />
      <p>
        Course slug: <strong>{course.slug}</strong>
      </p>
      <Field
        id="info-summary"
        name="summary"
        label="Short summary"
        defaultValue={course.summary}
        maxLength={400}
        required
      />
      <TextArea
        label="Description"
        name="description"
        value={course.description}
      />
      <Field
        id="info-thumbnail"
        name="thumbnail_url"
        label="Thumbnail URL"
        defaultValue={course.thumbnail_url ?? ""}
        type="url"
      />
      <Choice
        id="info-category"
        name="category_id"
        label="Category"
        items={lookups.categories}
        value={course.course_categories[0]?.category_id}
      />
      {admin && (
        <Choice
          id="info-instructor"
          name="instructor_id"
          label="Instructor"
          items={lookups.instructors}
          value={course.course_instructors[0]?.instructor_id}
        />
      )}
      {admin && course.course_instructors.length > 0 && (
        <label className="check-label">
          <input type="checkbox" name="confirm_instructor_change" value="yes" />{" "}
          Confirm instructor reassignment if changed.
        </label>
      )}
      <Dropdown
        id="info-level"
        name="difficulty"
        label="Difficulty"
        defaultValue={course.difficulty}
      >
        <option value="beginner">Beginner</option>
        <option value="intermediate">Intermediate</option>
        <option value="advanced">Advanced</option>
      </Dropdown>
      <Field
        id="info-duration"
        name="duration_minutes"
        label="Estimated minutes"
        type="number"
        min={1}
        max={100000}
        defaultValue={course.duration_minutes ?? ""}
      />
      <TextArea
        label="Prerequisites"
        name="prerequisites"
        value={course.prerequisites}
      />
      <TextArea
        label="Learning outcomes, one per line"
        name="outcomes"
        value={course.outcomes.join("\n")}
      />
      <label className="ui-field">
        Skills
        <select
          name="skill_ids"
          className="ui-input"
          multiple
          defaultValue={course.skill_ids.map(String)}
        >
          {lookups.skills.map((skill) => (
            <option key={skill.id} value={skill.id}>
              {skill.name}
            </option>
          ))}
        </select>
      </label>
    </StaffForm>
  );
}

function Curriculum({
  course,
  save,
  busy,
}: {
  course: Course;
  save: Save;
  busy: boolean;
}) {
  return (
    <div className="content-stack">
      <StaffForm
        disabled={busy}
        label="Add module"
        onSave={(form) => save("module", entries(form))}
      >
        <Field
          id="module-title"
          name="title"
          label="New module title"
          required
          maxLength={180}
        />
      </StaffForm>
      {course.modules.length === 0 && (
        <p>Add a module to start the curriculum.</p>
      )}
      <Reorder
        label="Module order"
        rows={course.modules}
        disabled={busy}
        onReorder={(ids) => save("order", { ids })}
      />
      {course.modules.map((module) => (
        <div className="staff-subgroup content-stack" key={module.id}>
          <StaffForm
            disabled={busy}
            label="Rename module"
            onSave={(form) =>
              save("module", { module_id: module.id, ...entries(form) })
            }
          >
            <Field
              id={`module-name-${module.id}`}
              name="title"
              label="Module title"
              defaultValue={module.title}
              required
              maxLength={180}
            />
          </StaffForm>
          <Reorder
            label={`Lessons in ${module.title}`}
            rows={module.lessons}
            disabled={busy}
            onReorder={(ids) => save("order", { module_id: module.id, ids })}
          />
        </div>
      ))}
    </div>
  );
}

function LessonFields({
  moduleId,
  lesson,
  lookups,
  save,
  busy,
}: {
  moduleId: number;
  lesson?: Lesson;
  lookups: Lookups;
  save: Save;
  busy: boolean;
}) {
  const key = lesson?.id ?? `new-${moduleId}`;
  return (
    <StaffForm
      label={lesson ? "Save lesson" : "Add lesson"}
      disabled={busy}
      onSave={(form) =>
        save("lesson", {
          module_id: moduleId,
          lesson_id: lesson?.id,
          ...entries(form),
        })
      }
    >
      <Field
        id={`lesson-title-${key}`}
        name="title"
        label={lesson ? "Lesson title" : "New lesson title"}
        defaultValue={lesson?.title}
        maxLength={180}
        required
      />
      <TextArea label="Text content" name="body" value={lesson?.body} />
      <Choice
        id={`lesson-video-${key}`}
        name="video_asset_id"
        label="Video asset"
        items={lookups.videos.map((video) => ({
          id: video.id,
          name: `Video #${video.id}`,
        }))}
        value={lesson?.video_asset_id}
      />
    </StaffForm>
  );
}

function LessonContent({
  course,
  lookups,
  save,
  upload,
  busy,
}: {
  course: Course;
  lookups: Lookups;
  save: Save;
  upload: (form: FormData) => void;
  busy: boolean;
}) {
  if (!course.modules.length) return <p>Add a module in Curriculum first.</p>;
  return (
    <div className="content-stack">
      {course.modules.map((module) => (
        <details
          key={module.id}
          className="staff-subgroup"
          open={course.modules.length === 1}
        >
          <summary>
            <strong>{module.title}</strong>
          </summary>
          <div className="content-stack">
            <LessonFields
              moduleId={module.id}
              lookups={lookups}
              save={save}
              busy={busy}
            />
            {module.lessons.map((lesson) => (
              <details key={lesson.id} className="staff-subgroup">
                <summary>{lesson.title}</summary>
                <div className="content-stack">
                  <LessonFields
                    moduleId={module.id}
                    lesson={lesson}
                    lookups={lookups}
                    save={save}
                    busy={busy}
                  />
                  {lesson.lesson_resources.map((row) => (
                    <a
                      className="text-link"
                      key={row.id}
                      href={staffDownload(
                        `/editor/courses/${course.id}/resources/${row.id}`,
                      )}
                    >
                      {row.title}
                    </a>
                  ))}
                  <StaffForm
                    label="Upload downloadable resource"
                    disabled={busy}
                    onSave={(form) => {
                      form.set("lesson_id", String(lesson.id));
                      upload(form);
                    }}
                  >
                    <Field
                      id={`resource-title-${lesson.id}`}
                      name="title"
                      label="Resource title"
                      required
                    />
                    <Field
                      id={`resource-file-${lesson.id}`}
                      name="file"
                      label="Resource file"
                      type="file"
                      accept=".pdf,.txt,.zip,.png,.jpg,.jpeg"
                      required
                    />
                  </StaffForm>
                </div>
              </details>
            ))}
          </div>
        </details>
      ))}
    </div>
  );
}

function QuizFields({
  lesson,
  quiz,
  save,
  busy,
}: {
  lesson: Lesson;
  quiz?: Quiz;
  save: Save;
  busy: boolean;
}) {
  const [count, setCount] = useState(quiz?.questions.length ?? 1);
  const id = quiz?.id ?? `new-${lesson.id}`;
  return (
    <StaffForm
      label={quiz ? "Replace quiz questions" : "Create quiz"}
      disabled={busy}
      onSave={(form) => {
        const questions = Array.from({ length: count }, (_, i) => ({
          prompt: form.get(`prompt-${i}`),
          options: split(form.get(`options-${i}`)),
          correct: Number(form.get(`correct-${i}`)) - 1,
        }));
        save("quiz", {
          lesson_id: lesson.id,
          quiz_id: quiz?.id,
          title: form.get("title"),
          confirm: form.get("confirm"),
          questions,
        });
      }}
    >
      <Field
        id={`quiz-title-${id}`}
        name="title"
        label="Quiz title"
        defaultValue={quiz?.title}
        maxLength={180}
        required
      />
      {Array.from({ length: count }, (_, index) => {
        const question = quiz?.questions[index];
        const correct =
          question?.question_options.findIndex((option) => option.is_correct) ??
          -1;
        return (
          <fieldset key={index} className="staff-subgroup content-stack">
            <legend>Question {index + 1}</legend>
            <Field
              id={`prompt-${id}-${index}`}
              name={`prompt-${index}`}
              label="Question prompt"
              defaultValue={question?.prompt}
              required
            />
            <TextArea
              label="Answer options, one per line (2 to 6)"
              name={`options-${index}`}
              value={question?.question_options
                .map((option) => option.body)
                .join("\n")}
              required
            />
            <Field
              id={`correct-${id}-${index}`}
              name={`correct-${index}`}
              label="Correct option number"
              type="number"
              min={1}
              max={6}
              defaultValue={correct >= 0 ? correct + 1 : 1}
              required
            />
          </fieldset>
        );
      })}
      <div className="staff-actions">
        <Button
          variant="secondary"
          disabled={busy || count >= 30}
          onClick={() => setCount((value) => value + 1)}
        >
          Add question
        </Button>
        <Button
          variant="quiet"
          disabled={busy || count <= 1}
          onClick={() => setCount((value) => value - 1)}
        >
          Remove last question from form
        </Button>
      </div>
      {quiz && (
        <Confirm>
          Replace the current quiz questions. Quizzes with learner attempts are
          protected.
        </Confirm>
      )}
    </StaffForm>
  );
}

function AssignmentFields({
  lesson,
  assignment,
  busy,
  save,
}: {
  lesson: Lesson;
  assignment?: Lesson["assignments"][number];
  busy: boolean;
  save: Save;
}) {
  const id = assignment?.id ?? `new-${lesson.id}`;
  return (
    <StaffForm
      label={assignment ? "Save assessment" : "Add assessment"}
      disabled={busy}
      onSave={(form) =>
        save("assignment", {
          ...entries(form),
          lesson_id: lesson.id,
          assignment_id: assignment?.id,
        })
      }
    >
      <Field
        id={`assessment-title-${id}`}
        name="title"
        label="Assessment title"
        defaultValue={assignment?.title}
        maxLength={180}
        required
      />
      <Dropdown
        id={`assessment-kind-${id}`}
        name="kind"
        label="Assessment type"
        defaultValue={assignment?.kind ?? "assignment"}
      >
        <option value="assignment">Assignment</option>
        <option value="practical">Practical task</option>
      </Dropdown>
      <Field
        id={`assessment-due-${id}`}
        name="due_at"
        label="Deadline (UTC, optional)"
        type="datetime-local"
        defaultValue={assignment?.due_at?.replace(" ", "T").slice(0, 16) ?? ""}
      />
      <TextArea
        name="instructions"
        label="Instructions"
        value={assignment?.instructions}
        required
      />
    </StaffForm>
  );
}

function Assessments({
  course,
  save,
  busy,
}: {
  course: Course;
  save: Save;
  busy: boolean;
}) {
  const lessons = course.modules.flatMap((module) => module.lessons);
  if (!lessons.length) return <p>Add a lesson before creating assessments.</p>;
  return (
    <div>
      {lessons.map((lesson) => (
        <details className="staff-subgroup" key={lesson.id}>
          <summary>{lesson.title}</summary>
          <div className="content-stack">
            <details>
              <summary>Add an assignment or practical task</summary>
              <AssignmentFields lesson={lesson} save={save} busy={busy} />
            </details>
            {lesson.assignments.map((assignment) => (
              <details key={assignment.id}>
                <summary>{assignment.title}</summary>
                <AssignmentFields
                  lesson={lesson}
                  assignment={assignment}
                  save={save}
                  busy={busy}
                />
              </details>
            ))}
            <details>
              <summary>Add a quiz</summary>
              <QuizFields lesson={lesson} save={save} busy={busy} />
            </details>
            {lesson.quizzes.map((quiz) => (
              <details key={quiz.id}>
                <summary>{quiz.title}</summary>
                <QuizFields
                  lesson={lesson}
                  quiz={quiz}
                  save={save}
                  busy={busy}
                />
              </details>
            ))}
          </div>
        </details>
      ))}
    </div>
  );
}

function Pricing({
  course,
  save,
  busy,
}: {
  course: Course;
  save: Save;
  busy: boolean;
}) {
  return (
    <StaffForm
      label="Save pricing and access"
      disabled={busy}
      onSave={(form) =>
        save("pricing", {
          ...entries(form),
          certificate_eligible: form.has("certificate_eligible"),
        })
      }
    >
      <Field
        id="course-price"
        name="price"
        label="Price (0 for free)"
        type="number"
        min={0}
        step="0.01"
        defaultValue={course.price}
        required
      />
      <Dropdown
        id="course-currency"
        name="currency"
        label="Currency"
        defaultValue={course.currency}
      >
        {["INR", "USD", "EUR", "GBP"].map((value) => (
          <option key={value}>{value}</option>
        ))}
      </Dropdown>
      <Field
        id="access-days"
        name="access_days"
        label="Access duration in days (blank for no expiry)"
        type="number"
        min={1}
        max={36500}
        defaultValue={course.access_days ?? ""}
      />
      <label className="check-label">
        <input
          type="checkbox"
          name="certificate_eligible"
          defaultChecked={Boolean(course.certificate_eligible)}
        />{" "}
        Certificate eligible
      </label>
    </StaffForm>
  );
}

function Publication({
  course,
  admin,
  save,
  busy,
}: {
  course: Course;
  admin: boolean;
  save: Save;
  busy: boolean;
}) {
  const [state, setState] = useState(course.status);
  const destructive =
    state === "archived" ||
    (course.status === "published" && state !== "published");
  return (
    <div className="content-stack">
      <h3>{course.title}</h3>
      <p>{course.description || course.summary}</p>
      {course.thumbnail_url && (
        <a
          href={course.thumbnail_url}
          target="_blank"
          rel="noreferrer"
          className="text-link"
        >
          Open thumbnail
        </a>
      )}
      <p>
        {course.difficulty} · {course.duration_minutes ?? "Unspecified"} minutes
        · {course.currency} {course.price}
      </p>
      {course.outcomes.length > 0 && (
        <ul className="article-list">
          {course.outcomes.map((value, i) => (
            <li key={i}>{value}</li>
          ))}
        </ul>
      )}
      {course.modules.map((module) => (
        <details key={module.id} className="staff-subgroup">
          <summary>{module.title}</summary>
          {module.lessons.map((lesson) => (
            <section key={lesson.id} className="staff-subgroup">
              <h4>{lesson.title}</h4>
              <p className="whitespace-pre-wrap">{lesson.body}</p>
              {lesson.video_asset_id && (
                <a
                  className="text-link"
                  href={staffDownload(
                    `/editor/courses/${course.id}/lessons/${lesson.id}/video`,
                  )}
                >
                  Download video preview
                </a>
              )}
              {lesson.lesson_resources.map((row) => (
                <p key={row.id}>
                  <a
                    className="text-link"
                    href={staffDownload(
                      `/editor/courses/${course.id}/resources/${row.id}`,
                    )}
                  >
                    {row.title}
                  </a>
                </p>
              ))}
            </section>
          ))}
        </details>
      ))}
      {(admin || ["draft", "preview"].includes(course.status)) && (
        <StaffForm
          label="Apply publication status"
          disabled={busy || state === course.status}
          onSave={(form) => save("status", entries(form))}
        >
          <Dropdown
            id="publication-status"
            name="status"
            label="Publication status"
            value={state}
            onChange={(event) => setState(event.target.value)}
          >
            {(admin
              ? ["draft", "preview", "published", "archived"]
              : ["draft", "preview"]
            ).map((value) => (
              <option value={value} key={value}>
                {value}
              </option>
            ))}
          </Dropdown>
          {destructive && (
            <Confirm>Confirm this change to catalogue visibility.</Confirm>
          )}
        </StaffForm>
      )}
    </div>
  );
}

function Editor({ id, admin }: { id: number; admin: boolean }) {
  const [step, setStep] = useState(0);
  const current = useStaffRead<Course>(`/editor/courses/${id}`);
  const lookups = useStaffRead<Lookups>("/editor/courses/lookups");
  const action = useStaffAction();
  const course = current.data;
  function save(actionName: string, values: Record<string, unknown>) {
    void action.run(
      `/editor/courses/${id}`,
      { ...values, action: actionName },
      current.reload,
    );
  }
  const busy = action.busy || current.loading;
  let panel: ReactNode;
  if (course && lookups.data && !current.loading) {
    const locked = !["draft", "preview"].includes(course.status);
    if (locked && step !== 5)
      panel = (
        <p>
          Open Preview and publish to move this course back to draft before
          editing.
        </p>
      );
    else
      switch (step) {
        case 0:
          panel = (
            <Information
              course={course}
              lookups={lookups.data}
              save={save}
              admin={admin}
              busy={busy}
            />
          );
          break;
        case 1:
          panel = <Curriculum course={course} save={save} busy={busy} />;
          break;
        case 2:
          panel = (
            <LessonContent
              course={course}
              lookups={lookups.data}
              save={save}
              busy={busy}
              upload={(form) =>
                void action.run(
                  `/editor/courses/${id}/resources`,
                  form,
                  current.reload,
                )
              }
            />
          );
          break;
        case 3:
          panel = <Assessments course={course} save={save} busy={busy} />;
          break;
        case 4:
          panel = admin ? (
            <Pricing course={course} save={save} busy={busy} />
          ) : (
            <p>Administrators manage prices and access rules.</p>
          );
          break;
        case 5:
          panel = (
            <Publication
              course={course}
              admin={admin}
              save={save}
              busy={busy}
            />
          );
          break;
      }
  }
  return (
    <Card className="content-stack">
      <h2>
        {course?.title ?? "Loading course…"}{" "}
        {course && <small>· {course.status}</small>}
      </h2>
      <ol className="staff-steps">
        {steps.map((label, index) => (
          <li key={label}>
            <Button
              variant="quiet"
              aria-current={index === step ? "step" : undefined}
              onClick={() => setStep(index)}
            >
              {index + 1}. {label}
            </Button>
          </li>
        ))}
      </ol>
      <Feedback
        error={current.error || lookups.error || action.error}
        message={action.message}
      />
      {current.loading && <p role="status">Refreshing course…</p>}
      <section aria-label={steps[step]}>{panel}</section>
    </Card>
  );
}

export function CourseBuilder({ admin = false }: { admin?: boolean }) {
  const [selected, setSelected] = useState<number>();
  const [page, setPage] = useState(1);
  const [query, setQuery] = useState("");
  const list = useStaffRead<Page<Course>>(
    `/editor/courses?page=${page}&q=${encodeURIComponent(query)}`,
  );
  const action = useStaffAction();
  return (
    <div className="content-stack">
      <h1 className="page-title">Course builder</h1>
      {selected !== undefined ? (
        <>
          <div>
            <Button
              variant="secondary"
              onClick={() => {
                setSelected(undefined);
                list.reload();
              }}
            >
              Back to courses
            </Button>
          </div>
          <Editor key={selected} id={selected} admin={admin} />
        </>
      ) : (
        <>
          <Card className="content-stack">
            <h2>Create a draft</h2>
            <StaffForm
              label="Create draft"
              disabled={action.busy}
              onSave={(form) =>
                void action.run<{ id: number }>(
                  "/editor/courses",
                  entries(form),
                  (data) => setSelected(data.id),
                )
              }
            >
              <Field
                id="draft-title"
                name="title"
                label="Title"
                maxLength={180}
                required
              />
              <Field
                id="draft-slug"
                name="slug"
                label="Slug"
                pattern="[a-z0-9]+(?:-[a-z0-9]+)*"
                hint="Use lowercase letters, numbers, and hyphens. The URL stays fixed after creation."
                required
              />
              <Field
                id="draft-summary"
                name="summary"
                label="Short summary"
                maxLength={400}
                required
              />
            </StaffForm>
            <Feedback error={action.error} />
          </Card>
          <Card className="content-stack">
            <h2>Courses</h2>
            <StaffForm
              label="Search courses"
              onSave={(form) => {
                setPage(1);
                setQuery(String(form.get("query") ?? ""));
              }}
            >
              <Field
                id="course-search"
                name="query"
                label="Course title"
                type="search"
              />
            </StaffForm>
            <Feedback error={list.error} />
            {list.loading && <p role="status">Loading courses…</p>}
            {list.data && (
              <>
                {list.data.data.length ? (
                  <ul>
                    {list.data.data.map((course) => (
                      <li key={course.id} className="staff-drag-row">
                        <span>
                          {course.title} · {course.status} · #{course.id}
                        </span>
                        <Button
                          variant="quiet"
                          onClick={() => setSelected(course.id)}
                          aria-label={`Open ${course.title}`}
                        >
                          Open
                        </Button>
                      </li>
                    ))}
                  </ul>
                ) : (
                  <p>No courses match.</p>
                )}
                <Pager page={list.data} change={setPage} />
              </>
            )}
          </Card>
        </>
      )}
    </div>
  );
}
