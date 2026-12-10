"use client";

import { useRef, useState } from "react";
import { Button } from "@/components/ui/controls";
import { Card } from "@/components/ui/data";
import {
  Confirm,
  Feedback,
  StaffForm,
  useStaffAction,
  useStaffRead,
} from "@/features/admin/shared";
import { staffDownload } from "@/features/marketing/services/public-api";
import { dateTime } from "@/features/student/data";
import { localDate, utcDate } from "./editor";
import {
  endpoint,
  label,
  money,
  type Detail,
  type Task,
  type Workspace,
} from "./types";

const lanes = ["todo", "in_progress", "review", "revision", "approved"];

function TaskDetails({
  project,
  data,
  task,
  reload,
}: {
  project: Detail;
  data: Workspace;
  task: Task;
  reload: () => void;
}) {
  const action = useStaffAction();
  const uploadKey = useRef("");
  const taskApi = `${endpoint}/${project.id}/tasks/${task.id}`;
  const managerApi = `${endpoint}/${project.id}/manage`;
  const me = data.members.find(
    (member) =>
      member.project_team_id === task.project_team_id &&
      member.user_id === data.viewer_id,
  );
  const assigned = data.members.find(
    (member) => member.id === task.assignee_id,
  );
  const work = data.deliverables.filter(
    (row) => row.project_task_id === task.id,
  );
  const approved = work.find((row) => row.status === "approved");
  const pending = work.find((row) => row.status === "submitted");
  const active = project.status !== "completed";
  const canWork = me && (!task.assignee_id || me.id === task.assignee_id);
  const milestone = project.milestones.find(
    (row) => row.id === task.project_milestone_id,
  );
  const payment = data.payments.find(
    (row) =>
      row.payee_id === assigned?.user_id &&
      row.project_milestone_id === milestone?.id,
  );
  return (
    <Card className="content-stack">
      <h3>{task.title}</h3>
      <p className="ui-hint">
        {label(task.status)} · {assigned?.name ?? "Unassigned"}
        {task.due_at && ` · Due ${dateTime(task.due_at)}`}
      </p>
      {task.description && (
        <p className="whitespace-pre-wrap">{task.description}</p>
      )}
      {milestone && <p>Milestone · {milestone.title}</p>}
      {task.repository_url && (
        <a
          className="text-link"
          href={task.repository_url}
          target="_blank"
          rel="noreferrer"
        >
          Open GitHub repository
        </a>
      )}
      {active &&
        (data.manage || canWork) &&
        ["todo", "in_progress"].includes(task.status) && (
          <div>
            <Button
              variant="secondary"
              disabled={action.busy}
              onClick={() =>
                void action.run(
                  `${taskApi}/move`,
                  { status: task.status === "todo" ? "in_progress" : "todo" },
                  reload,
                )
              }
            >
              {task.status === "todo" ? "Start task" : "Move to To do"}
            </Button>
          </div>
        )}
      {active && data.manage && task.status === "todo" && (
        <details className="learning-disclosure">
          <summary>Edit or reassign task</summary>
          <TaskForm project={project} data={data} reload={reload} task={task} />
        </details>
      )}
      {active &&
        canWork &&
        ["todo", "in_progress", "revision"].includes(task.status) && (
          <details className="learning-disclosure">
            <summary>Submit deliverable</summary>
            <StaffForm
              label="Send for review"
              disabled={action.busy}
              onSave={(fields) => {
                uploadKey.current ||= crypto.randomUUID();
                fields.set("operation_key", uploadKey.current);
                if (
                  !fields
                    .getAll("files[]")
                    .some((value) => value instanceof File && value.size)
                )
                  fields.delete("files[]");
                void action.run(`${taskApi}/submit`, fields, () => {
                  uploadKey.current = "";
                  reload();
                });
              }}
            >
              <label className="ui-field">
                <span>Work summary</span>
                <textarea
                  className="ui-input"
                  name="body"
                  rows={4}
                  maxLength={5000}
                />
              </label>
              <label className="ui-field">
                <span>Work or GitHub URL</span>
                <input
                  className="ui-input"
                  name="submission_url"
                  type="url"
                  placeholder="https://"
                  maxLength={500}
                />
              </label>
              <label className="ui-field">
                <span>Attachments (up to 3, 5 MB each)</span>
                <input
                  className="ui-input"
                  name="files[]"
                  type="file"
                  multiple
                  accept=".pdf,.txt,.png,.jpg,.jpeg,.webp"
                />
              </label>
            </StaffForm>
          </details>
        )}
      {work.length > 0 && (
        <section className="content-stack">
          <h4>Submitted work and feedback</h4>
          <ul className="student-list">
            {work.map((row) => (
              <li key={row.id}>
                <strong>{label(row.status)}</strong>
                <p className="ui-hint">
                  {dateTime(row.created_at)}
                  {row.portfolio_item_id
                    ? " · Private portfolio evidence added"
                    : ""}
                </p>
                {row.body && <p className="whitespace-pre-wrap">{row.body}</p>}
                {row.submission_url && (
                  <a
                    href={row.submission_url}
                    className="text-link"
                    target="_blank"
                    rel="noreferrer"
                  >
                    Open work sample
                  </a>
                )}
                {row.attachments.map((file) => (
                  <div key={file.id}>
                    <a
                      className="text-link"
                      href={staffDownload(
                        `${endpoint}/${project.id}/files/${file.id}`,
                      )}
                    >
                      {file.name}
                    </a>
                  </div>
                ))}
                {row.review && (
                  <p>
                    Feedback · {row.review.feedback}
                    {row.review.score !== null && ` · ${row.review.score}/100`}
                  </p>
                )}
              </li>
            ))}
          </ul>
        </section>
      )}
      {data.manage && pending && (
        <details className="learning-disclosure" open>
          <summary>Review submitted work</summary>
          <StaffForm
            label="Save review"
            disabled={action.busy}
            onSave={(fields) =>
              void action.run(
                `${taskApi}/review`,
                {
                  deliverable_id: pending.id,
                  decision: fields.get("decision"),
                  feedback: fields.get("feedback"),
                },
                reload,
              )
            }
          >
            <label className="ui-field">
              <span>Review decision</span>
              <select className="ui-input" name="decision">
                <option value="revision">Request revision</option>
                <option value="approved">Approve deliverable</option>
              </select>
            </label>
            <label className="ui-field">
              <span>Feedback</span>
              <textarea
                className="ui-input"
                name="feedback"
                rows={4}
                required
                maxLength={4000}
              />
            </label>
          </StaffForm>
        </details>
      )}
      {milestone &&
        project.currency &&
        milestone.amount_minor > 0 &&
        (data.manage || me?.id === task.assignee_id) && (
          <section className="content-stack">
            <h4>Milestone compensation</h4>
            <p>
              {money(project.currency, milestone.amount_minor)} ·{" "}
              {payment
                ? `Paid externally · ${dateTime(payment.created_at)}`
                : task.status === "approved"
                  ? "Approved · awaiting external payment"
                  : "Awaiting deliverable approval"}
            </p>
            {payment && (
              <p className="ui-hint">Payment reference {payment.reference}</p>
            )}
            {data.manage && task.status === "approved" && !payment && (
              <details className="learning-disclosure">
                <summary>Record external payment</summary>
                <StaffForm
                  label="Record payment"
                  disabled={action.busy}
                  onSave={(fields) =>
                    void action.run(
                      `${managerApi}/pay`,
                      {
                        task_id: task.id,
                        reference: fields.get("reference"),
                        confirm: true,
                      },
                      reload,
                    )
                  }
                >
                  <label className="ui-field">
                    <span>External transaction reference</span>
                    <input
                      name="reference"
                      className="ui-input"
                      maxLength={140}
                      required
                    />
                  </label>
                  <Confirm>
                    I confirm the stated amount was paid outside F5 Academy.
                  </Confirm>
                </StaffForm>
              </details>
            )}
          </section>
        )}
      {data.manage && approved && !approved.portfolio_item_id && (
        <details className="learning-disclosure">
          <summary>Add private portfolio evidence</summary>
          <StaffForm
            label="Add portfolio evidence"
            disabled={action.busy}
            onSave={(fields) =>
              void action.run(
                `${managerApi}/portfolio`,
                {
                  deliverable_id: approved.id,
                  summary: fields.get("summary"),
                  permission_reference: fields.get("permission_reference"),
                  confirm: true,
                },
                reload,
              )
            }
          >
            <label className="ui-field">
              <span>Approved portfolio summary</span>
              <textarea
                name="summary"
                className="ui-input"
                rows={3}
                required
                maxLength={1500}
              />
            </label>
            <label className="ui-field">
              <span>Client or rights-holder permission reference</span>
              <input
                name="permission_reference"
                className="ui-input"
                required
                maxLength={160}
              />
            </label>
            <Confirm>
              I have permission to share this summary with the participant’s
              private portfolio.
            </Confirm>
          </StaffForm>
        </details>
      )}
      <details className="learning-disclosure">
        <summary>Task comments</summary>
        <ul className="student-list">
          {data.comments
            .filter((row) => row.project_task_id === task.id)
            .map((row) => (
              <li key={row.id}>
                <strong>{row.name}</strong>
                <p className="whitespace-pre-wrap">{row.body}</p>
                <p className="ui-hint">{dateTime(row.created_at)}</p>
              </li>
            ))}
        </ul>
        {active && (
          <StaffForm
            label="Post comment"
            disabled={action.busy}
            onSave={(fields) =>
              void action.run(
                `${taskApi}/comment`,
                { body: fields.get("body") },
                reload,
              )
            }
          >
            <label className="ui-field">
              <span>Comment</span>
              <textarea
                name="body"
                className="ui-input"
                required
                maxLength={3000}
                rows={3}
              />
            </label>
          </StaffForm>
        )}
      </details>
      <Feedback error={action.error} message={action.message} />
    </Card>
  );
}

function TaskForm({
  project,
  data,
  reload,
  task,
}: {
  project: Detail;
  data: Workspace;
  reload: () => void;
  task?: Task;
}) {
  const action = useStaffAction();
  const [team, setTeam] = useState(
    task?.project_team_id ?? data.teams[0]?.id ?? 0,
  );
  return (
    <>
      <StaffForm
        label={task ? "Save task" : "Create task"}
        disabled={action.busy}
        onSave={(fields) =>
          void action.run(
            `${endpoint}/${project.id}/manage/task`,
            {
              task_id: task?.id ?? null,
              title: fields.get("title"),
              description: fields.get("description"),
              project_team_id: team,
              assignee_id: Number(fields.get("assignee_id")) || null,
              project_milestone_id:
                Number(fields.get("project_milestone_id")) || null,
              due_at: utcDate(fields.get("due_at")),
              repository_url: fields.get("repository_url") || null,
            },
            reload,
          )
        }
      >
        <div className="staff-grid">
          <label className="ui-field">
            <span>Task title</span>
            <input
              name="title"
              className="ui-input"
              required
              maxLength={160}
              defaultValue={task?.title}
            />
          </label>
          <label className="ui-field">
            <span>Team</span>
            <select
              className="ui-input"
              value={team}
              onChange={(event) => setTeam(Number(event.target.value))}
            >
              {data.teams.map((row) => (
                <option key={row.id} value={row.id}>
                  {row.name}
                </option>
              ))}
            </select>
          </label>
          <label className="ui-field">
            <span>Assignee</span>
            <select
              key={team}
              className="ui-input"
              name="assignee_id"
              defaultValue={
                team === task?.project_team_id ? (task?.assignee_id ?? "") : ""
              }
            >
              <option value="">Unassigned</option>
              {data.members
                .filter((row) => row.project_team_id === team)
                .map((row) => (
                  <option key={row.id} value={row.id}>
                    {row.name}
                  </option>
                ))}
            </select>
          </label>
          <label className="ui-field">
            <span>Milestone</span>
            <select
              className="ui-input"
              name="project_milestone_id"
              defaultValue={task?.project_milestone_id ?? ""}
            >
              <option value="">No milestone</option>
              {project.milestones.map((row) => (
                <option key={row.id} value={row.id}>
                  {row.title}
                </option>
              ))}
            </select>
          </label>
          <label className="ui-field">
            <span>Task deadline (optional)</span>
            <input
              className="ui-input"
              type="datetime-local"
              name="due_at"
              defaultValue={task?.due_at ? localDate(task.due_at) : ""}
            />
          </label>
          <label className="ui-field">
            <span>GitHub repository (optional)</span>
            <input
              className="ui-input"
              type="url"
              name="repository_url"
              defaultValue={task?.repository_url ?? ""}
            />
          </label>
        </div>
        <label className="ui-field">
          <span>Task instructions</span>
          <textarea
            name="description"
            className="ui-input"
            rows={3}
            required
            maxLength={5000}
            defaultValue={task?.description ?? ""}
          />
        </label>
      </StaffForm>
      <Feedback error={action.error} message={action.message} />
    </>
  );
}

function Management({
  project,
  data,
  reload,
}: {
  project: Detail;
  data: Workspace;
  reload: () => void;
}) {
  const action = useStaffAction();
  const path = `${endpoint}/${project.id}/manage`;
  return (
    <div className="staff-grid">
      <Card className="content-stack">
        <h3>Applications and selection</h3>
        {data.applications.length ? (
          <ul className="student-list">
            {data.applications.map((row) => (
              <li key={row.id} className="content-stack">
                <strong>
                  {row.name} · {label(row.status)}
                </strong>
                <p className="whitespace-pre-wrap">{row.cover_note}</p>
                {row.portfolio_url && (
                  <a
                    className="text-link"
                    href={row.portfolio_url}
                    target="_blank"
                    rel="noreferrer"
                  >
                    Open portfolio sample
                  </a>
                )}
                {row.skill_match.length > 0 && (
                  <p className="ui-hint">
                    {row.skill_match
                      .map((skill) => `${skill.name} (${skill.level})`)
                      .join(" · ")}
                  </p>
                )}
                {["submitted", "reviewing"].includes(row.status) &&
                  project.status !== "completed" && (
                    <StaffForm
                      label="Save application decision"
                      disabled={action.busy}
                      onSave={(fields) =>
                        void action.run(
                          `${path}/application`,
                          {
                            application_id: row.id,
                            decision: fields.get("decision"),
                            team_id: Number(fields.get("team_id")) || null,
                          },
                          reload,
                        )
                      }
                    >
                      <label className="ui-field">
                        <span>Decision</span>
                        <select name="decision" className="ui-input">
                          <option value="reviewing">Under review</option>
                          <option value="rejected">Decline</option>
                          <option value="selected">Select applicant</option>
                        </select>
                      </label>
                      <label className="ui-field">
                        <span>Team for selected applicant</span>
                        <select name="team_id" className="ui-input">
                          <option value="">Choose team</option>
                          {data.teams.map((team) => (
                            <option key={team.id} value={team.id}>
                              {team.name}
                            </option>
                          ))}
                        </select>
                      </label>
                    </StaffForm>
                  )}
              </li>
            ))}
          </ul>
        ) : (
          <p>No applications yet.</p>
        )}
      </Card>
      <div className="content-stack">
        {project.status !== "completed" && (
          <Card className="content-stack">
            <h3>Team and task setup</h3>
            <StaffForm
              label="Create team"
              disabled={action.busy}
              onSave={(fields) =>
                void action.run(
                  `${path}/team`,
                  { name: fields.get("name") },
                  reload,
                )
              }
            >
              <label className="ui-field">
                <span>Team name</span>
                <input
                  className="ui-input"
                  name="name"
                  maxLength={120}
                  required
                />
              </label>
            </StaffForm>
            {data.teams.length > 0 && (
              <details className="learning-disclosure">
                <summary>Add a task</summary>
                <TaskForm project={project} data={data} reload={reload} />
              </details>
            )}
            <details className="learning-disclosure">
              <summary>Project status</summary>
              {project.applications_open && (
                <StaffForm
                  label="Close applications"
                  disabled={action.busy}
                  onSave={() =>
                    void action.run(
                      `${path}/close-applications`,
                      { confirm: true },
                      reload,
                    )
                  }
                >
                  <Confirm>Stop accepting new applicants.</Confirm>
                </StaffForm>
              )}
              <StaffForm
                label="Mark project complete"
                disabled={action.busy}
                onSave={() =>
                  void action.run(`${path}/complete`, { confirm: true }, reload)
                }
              >
                <Confirm>
                  I confirm all required work has been approved.
                </Confirm>
              </StaffForm>
            </details>
          </Card>
        )}
        <Feedback error={action.error} message={action.message} />
      </div>
    </div>
  );
}

function Records({
  project,
  data,
  reload,
}: {
  project: Detail;
  data: Workspace;
  reload: () => void;
}) {
  const action = useStaffAction();
  return (
    <div className="staff-grid">
      <Card className="content-stack">
        <h3>Compensation records</h3>
        {!project.currency ? (
          <p>This is an unpaid opportunity.</p>
        ) : (
          <ul className="student-list">
            {project.milestones
              .filter((row) => row.amount_minor > 0)
              .map((row) => {
                const tasks = data.tasks.filter(
                  (task) => task.project_milestone_id === row.id,
                );
                const visible = data.manage
                  ? tasks
                  : tasks.filter((task) =>
                      data.members.some(
                        (member) =>
                          member.id === task.assignee_id &&
                          member.user_id === data.viewer_id,
                      ),
                    );
                return (
                  <li key={row.id}>
                    <strong>
                      {row.title} ·{" "}
                      {money(project.currency ?? "USD", row.amount_minor)} per
                      participant
                    </strong>
                    {visible.length ? (
                      <ul className="student-list">
                        {visible.map((task) => {
                          const member = data.members.find(
                            (entry) => entry.id === task.assignee_id,
                          );
                          const paid = data.payments.find(
                            (entry) =>
                              entry.payee_id === member?.user_id &&
                              entry.project_milestone_id === row.id,
                          );
                          return (
                            <li key={task.id}>
                              {member?.name ?? "Unassigned"} ·{" "}
                              {paid
                                ? `Paid externally · ${paid.reference}`
                                : task.status === "approved"
                                  ? "Approved · awaiting payment"
                                  : "Awaiting approval"}
                            </li>
                          );
                        })}
                      </ul>
                    ) : (
                      <p className="ui-hint">
                        No task assigned for this milestone.
                      </p>
                    )}
                  </li>
                );
              })}
          </ul>
        )}
      </Card>
      <Card className="content-stack">
        <h3>Disputes</h3>
        {data.disputes.length ? (
          <ul className="student-list">
            {data.disputes.map((row) => (
              <li key={row.id} className="content-stack">
                <strong>
                  {label(row.status)} ·{" "}
                  {data.members.find(
                    (member) => member.user_id === row.opened_by_id,
                  )?.name ?? "Participant"}
                </strong>
                <p>{row.reason}</p>
                {row.resolution && <p>Resolution · {row.resolution}</p>}
                {data.manage && row.status === "open" && (
                  <StaffForm
                    label="Resolve dispute"
                    disabled={action.busy}
                    onSave={(fields) =>
                      void action.run(
                        `${endpoint}/${project.id}/manage/resolve-dispute`,
                        {
                          dispute_id: row.id,
                          resolution: fields.get("resolution"),
                          confirm: true,
                        },
                        reload,
                      )
                    }
                  >
                    <label className="ui-field">
                      <span>Resolution</span>
                      <textarea
                        className="ui-input"
                        name="resolution"
                        required
                        maxLength={4000}
                        rows={3}
                      />
                    </label>
                    <Confirm>I confirm this resolution.</Confirm>
                  </StaffForm>
                )}
              </li>
            ))}
          </ul>
        ) : (
          <p>No disputes recorded.</p>
        )}
        {!data.manage &&
          !data.disputes.some((row) => row.status === "open") && (
            <StaffForm
              label="Open dispute"
              disabled={action.busy}
              onSave={(fields) =>
                void action.run(
                  `${endpoint}/${project.id}/disputes`,
                  { reason: fields.get("reason") },
                  reload,
                )
              }
            >
              <label className="ui-field">
                <span>Issue with project work or payment</span>
                <textarea
                  className="ui-input"
                  name="reason"
                  rows={4}
                  minLength={10}
                  maxLength={4000}
                  required
                />
              </label>
            </StaffForm>
          )}
        <Feedback error={action.error} message={action.message} />
      </Card>
    </div>
  );
}

export function ProjectWorkspace({
  project,
  reloadProject,
}: {
  project: Detail;
  reloadProject: () => void;
}) {
  const query = useStaffRead<Workspace>(`${endpoint}/${project.id}/workspace`);
  const [view, setView] = useState("board");
  const [selected, setSelected] = useState<number>();
  if (project.status === "draft") return null;
  const data = query.data;
  const task = data?.tasks.find((item) => item.id === selected);
  const reload = () => {
    query.reload();
    reloadProject();
  };

  return (
    <section className="student-stack">
      <h2 className="student-section-title">Project workspace</h2>
      <Feedback error={query.error} />
      {query.loading && !data && <p role="status">Loading workspace…</p>}
      {data && !query.error && (
        <>
          <div
            className="staff-actions"
            role="group"
            aria-label="Workspace view"
          >
            <Button
              variant={view === "board" ? "primary" : "secondary"}
              aria-pressed={view === "board"}
              onClick={() => setView("board")}
            >
              Task board
            </Button>
            {data.manage && (
              <Button
                variant={view === "manage" ? "primary" : "secondary"}
                aria-pressed={view === "manage"}
                onClick={() => setView("manage")}
              >
                Applications and setup
              </Button>
            )}
            <Button
              variant={view === "records" ? "primary" : "secondary"}
              aria-pressed={view === "records"}
              onClick={() => setView("records")}
            >
              Payments and disputes
            </Button>
          </div>
          {view === "board" && (
            <>
              {data.teams.length > 0 && (
                <Card className="content-stack">
                  <h3>Teams</h3>
                  <ul className="student-list">
                    {data.teams.map((team) => (
                      <li key={team.id}>
                        <strong>{team.name}</strong>
                        <p className="ui-hint">
                          {data.members
                            .filter((row) => row.project_team_id === team.id)
                            .map((row) => row.name)
                            .join(", ") || "No members selected yet."}
                        </p>
                      </li>
                    ))}
                  </ul>
                </Card>
              )}
              {data.tasks.length ? (
                <div className="project-board">
                  {lanes.map((lane) => (
                    <section
                      className="project-column content-stack"
                      key={lane}
                    >
                      <h3>{label(lane)}</h3>
                      {data.tasks
                        .filter((row) => row.status === lane)
                        .map((row) => (
                          <Button
                            key={row.id}
                            variant={
                              task?.id === row.id ? "primary" : "secondary"
                            }
                            aria-pressed={task?.id === row.id}
                            onClick={() => setSelected(row.id)}
                          >
                            {row.title}
                          </Button>
                        ))}
                    </section>
                  ))}
                </div>
              ) : (
                <p>No tasks yet.</p>
              )}
              {task && (
                <TaskDetails
                  key={task.id}
                  project={project}
                  data={data}
                  task={task}
                  reload={reload}
                />
              )}
            </>
          )}
          {view === "manage" && data.manage && (
            <Management project={project} data={data} reload={reload} />
          )}
          {view === "records" && (
            <Records project={project} data={data} reload={reload} />
          )}
        </>
      )}
    </section>
  );
}
