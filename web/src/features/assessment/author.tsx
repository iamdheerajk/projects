"use client";

import { useState } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import { Confirm, StaffForm, TextArea } from "@/features/admin/shared";

export const questionTypes = {
  multiple_choice: "Multiple choice",
  multiple_select: "Multiple select",
  true_false: "True or false",
  fill_blank: "Fill in the blank",
  short_answer: "Short answer",
} as const;
export type Kind = keyof typeof questionTypes;
export type Named = { id: number; name: string };
type Save = (action: string, data: Record<string, unknown>) => void;
type AuthorQuestion = {
  prompt: string;
  kind: Kind;
  explanation: string | null;
  accepted_answers: string[] | null;
  question_options: { body: string; is_correct: boolean | number }[];
};
export type AuthorQuiz = {
  id: number;
  title: string;
  time_limit_seconds: number | null;
  attempt_limit: number | null;
  pass_score: number;
  questions: AuthorQuestion[];
};
export type AuthorAssignment = {
  id: number;
  title: string;
  kind: string;
  instructions: string;
  due_at?: string | null;
  approval_required: boolean | number;
  project_id: number | null;
  code_language: string | null;
  starter_code: string | null;
  submissions_exists?: boolean;
  skills: Named[];
  rubric?: {
    rubric_criteria: { name: string; max_score: string | number }[];
  } | null;
};

const lines = (value: FormDataEntryValue | null) =>
  String(value ?? "")
    .split("\n")
    .map((text) => text.trim())
    .filter(Boolean);
const numberOrNull = (value: FormDataEntryValue | null) =>
  value ? Number(value) : null;

export function QuizFields({
  lessonId,
  quiz,
  save,
  busy,
}: {
  lessonId: number;
  quiz?: AuthorQuiz;
  save: Save;
  busy: boolean;
}) {
  const id = quiz?.id ?? `new-${lessonId}`;
  const [kinds, setKinds] = useState<Kind[]>(
    () =>
      quiz?.questions.map((question) => question.kind) ?? ["multiple_choice"],
  );
  function submit(form: FormData) {
    const questions = kinds.map((kind, index) => {
      const choice =
        kind === "multiple_choice" ||
        kind === "multiple_select" ||
        kind === "true_false";
      return {
        kind,
        prompt: form.get(`prompt-${index}`),
        explanation: form.get(`explanation-${index}`),
        ...(choice
          ? {
              correct: String(form.get(`correct-${index}`))
                .split(",")
                .map((value) => Number(value.trim()) - 1),
            }
          : {}),
        ...(choice && kind !== "true_false"
          ? { options: lines(form.get(`options-${index}`)) }
          : {}),
        ...(kind === "fill_blank"
          ? { accepted_answers: lines(form.get(`answers-${index}`)) }
          : {}),
      };
    });
    save("quiz", {
      lesson_id: lessonId,
      quiz_id: quiz?.id,
      title: form.get("title"),
      confirm: form.get("confirm"),
      time_minutes: numberOrNull(form.get("time_minutes")),
      attempt_limit: numberOrNull(form.get("attempt_limit")),
      pass_score: numberOrNull(form.get("pass_score")),
      questions,
    });
  }
  return (
    <StaffForm
      label={quiz ? "Replace quiz questions" : "Create quiz"}
      onSave={submit}
      disabled={busy}
    >
      <Field
        id={`quiz-title-${id}`}
        name="title"
        label="Quiz title"
        defaultValue={quiz?.title}
        maxLength={180}
        required
      />
      <div className="learning-form-fields">
        <Field
          id={`quiz-timer-${id}`}
          name="time_minutes"
          label="Time limit (minutes, optional)"
          type="number"
          min={1}
          max={120}
          defaultValue={
            quiz
              ? quiz.time_limit_seconds
                ? quiz.time_limit_seconds / 60
                : ""
              : 10
          }
        />
        <Field
          id={`quiz-limit-${id}`}
          name="attempt_limit"
          label="Attempt limit (optional)"
          type="number"
          min={1}
          max={20}
          defaultValue={quiz ? (quiz.attempt_limit ?? "") : 3}
        />
        <Field
          id={`quiz-pass-${id}`}
          name="pass_score"
          label="Pass mark (%)"
          type="number"
          min={1}
          max={100}
          defaultValue={quiz?.pass_score ?? 70}
          required
        />
      </div>
      {kinds.map((kind, index) => {
        const question = quiz?.questions[index];
        const choice = kind === "multiple_choice" || kind === "multiple_select";
        const correct = question?.question_options
          .flatMap((option, j) => (option.is_correct ? [j + 1] : []))
          .join(", ");
        return (
          <fieldset className="staff-subgroup content-stack" key={index}>
            <legend>Question {index + 1}</legend>
            <Dropdown
              id={`kind-${id}-${index}`}
              label="Question type"
              value={kind}
              onChange={(event) =>
                setKinds(
                  kinds.map((value, i) =>
                    i === index ? (event.target.value as Kind) : value,
                  ),
                )
              }
            >
              {Object.entries(questionTypes).map(([value, label]) => (
                <option value={value} key={value}>
                  {label}
                </option>
              ))}
            </Dropdown>
            <Field
              id={`prompt-${id}-${index}`}
              name={`prompt-${index}`}
              label="Question prompt"
              defaultValue={question?.prompt}
              maxLength={1500}
              required
            />
            {choice && (
              <TextArea
                label="Answer options (one per line)"
                name={`options-${index}`}
                value={question?.question_options
                  .map((option) => option.body)
                  .join("\n")}
                required
              />
            )}
            {choice && (
              <Field
                id={`correct-${id}-${index}`}
                name={`correct-${index}`}
                label={
                  kind === "multiple_select"
                    ? "Correct option numbers (comma-separated)"
                    : "Correct option number"
                }
                defaultValue={
                  correct || (kind === "multiple_select" ? "1, 2" : "1")
                }
                required
              />
            )}
            {kind === "true_false" && (
              <Dropdown
                id={`truth-${id}-${index}`}
                name={`correct-${index}`}
                label="Correct answer"
                defaultValue={correct || "1"}
              >
                <option value="1">True</option>
                <option value="2">False</option>
              </Dropdown>
            )}
            {kind === "fill_blank" && (
              <TextArea
                label="Accepted answers (one per line)"
                name={`answers-${index}`}
                value={question?.accepted_answers?.join("\n")}
                required
              />
            )}
            {kind === "short_answer" && (
              <p className="ui-hint">An instructor grades this response.</p>
            )}
            <TextArea
              label="Explanation after submission (optional)"
              name={`explanation-${index}`}
              value={question?.explanation}
            />
          </fieldset>
        );
      })}
      <div className="staff-actions">
        <Button
          variant="secondary"
          disabled={busy || kinds.length >= 30}
          onClick={() => setKinds([...kinds, "multiple_choice"])}
        >
          Add question
        </Button>
        <Button
          variant="quiet"
          disabled={busy || kinds.length <= 1}
          onClick={() => setKinds(kinds.slice(0, -1))}
        >
          Remove last question
        </Button>
      </div>
      {quiz && (
        <Confirm>
          Replace the current quiz questions. Existing learner attempts lock the
          quiz.
        </Confirm>
      )}
    </StaffForm>
  );
}

export function AssignmentFields({
  lessonId,
  assignment,
  busy,
  save,
  skills,
  projects,
}: {
  lessonId: number;
  assignment?: AuthorAssignment;
  busy: boolean;
  save: Save;
  skills: Named[];
  projects: Named[];
}) {
  const id = assignment?.id ?? `new-${lessonId}`;
  const locked = assignment?.submissions_exists;
  const oldCriteria = assignment?.rubric?.rubric_criteria ?? [];
  const [count, setCount] = useState(oldCriteria.length);
  function submit(form: FormData) {
    save("assignment", {
      lesson_id: lessonId,
      assignment_id: assignment?.id,
      title: form.get("title"),
      kind: form.get("kind"),
      due_at: form.get("due_at"),
      instructions: form.get("instructions"),
      ...(locked
        ? {}
        : {
            approval_required: form.get("requires_approval") === "yes",
            code_language: form.get("language"),
            starter_code: form.get("starter_code"),
            project_id: numberOrNull(form.get("project")),
            skill_ids: form.getAll("skills").map(Number),
            rubric: Array.from({ length: count }, (_, index) => ({
              name: form.get(`criterion-${index}`),
              max_score: Number(form.get(`points-${index}`)),
            })),
          }),
    });
  }
  return (
    <StaffForm
      label={assignment ? "Save assessment" : "Add assessment"}
      disabled={busy}
      onSave={submit}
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
      {locked ? (
        <p className="ui-hint">
          Learners have started this assignment. Evaluation settings are fixed.
        </p>
      ) : (
        <>
          <label className="check-label">
            <input
              type="checkbox"
              name="requires_approval"
              value="yes"
              defaultChecked={Boolean(assignment?.approval_required ?? true)}
            />{" "}
            Require approval or grading for lesson completion
          </label>
          <Dropdown
            id={`assessment-project-${id}`}
            name="project"
            label="Linked project (optional)"
            defaultValue={assignment?.project_id ?? ""}
          >
            <option value="">No linked project</option>
            {projects.map((project) => (
              <option value={project.id} key={project.id}>
                {project.name}
              </option>
            ))}
          </Dropdown>
          <label className="ui-field">
            <span>Assessed skills</span>
            <select
              className="ui-input"
              name="skills"
              multiple
              size={4}
              defaultValue={
                assignment?.skills.map((skill) => String(skill.id)) ?? []
              }
            >
              {skills.map((skill) => (
                <option value={skill.id} key={skill.id}>
                  {skill.name}
                </option>
              ))}
            </select>
          </label>
          <Dropdown
            id={`assessment-language-${id}`}
            name="language"
            label="Coding exercise language (optional)"
            defaultValue={assignment?.code_language ?? ""}
          >
            <option value="">No coding exercise</option>
            {[
              "html",
              "css",
              "javascript",
              "typescript",
              "python",
              "php",
              "sql",
              "text",
            ].map((language) => (
              <option value={language} key={language}>
                {language}
              </option>
            ))}
          </Dropdown>
          <TextArea
            name="starter_code"
            label="Starter code (optional)"
            value={assignment?.starter_code}
          />
          <fieldset className="staff-subgroup content-stack">
            <legend>Scoring rubric</legend>
            {Array.from({ length: count }, (_, index) => (
              <div className="learning-form-fields" key={index}>
                <Field
                  id={`criterion-${id}-${index}`}
                  name={`criterion-${index}`}
                  label={`Criterion ${index + 1}`}
                  defaultValue={oldCriteria[index]?.name}
                  maxLength={180}
                  required
                />
                <Field
                  id={`points-${id}-${index}`}
                  name={`points-${index}`}
                  label="Maximum points"
                  type="number"
                  min={1}
                  max={100}
                  defaultValue={oldCriteria[index]?.max_score ?? 10}
                  required
                />
              </div>
            ))}
            <div className="staff-actions">
              <Button
                variant="secondary"
                disabled={count >= 12}
                onClick={() => setCount(count + 1)}
              >
                Add criterion
              </Button>
              {count > 0 && (
                <Button variant="quiet" onClick={() => setCount(count - 1)}>
                  Remove last criterion
                </Button>
              )}
            </div>
          </fieldset>
        </>
      )}
    </StaffForm>
  );
}
