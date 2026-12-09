"use client";

import { useState, type FormEvent } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import { Card } from "@/components/ui/data";
import {
  Feedback,
  Pager,
  TextArea,
  useStaffAction,
  useStaffRead,
  type Page,
} from "@/features/admin/shared";
import {
  SubmissionContent,
  statusLabel,
  type Criterion,
  type Submission,
} from "./assignment";
import type { Named } from "./author";

type Queue = {
  id: number;
  title: string;
  status: string;
  attempt_number: number;
  course_title: string;
  student_name: string;
  submitted_at: string;
};
type AssignmentReview = {
  submission: Submission;
  title: string;
  student_name: string;
  instructions: string;
  rubric: Criterion[];
  skills: Named[];
};
type QuizReview = {
  id: number;
  title: string;
  revision: number;
  score: number | null;
  answers: {
    id: number;
    prompt: string;
    explanation: string | null;
    response: string | null;
    is_correct: boolean | number | null;
    feedback: string | null;
  }[];
};

function AssignmentDetail({
  id,
  changed,
}: {
  id: number;
  changed: () => void;
}) {
  const path = `/reviews/assignments/${id}`;
  const detail = useStaffRead<AssignmentReview>(path);
  const operation = useStaffAction();
  const [decision, setDecision] = useState("grade");
  const entry = detail.data?.submission;
  const pending =
    entry &&
    ["submitted", "pending", "pending_review", "under_review"].includes(
      entry.status,
    );
  const finalize = decision !== "revise";

  function send(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!entry || !detail.data) return;
    const form = new FormData(event.currentTarget);
    const scores = finalize
      ? detail.data.rubric.map((criterion) => ({
          criterion_id: criterion.id,
          points: Number(form.get(`points-${criterion.id}`)),
          comment: form.get(`comment-${criterion.id}`),
        }))
      : [];
    void operation.run(
      path,
      {
        action: decision,
        revision: entry.revision,
        feedback: form.get("feedback"),
        scores,
        score: form.get("score") ? Number(form.get("score")) : null,
        verify_skills: finalize ? form.getAll("verify").map(Number) : [],
      },
      () => {
        detail.reload();
        changed();
      },
    );
  }

  return (
    <div className="content-stack">
      {detail.loading && <p role="status">Loading submission…</p>}
      <Feedback
        error={detail.error || operation.error}
        message={operation.message}
      />
      {detail.data && entry && (
        <>
          <h3>
            {detail.data.student_name} · {detail.data.title}
          </h3>
          <details className="learning-disclosure">
            <summary>Assignment instructions</summary>
            <p className="student-player-text">{detail.data.instructions}</p>
          </details>
          <SubmissionContent entry={entry} path={`${path}/files`} />
          {pending && (
            <>
              {entry.status !== "under_review" && (
                <div>
                  <Button
                    variant="secondary"
                    disabled={operation.busy}
                    onClick={() =>
                      void operation.run(
                        path,
                        {
                          action: "review",
                          revision: entry.revision,
                        },
                        () => {
                          detail.reload();
                          changed();
                        },
                      )
                    }
                  >
                    Mark under review
                  </Button>
                </div>
              )}
              <form className="content-stack" onSubmit={send}>
                <Dropdown
                  id={`review-decision-${id}`}
                  label="Review decision"
                  value={decision}
                  onChange={(event) => setDecision(event.target.value)}
                >
                  <option value="grade">Grade submission</option>
                  <option value="approve">Approve submission</option>
                  <option value="revise">Request revision</option>
                </Dropdown>
                {finalize &&
                  detail.data.rubric.map((criterion) => (
                    <fieldset
                      className="learning-question content-stack"
                      key={criterion.id}
                    >
                      <legend>{criterion.name}</legend>
                      <Field
                        id={`review-points-${criterion.id}`}
                        name={`points-${criterion.id}`}
                        label={`Points out of ${criterion.max_score}`}
                        type="number"
                        min={0}
                        max={criterion.max_score}
                        step={0.01}
                        required
                      />
                      <TextArea
                        name={`comment-${criterion.id}`}
                        label="Criterion comment (optional)"
                      />
                    </fieldset>
                  ))}
                {finalize && !detail.data.rubric.length && (
                  <Field
                    id={`review-score-${id}`}
                    name="score"
                    label="Overall score out of 100"
                    type="number"
                    min={0}
                    max={100}
                    step={0.01}
                    required={decision === "grade"}
                  />
                )}
                <TextArea
                  label="Feedback to the student"
                  name="feedback"
                  required
                />
                {finalize && detail.data.skills.length > 0 && (
                  <fieldset className="learning-question content-stack">
                    <legend>Verify demonstrated skills</legend>
                    {detail.data.skills.map((skill) => (
                      <label className="check-label" key={skill.id}>
                        <input type="checkbox" name="verify" value={skill.id} />{" "}
                        {skill.name}
                      </label>
                    ))}
                  </fieldset>
                )}
                <div>
                  <Button disabled={operation.busy} type="submit">
                    {decision === "revise"
                      ? "Send revision request"
                      : "Publish evaluation"}
                  </Button>
                </div>
              </form>
            </>
          )}
        </>
      )}
    </div>
  );
}

function QuizDetail({ id, changed }: { id: number; changed: () => void }) {
  const path = `/reviews/quizzes/${id}`;
  const detail = useStaffRead<QuizReview>(path);
  const operation = useStaffAction();
  const quiz = detail.data;
  const pending =
    quiz?.answers.filter((item) => item.is_correct === null) ?? [];
  function send(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!quiz) return;
    const form = new FormData(event.currentTarget);
    void operation.run(
      path,
      {
        revision: quiz.revision,
        answers: pending.map((answer) => ({
          id: answer.id,
          correct: form.get(`decision-${answer.id}`) === "correct",
          feedback: form.get(`feedback-${answer.id}`),
        })),
      },
      () => {
        detail.reload();
        changed();
      },
    );
  }
  return (
    <div className="content-stack">
      {detail.loading && <p role="status">Loading short answers…</p>}
      <Feedback
        error={detail.error || operation.error}
        message={operation.message}
      />
      {quiz && (
        <form className="content-stack" onSubmit={send}>
          <h3>{quiz.title}</h3>
          {quiz.score !== null && <p>Final score {quiz.score}%</p>}
          {quiz.answers.map((answer) => (
            <fieldset
              className="learning-question content-stack"
              key={answer.id}
            >
              <legend>{answer.prompt}</legend>
              <p className="student-player-text">{answer.response}</p>
              {answer.explanation && (
                <p className="ui-hint">
                  Author guidance · {answer.explanation}
                </p>
              )}
              {answer.is_correct === null ? (
                <>
                  <Dropdown
                    id={`decision-${answer.id}`}
                    name={`decision-${answer.id}`}
                    label="Grading decision"
                    defaultValue=""
                    required
                  >
                    <option value="">Choose a decision</option>
                    <option value="correct">Correct</option>
                    <option value="incorrect">Incorrect</option>
                  </Dropdown>
                  <TextArea
                    name={`feedback-${answer.id}`}
                    label="Answer feedback"
                    required
                  />
                </>
              ) : (
                <p>
                  {answer.is_correct ? "Correct" : "Incorrect"}
                  {answer.feedback && ` · ${answer.feedback}`}
                </p>
              )}
            </fieldset>
          ))}
          {pending.length > 0 && (
            <div>
              <Button type="submit" disabled={operation.busy}>
                Publish quiz grade
              </Button>
            </div>
          )}
        </form>
      )}
    </div>
  );
}

export function ReviewDashboard() {
  const [kind, setKind] = useState("assignments");
  const [state, setState] = useState("pending");
  const [page, setPage] = useState(1);
  return (
    <div className="content-stack">
      <h1 className="page-title">Assessment reviews</h1>
      <div className="learning-form-fields">
        <Dropdown
          id="review-kind"
          label="Assessment type"
          value={kind}
          onChange={(event) => {
            setKind(event.target.value);
            setPage(1);
          }}
        >
          <option value="assignments">Assignments</option>
          <option value="quizzes">Quiz short answers</option>
        </Dropdown>
        <Dropdown
          id="review-state"
          label="Show"
          value={state}
          onChange={(event) => {
            setState(event.target.value);
            setPage(1);
          }}
        >
          <option value="pending">Awaiting a decision</option>
          <option value="all">All submissions</option>
        </Dropdown>
      </div>
      <ReviewList
        key={`${kind}-${state}-${page}`}
        kind={kind}
        state={state}
        page={page}
        changePage={setPage}
      />
    </div>
  );
}

function ReviewList({
  kind,
  state,
  page,
  changePage,
}: {
  kind: string;
  state: string;
  page: number;
  changePage: (value: number) => void;
}) {
  const [selected, setSelected] = useState<Queue>();
  const list = useStaffRead<Page<Queue>>(
    `/reviews?kind=${kind}&state=${state}&page=${page}`,
  );
  return (
    <div className="content-stack">
      <div>
        <Button variant="secondary" onClick={list.reload}>
          Refresh queue
        </Button>
      </div>
      <Feedback error={list.error} />
      {list.loading && <p role="status">Loading review queue…</p>}
      {!list.loading && list.data?.data.length === 0 && (
        <p>This review queue is empty.</p>
      )}
      {list.data?.data.map((entry) => (
        <Card className="staff-actions review-row" key={entry.id}>
          <div>
            <h3>{entry.title}</h3>
            <p className="ui-hint">
              {entry.student_name} · {entry.course_title} · Attempt{" "}
              {entry.attempt_number}
            </p>
          </div>
          <span>{statusLabel(entry.status)}</span>
          <Button variant="secondary" onClick={() => setSelected(entry)}>
            Open review
          </Button>
        </Card>
      ))}
      {list.data && <Pager page={list.data} change={changePage} />}
      {selected && (
        <Card className="content-stack" key={`${kind}-${selected.id}`}>
          <div className="staff-actions">
            <h2>Review {selected.title}</h2>
            <Button variant="quiet" onClick={() => setSelected(undefined)}>
              Close review
            </Button>
          </div>
          {kind === "quizzes" ? (
            <QuizDetail id={selected.id} changed={list.reload} />
          ) : (
            <AssignmentDetail id={selected.id} changed={list.reload} />
          )}
        </Card>
      )}
    </div>
  );
}

export function ProjectSkillTags() {
  const projects = useStaffRead<
    { id: number; title: string; skill_ids: number[] }[]
  >("/admin/project-skill-tags");
  const skills = useStaffRead<Named[]>("/admin/project-skill-tags/options");
  const action = useStaffAction();
  const [id, setId] = useState(0);
  const project = projects.data?.find((item) => item.id === id);
  return (
    <Card className="content-stack">
      <h1 className="page-title">Project skills</h1>
      <Feedback
        error={projects.error || skills.error || action.error}
        message={action.message}
      />
      <Dropdown
        id="tag-project"
        label="Project"
        value={id}
        onChange={(event) => setId(Number(event.target.value))}
      >
        <option value={0}>Choose a project</option>
        {projects.data?.map((item) => (
          <option value={item.id} key={item.id}>
            {item.title}
          </option>
        ))}
      </Dropdown>
      {project && skills.data && (
        <form
          className="content-stack"
          key={project.id}
          onSubmit={(event) => {
            event.preventDefault();
            void action.run(
              `/admin/project-skill-tags/${project.id}`,
              {
                skill_ids: new FormData(event.currentTarget)
                  .getAll("skill_ids")
                  .map(Number),
              },
              projects.reload,
            );
          }}
        >
          <label className="ui-field">
            <span>Project skills</span>
            <select
              className="ui-input"
              name="skill_ids"
              multiple
              size={7}
              defaultValue={project.skill_ids.map(String)}
            >
              {skills.data.map((skill) => (
                <option value={skill.id} key={skill.id}>
                  {skill.name}
                </option>
              ))}
            </select>
          </label>
          <div>
            <Button disabled={action.busy} type="submit">
              Save project skills
            </Button>
          </div>
        </form>
      )}
    </Card>
  );
}
