"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { ArrowRight, BriefcaseBusiness } from "lucide-react";
import { Card, State } from "@/components/ui/data";
import {
  Confirm,
  Feedback,
  Pager,
  StaffForm,
  useStaffAction,
  useStaffRead,
  type Page,
} from "@/features/admin/shared";
import { dateTime } from "@/features/student/data";
import { StudentPanel } from "@/features/student/panels";
import { ProjectWorkspace } from "./workspace";
import { DraftForm } from "./editor";
import {
  categories,
  endpoint,
  label,
  money,
  type Detail,
  type Project,
  type Skill,
} from "./types";

const learnerPage = "/student/projects/";
const managerPage = "/project-manager/";

type ProjectsPage = {
  projects: Page<Project>;
  skills: Skill[];
  has_legacy_projects?: boolean;
};
type MyProjects = {
  applications: Page<{
    id: number;
    status: string;
    project_id: number;
    title: string;
    created_at: string;
  }>;
  portfolio: {
    id: number;
    title: string;
    description: string;
    visibility: string;
  }[];
};

function Listing({ manager }: { manager: boolean }) {
  const [filters, setFilters] = useState("");
  const [page, setPage] = useState(1);
  const query = useStaffRead<ProjectsPage>(
    `${endpoint}/${manager ? "manage" : "marketplace"}?page=${page}${filters}`,
  );
  const projects = query.data?.projects;
  return (
    <div className="student-stack">
      <header className="content-stack">
        <div className="staff-actions">
          <BriefcaseBusiness size={21} aria-hidden />
          <h1 className="page-title">
            {manager ? "Manage projects" : "Project Hub"}
          </h1>
        </div>
        <p className="ui-hint">
          {manager
            ? "Manage opportunities, participants and project work."
            : "Find practical work that matches your skills and availability."}
        </p>
        <div className="staff-actions">
          <Link
            className="ui-button ui-button--secondary"
            href={manager ? `${managerPage}?new=1` : `${learnerPage}?view=mine`}
          >
            {manager ? "Create project" : "My applications and portfolio"}
          </Link>
          {!manager && query.data?.has_legacy_projects && (
            <Link className="text-link" href={`${learnerPage}?view=previous`}>
              Previously published projects
            </Link>
          )}
        </div>
      </header>
      {!manager && (
        <Card className="content-stack">
          <StaffForm
            label="Search projects"
            onSave={(fields) => {
              const values = new URLSearchParams();
              for (const [key, value] of fields)
                if (typeof value === "string" && value.trim())
                  values.set(key, value.trim());
              setFilters(values.size ? `&${values}` : "");
              setPage(1);
            }}
          >
            <div className="project-filters">
              <label className="ui-field">
                <span>Search</span>
                <input
                  className="ui-input"
                  name="q"
                  placeholder="Project title or keyword"
                  maxLength={120}
                />
              </label>
              <label className="ui-field">
                <span>Category</span>
                <select className="ui-input" name="category">
                  <option value="">All categories</option>
                  {Object.entries(categories).map(([key, name]) => (
                    <option value={key} key={key}>
                      {name}
                    </option>
                  ))}
                </select>
              </label>
              <label className="ui-field">
                <span>Compensation</span>
                <select className="ui-input" name="compensation">
                  <option value="">Paid and unpaid</option>
                  <option value="paid">Paid</option>
                  <option value="unpaid">Unpaid</option>
                </select>
              </label>
              <label className="ui-field">
                <span>Skill</span>
                <select className="ui-input" name="skill">
                  <option value="">All skills</option>
                  {query.data?.skills.map((skill) => (
                    <option value={skill.id} key={skill.id}>
                      {skill.name}
                    </option>
                  ))}
                </select>
              </label>
            </div>
          </StaffForm>
        </Card>
      )}
      <Feedback error={query.error} />
      {query.loading && <p role="status">Loading projects…</p>}
      {projects && !query.error && (
        <>
          {projects.data.length ? (
            <ul className="project-list">
              {projects.data.map((project) => (
                <li key={project.id} className="project-list-row">
                  <div className="content-stack">
                    <div className="staff-actions">
                      <span className="project-tag">
                        {categories[project.category]}
                      </span>
                      <span
                        className="project-tag"
                        data-paid={Boolean(project.currency)}
                      >
                        {project.currency ? "Paid" : "Unpaid"}
                      </span>
                      {manager && (
                        <span className="ui-hint">{label(project.status)}</span>
                      )}
                    </div>
                    <h2>
                      <Link
                        className="text-link"
                        href={`${manager ? managerPage : learnerPage}?project=${project.id}`}
                      >
                        {project.title}
                      </Link>
                    </h2>
                    <p className="project-excerpt">{project.description}</p>
                    {!manager && (
                      <p className="ui-hint">
                        {project.eligible
                          ? "Meets required skills"
                          : "Requires additional verified skills"}{" "}
                        · {project.verified} verified · {project.assessed}{" "}
                        assessed
                      </p>
                    )}
                  </div>
                  <div className="content-stack">
                    <strong>
                      {project.currency
                        ? `${money(project.currency, Number(project.amount_minor))} per participant`
                        : "Unpaid opportunity"}
                    </strong>
                    <span className="ui-hint">
                      Applications close{" "}
                      {dateTime(project.applications_close_at)}
                    </span>
                    <Link
                      className="inline-cta"
                      href={`${manager ? managerPage : learnerPage}?project=${project.id}`}
                    >
                      View project <ArrowRight aria-hidden size={16} />
                    </Link>
                  </div>
                </li>
              ))}
            </ul>
          ) : (
            <State
              title={manager ? "No projects yet" : "No matching opportunities"}
            >
              {manager
                ? "Create a draft to start planning."
                : "Try a different skill, category or search term."}
            </State>
          )}
          {projects.last_page > 1 && <Pager page={projects} change={setPage} />}
        </>
      )}
    </div>
  );
}

function Mine() {
  const [page, setPage] = useState(1);
  const query = useStaffRead<MyProjects>(`${endpoint}/mine?page=${page}`);
  return (
    <div className="student-stack">
      <Link className="text-link" href={learnerPage}>
        Back to marketplace
      </Link>
      <h1 className="page-title">My projects</h1>
      <Feedback error={query.error} />
      {query.loading && <p role="status">Loading your projects…</p>}
      {query.data && !query.error && (
        <div className="staff-grid">
          <Card className="content-stack">
            <h2>Applications</h2>
            {query.data.applications.data.length ? (
              <ul className="student-list">
                {query.data.applications.data.map((row) => (
                  <li key={row.id}>
                    <Link
                      className="text-link"
                      href={`${learnerPage}?project=${row.project_id}`}
                    >
                      {row.title}
                    </Link>
                    <p className="ui-hint">
                      {label(row.status)} · {dateTime(row.created_at)}
                    </p>
                  </li>
                ))}
              </ul>
            ) : (
              <p>No project applications yet.</p>
            )}
            {query.data.applications.last_page > 1 && (
              <Pager page={query.data.applications} change={setPage} />
            )}
          </Card>
          <Card className="content-stack">
            <h2>Portfolio evidence</h2>
            {query.data.portfolio.length ? (
              <ul className="student-list">
                {query.data.portfolio.map((row) => (
                  <li key={row.id}>
                    <strong>{row.title}</strong>
                    <p>{row.description}</p>
                    <p className="ui-hint">Private portfolio</p>
                  </li>
                ))}
              </ul>
            ) : (
              <p>
                Approved project summaries appear here after the manager records
                permission.
              </p>
            )}
          </Card>
        </div>
      )}
    </div>
  );
}

function Overview({ data, reload }: { data: Detail; reload: () => void }) {
  const action = useStaffAction();
  const amount = data.milestones.reduce(
    (sum, row) => sum + Number(row.amount_minor),
    0,
  );
  return (
    <>
      <div className="staff-grid">
        <Card className="content-stack">
          <h2>Requirements</h2>
          <p className="whitespace-pre-wrap">{data.requirements}</p>
          <h3>Skills</h3>
          {data.matches.length ? (
            <ul className="student-list">
              {data.matches.map((skill) => (
                <li key={skill.id}>
                  <strong>{skill.name}</strong>
                  <p className="ui-hint">
                    {skill.required
                      ? "Verified skill required"
                      : "Helpful skill"}
                    {!data.manage &&
                      ` · ${skill.level === "missing" ? "No applicable evidence yet" : label(skill.level)}`}
                  </p>
                </li>
              ))}
            </ul>
          ) : (
            <p>No specific skill requirements.</p>
          )}
          {data.repository_url && (
            <a
              href={data.repository_url}
              className="text-link"
              target="_blank"
              rel="noreferrer"
            >
              View GitHub repository
            </a>
          )}
        </Card>
        <Card className="content-stack">
          <h2>Terms and milestones</h2>
          <dl className="project-facts">
            <div>
              <dt>Applications close</dt>
              <dd>{dateTime(data.applications_close_at)}</dd>
            </div>
            <div>
              <dt>Project deadline</dt>
              <dd>{dateTime(data.due_at)}</dd>
            </div>
            <div>
              <dt>Agreed opportunity value</dt>
              <dd>
                {data.currency
                  ? `${money(data.currency, amount)} per selected participant`
                  : "Unpaid"}
              </dd>
            </div>
          </dl>
          <p className="whitespace-pre-wrap">{data.terms}</p>
          <ol className="student-list">
            {data.milestones.map((milestone) => (
              <li key={milestone.id}>
                <strong>{milestone.title}</strong>
                <p>{milestone.criteria}</p>
                <p className="ui-hint">
                  Due {dateTime(milestone.due_at)}
                  {data.currency && milestone.amount_minor > 0
                    ? ` · ${money(data.currency, milestone.amount_minor)} after approval`
                    : ""}
                </p>
              </li>
            ))}
          </ol>
        </Card>
      </div>
      {!data.manage && (
        <Card className="content-stack">
          <h2>Application</h2>
          {data.application ? (
            <p>Status · {label(data.application.status)}</p>
          ) : data.can_apply ? (
            <StaffForm
              label="Submit application"
              disabled={action.busy}
              onSave={(fields) =>
                void action.run(
                  `${endpoint}/${data.id}/apply`,
                  {
                    cover_note: fields.get("cover_note"),
                    portfolio_url: fields.get("portfolio_url") || null,
                    accept_terms: true,
                  },
                  reload,
                )
              }
            >
              <label className="ui-field">
                <span>Why are you interested?</span>
                <textarea
                  className="ui-input"
                  name="cover_note"
                  rows={5}
                  maxLength={3000}
                  required
                />
              </label>
              <label className="ui-field">
                <span>Portfolio or work sample URL (optional)</span>
                <input
                  className="ui-input"
                  name="portfolio_url"
                  type="url"
                  placeholder="https://"
                  maxLength={500}
                />
              </label>
              <Confirm>
                I agree to the project terms and milestone approval
                requirements.
              </Confirm>
            </StaffForm>
          ) : (
            <p>
              {data.applications_open
                ? "You don’t yet meet the verified-skill requirements."
                : "Applications are closed."}
            </p>
          )}
          <Feedback error={action.error} message={action.message} />
        </Card>
      )}
    </>
  );
}

function ProjectDetail({ id, manager }: { id: number; manager: boolean }) {
  const query = useStaffRead<Detail>(`${endpoint}/${id}`);
  const data = query.data;
  return (
    <div className="student-stack">
      <Link className="text-link" href={manager ? managerPage : learnerPage}>
        {manager ? "Back to managed projects" : "Back to marketplace"}
      </Link>
      <Feedback error={query.error} />
      {query.loading && !data && <p role="status">Loading project…</p>}
      {data && !query.error && (
        <>
          <header className="content-stack">
            <div className="staff-actions">
              <span className="project-tag">{categories[data.category]}</span>
              <span className="project-tag" data-paid={Boolean(data.currency)}>
                {data.currency ? "Paid" : "Unpaid"}
              </span>
              <span className="ui-hint">{label(data.status)}</span>
            </div>
            <h1 className="page-title">{data.title}</h1>
            <p className="whitespace-pre-wrap">{data.description}</p>
          </header>
          {data.manage && data.status === "draft" ? (
            <DraftForm initial={data} reload={query.reload} />
          ) : (
            <Overview data={data} reload={query.reload} />
          )}
          {data.has_workspace && (
            <ProjectWorkspace
              key={id}
              project={data}
              reloadProject={query.reload}
            />
          )}
        </>
      )}
    </div>
  );
}

export function ProjectHub({ manager = false }: { manager?: boolean }) {
  const params = useSearchParams();
  const project = Number(params.get("project"));
  if (Number.isSafeInteger(project) && project > 0)
    return <ProjectDetail key={project} id={project} manager={manager} />;
  if (manager && params.get("new"))
    return (
      <div className="student-stack">
        <Link className="text-link" href={managerPage}>
          Back to managed projects
        </Link>
        <h1 className="page-title">Create a project</h1>
        <DraftForm />
      </div>
    );
  if (!manager && params.get("view") === "mine") return <Mine />;
  if (!manager && params.get("view") === "previous")
    return (
      <div className="student-stack">
        <Link className="text-link" href={learnerPage}>
          Back to marketplace
        </Link>
        <StudentPanel panel="projects" legacy />
      </div>
    );
  return <Listing manager={manager} />;
}
