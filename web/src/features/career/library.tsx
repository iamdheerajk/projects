"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { ArrowRight, BookOpen, Bookmark, Play, Share2 } from "lucide-react";
import { Button } from "@/components/ui/controls";
import { Card, ProgressBar, State } from "@/components/ui/data";
import { StaffForm } from "@/features/admin/shared";
import {
  dateTime,
  failure,
  QueryState,
  StudentPager,
  useStudent,
  useStudentMutation,
  type Page,
} from "@/features/student/data";
import { VideoPlayer } from "@/features/video/player";
import {
  categories,
  kinds,
  resources,
  studentPage,
  views,
  type Entry,
  type View,
} from "./model";

type Results = {
  entries: Page<Entry>;
  collections: string[];
  starter_guides: [keyof typeof categories, string, string][];
};

function viewUrl(view: View, id?: number) {
  return `${studentPage}?view=${view}${id ? `&id=${id}` : ""}`;
}

export function OpportunityFacts({ entry }: { entry: Entry }) {
  return (
    <dl className="project-facts">
      {entry.source_name && (
        <div>
          <dt>Source reviewed</dt>
          <dd>
            {entry.source_name}
            {entry.verified_at && ` · ${dateTime(entry.verified_at)}`}
          </dd>
        </div>
      )}
      {entry.location && (
        <div>
          <dt>Location</dt>
          <dd>{entry.location}</dd>
        </div>
      )}
      {entry.deadline && (
        <div>
          <dt>Deadline</dt>
          <dd>{dateTime(entry.deadline)}</dd>
        </div>
      )}
      {entry.compensation && (
        <div>
          <dt>Compensation</dt>
          <dd>{entry.compensation}</dd>
        </div>
      )}
    </dl>
  );
}

function Listing({ view }: { view: View }) {
  const [page, setPage] = useState(1);
  const [filters, setFilters] = useState("");
  const query = useStudent<Results>(
    `career/${view}`,
    `?page=${page}${filters}`,
  );
  const rows = query.data?.entries;
  const grouped = new Map<string, Entry[]>();
  for (const entry of rows?.data ?? []) {
    const group =
      view === "reels" ? entry.collection || "More reels" : views[view];
    const pending = grouped.get(group) ?? [];
    pending.push(entry);
    grouped.set(group, pending);
  }

  return (
    <div className="student-stack">
      <Card className="content-stack">
        <StaffForm
          label="Apply filters"
          onSave={(values) => {
            const params = new URLSearchParams();
            for (const [key, value] of values)
              if (String(value).trim()) params.set(key, String(value).trim());
            setPage(1);
            setFilters(params.size ? `&${params}` : "");
          }}
        >
          <div className="project-filters">
            <label className="ui-field">
              <span>Search</span>
              <input
                className="ui-input"
                name="q"
                maxLength={120}
                placeholder={`Search ${views[view].toLowerCase()}`}
              />
            </label>
            {(view === "guides" || view === "reels") && (
              <label className="ui-field">
                <span>Topic</span>
                <select className="ui-input" name="category">
                  <option value="">All topics</option>
                  {Object.entries(categories).map(([key, title]) => (
                    <option key={key} value={key}>
                      {title}
                    </option>
                  ))}
                </select>
              </label>
            )}
            {view === "reels" && (
              <label className="ui-field">
                <span>Collection</span>
                <select className="ui-input" name="collection">
                  <option value="">All collections</option>
                  {query.data?.collections.map((value) => (
                    <option key={value}>{value}</option>
                  ))}
                </select>
              </label>
            )}
            {view === "opportunities" && (
              <label className="ui-field">
                <span>Opportunity type</span>
                <select className="ui-input" name="kind">
                  <option value="">All types</option>
                  {Object.entries(kinds).map(([key, title]) => (
                    <option key={key} value={key}>
                      {title}
                    </option>
                  ))}
                </select>
              </label>
            )}
          </div>
          {view !== "roadmaps" && (
            <label className="check-label">
              <input type="checkbox" name="saved" value="1" /> Show saved only
            </label>
          )}
        </StaffForm>
      </Card>
      {view === "opportunities" && (
        <p className="ui-hint">
          Review eligibility and current details at the original source before
          applying.{" "}
          <Link href="/student/projects/" className="text-link">
            Browse Academy projects
          </Link>
        </p>
      )}
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {query.data && !query.error && (
        <>
          {query.data.starter_guides.length > 0 && (
            <section className="content-stack">
              <h2 className="student-section-title">Career essentials</h2>
              {query.data.starter_guides.map(([category, title, body]) => (
                <details className="learning-disclosure" key={category}>
                  <summary>
                    {title}
                    <span>{categories[category]}</span>
                  </summary>
                  <p className="whitespace-pre-wrap">{body}</p>
                </details>
              ))}
            </section>
          )}
          {[...grouped].map(([name, entries]) => (
            <section className="content-stack" key={name}>
              <h2 className="student-section-title">{name}</h2>
              <ul className="project-list">
                {entries.map((entry) => (
                  <li key={entry.id} className="project-list-row">
                    <div className="content-stack">
                      {entry.category && (
                        <span className="project-tag self-start">
                          {categories[entry.category]}
                        </span>
                      )}
                      {entry.kind && (
                        <span className="project-tag self-start">
                          {kinds[entry.kind]}
                        </span>
                      )}
                      <h3>
                        <Link
                          className="text-link"
                          href={viewUrl(view, entry.id)}
                        >
                          {entry.title}
                        </Link>
                      </h3>
                      <p className="project-excerpt">
                        {entry.body ?? entry.description}
                      </p>
                    </div>
                    <div className="content-stack">
                      {Boolean(entry.bookmarked) && (
                        <p className="ui-hint">Saved</p>
                      )}
                      {entry.deadline && (
                        <p className="ui-hint">
                          Closes {dateTime(entry.deadline)}
                        </p>
                      )}
                      {entry.source_name && (
                        <p className="ui-hint">{entry.source_name}</p>
                      )}
                      <Link
                        className="inline-cta"
                        href={viewUrl(view, entry.id)}
                      >
                        {view === "reels" ? "Watch reel" : "Open details"}
                        {view === "reels" ? (
                          <Play size={15} aria-hidden />
                        ) : (
                          <ArrowRight size={16} aria-hidden />
                        )}
                      </Link>
                    </div>
                  </li>
                ))}
              </ul>
            </section>
          ))}
          {grouped.size === 0 && !query.data.starter_guides.length && (
            <State title="No matching entries">
              Try another filter or check again when more resources are
              published.
            </State>
          )}
          {rows && <StudentPager page={rows} change={setPage} />}
        </>
      )}
    </div>
  );
}

function Detail({ view, id }: { view: View; id: number }) {
  const query = useStudent<Entry>(`career/${view}/${id}`);
  const action = useStudentMutation<{ saved?: boolean; done?: boolean }>();
  const [playing, setPlaying] = useState(false);
  const [shared, setShared] = useState("");
  const row = query.data;
  const steps = row?.steps ?? [];
  const done = steps.filter((step) => step.done).length;

  async function share() {
    const url = new URL(viewUrl(view, id), window.location.origin).href;
    try {
      if (navigator.share) {
        await navigator.share({ title: row?.title, url });
      } else {
        await navigator.clipboard.writeText(url);
        setShared("Career Studio link copied.");
      }
    } catch (error) {
      if (!(error instanceof DOMException && error.name === "AbortError"))
        setShared("Copy the page address to share this entry.");
    }
  }

  return (
    <div className="student-stack">
      <Link className="text-link" href={viewUrl(view)}>
        Back to {views[view].toLowerCase()}
      </Link>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {row && !query.error && (
        <Card className="content-stack">
          <div className="staff-actions">
            {row.category && (
              <span className="project-tag">{categories[row.category]}</span>
            )}
            {row.kind && <span className="project-tag">{kinds[row.kind]}</span>}
            {row.collection && (
              <span className="ui-hint">{row.collection}</span>
            )}
          </div>
          <h2 className="student-section-title">{row.title}</h2>
          {view === "reels" && (
            <div className="career-reel content-stack">
              {!playing ? (
                <Button onClick={() => setPlaying(true)}>
                  <Play size={17} aria-hidden /> Load reel{" "}
                  {row.duration_seconds ? `· ${row.duration_seconds} sec` : ""}
                </Button>
              ) : (
                <VideoPlayer
                  path={`/student/career/reels/${id}/playback`}
                  label={row.title}
                />
              )}
            </div>
          )}
          <p className="whitespace-pre-wrap">{row.body ?? row.description}</p>
          {view === "opportunities" && (
            <section className="content-stack">
              <OpportunityFacts entry={row} />
              <h3>Eligibility</h3>
              <p className="whitespace-pre-wrap">{row.eligibility}</p>
              {row.source_url && (
                <a
                  className="inline-cta"
                  href={row.source_url}
                  rel="noreferrer"
                  target="_blank"
                >
                  Visit official source <ArrowRight size={16} aria-hidden />
                </a>
              )}
            </section>
          )}
          {view === "roadmaps" && steps.length > 0 && (
            <section className="content-stack">
              <ProgressBar
                value={Math.round((100 * done) / steps.length)}
                label={`${done} of ${steps.length} steps completed`}
              />
              <ol className="student-list">
                {steps.map((step) => (
                  <li className="content-stack" key={step.id}>
                    <strong>{step.title}</strong>
                    <p className="ui-hint">{resources[step.kind]}</p>
                    <p className="whitespace-pre-wrap">{step.instructions}</p>
                    <div className="staff-actions">
                      {step.href && (
                        <Link href={step.href} className="text-link">
                          Open resource
                        </Link>
                      )}
                      <Button
                        variant="secondary"
                        disabled={action.isPending}
                        onClick={() =>
                          action.mutate({
                            path: `career/roadmaps/${id}/steps/${step.id}`,
                            values: { done: !step.done },
                          })
                        }
                      >
                        {step.done ? "Mark incomplete" : "Mark complete"}
                      </Button>
                    </div>
                  </li>
                ))}
              </ol>
            </section>
          )}
          <div className="staff-actions">
            {view !== "roadmaps" && (
              <Button
                variant="secondary"
                aria-pressed={Boolean(row.bookmarked)}
                disabled={action.isPending}
                onClick={() =>
                  action.mutate({
                    path: `career/${view}/${id}/bookmark`,
                    values: { saved: !row.bookmarked },
                  })
                }
              >
                <Bookmark size={16} aria-hidden />{" "}
                {row.bookmarked ? "Remove bookmark" : "Bookmark"}
              </Button>
            )}
            <Button variant="secondary" onClick={() => void share()}>
              <Share2 size={16} aria-hidden /> Share
            </Button>
          </div>
          {shared && <p role="status">{shared}</p>}
          {action.error && (
            <p className="ui-field-error" role="alert">
              {failure(action.error)}
            </p>
          )}
        </Card>
      )}
    </div>
  );
}

export function CareerLibrary() {
  const params = useSearchParams();
  const requested = params.get("view");
  const view: View =
    requested && Object.hasOwn(views, requested)
      ? (requested as View)
      : "guides";
  const id = Number(params.get("id"));
  return (
    <div className="student-stack">
      <header className="content-stack">
        <h1 className="page-title">Career Studio</h1>
        <p className="ui-hint">
          Build career skills, find opportunities and follow a plan you can put
          into practice.
        </p>
        <nav className="staff-actions" aria-label="Career Studio">
          {Object.entries(views).map(([key, name]) => (
            <Link
              key={key}
              href={viewUrl(key as View)}
              aria-current={key === view ? "page" : undefined}
              className={`ui-button ${key === view ? "ui-button--primary" : "ui-button--secondary"}`}
            >
              {key === "guides" && <BookOpen size={16} aria-hidden />}
              {name}
            </Link>
          ))}
        </nav>
      </header>
      {Number.isSafeInteger(id) && id > 0 ? (
        <Detail key={`${view}:${id}`} view={view} id={id} />
      ) : (
        <Listing key={view} view={view} />
      )}
    </div>
  );
}
