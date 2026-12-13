"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState, type ReactNode } from "react";
import { Button } from "@/components/ui/controls";
import { Card } from "@/components/ui/data";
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
import { VideoPlayer } from "@/features/video/player";
import { OpportunityFacts } from "./library";
import {
  adminPage,
  api,
  audiences,
  categories,
  kinds,
  localDate,
  resources,
  type Entry,
  type Step,
} from "./model";

const groups = {
  content: "Guides and reels",
  opportunities: "Opportunities",
  roadmaps: "Roadmaps",
};
type Group = keyof typeof groups;
type Options = Partial<
  Record<keyof typeof resources | "video", { id: number; title: string }[]>
>;

function Field({
  name,
  label,
  value,
  type = "text",
  required = true,
}: {
  name: string;
  label: string;
  value?: string | number;
  type?: string;
  required?: boolean;
}) {
  return (
    <label className="ui-field">
      <span>{label}</span>
      <input
        className="ui-input"
        name={name}
        type={type}
        required={required}
        defaultValue={value}
        maxLength={500}
      />
    </label>
  );
}
function Area({
  name,
  label,
  value,
}: {
  name: string;
  label: string;
  value?: string;
}) {
  return (
    <label className="ui-field">
      <span>{label}</span>
      <textarea
        className="ui-input"
        name={name}
        required
        rows={4}
        defaultValue={value}
      />
    </label>
  );
}
function Choice({
  name,
  label,
  options,
  value,
  children,
  change,
}: {
  name: string;
  label: string;
  options?: Record<string, string>;
  value?: string | number;
  children?: ReactNode;
  change?: (value: string) => void;
}) {
  return (
    <label className="ui-field">
      <span>{label}</span>
      <select
        className="ui-input"
        name={name}
        defaultValue={value}
        onChange={change ? (event) => change(event.target.value) : undefined}
      >
        {children}
        {options &&
          Object.entries(options).map(([id, title]) => (
            <option key={id} value={id}>
              {title}
            </option>
          ))}
      </select>
    </label>
  );
}

function listingUrl(group: Group, id?: number) {
  return `${adminPage}?group=${group}${id ? `&id=${id}` : ""}`;
}

function List({ group }: { group: Group }) {
  const [page, setPage] = useState(1);
  const query = useStaffRead<{ entries: Page<Entry> }>(
    `${api}/${group}?page=${page}`,
  );
  return (
    <Card className="content-stack">
      <div>
        <Link
          className="ui-button ui-button--primary"
          href={`${listingUrl(group)}&new=1`}
        >
          Create entry
        </Link>
      </div>
      <Feedback error={query.error} />
      {query.loading && <p role="status">Loading entries…</p>}
      {query.data && !query.error && (
        <>
          {query.data.entries.data.length ? (
            <ul className="student-list">
              {query.data.entries.data.map((row) => (
                <li key={row.id}>
                  <Link className="text-link" href={listingUrl(group, row.id)}>
                    {row.title}
                  </Link>
                  <p className="ui-hint">
                    {row.status} · {audiences[row.audience ?? "all"]}
                    {row.publish_at && ` · ${dateTime(row.publish_at)}`}
                  </p>
                </li>
              ))}
            </ul>
          ) : (
            <p>No entries yet.</p>
          )}
          {query.data.entries.last_page > 1 && (
            <Pager page={query.data.entries} change={setPage} />
          )}
        </>
      )}
    </Card>
  );
}

function Editor({
  group,
  initial,
  reload,
}: {
  group: Group;
  initial?: Entry;
  reload?: () => void;
}) {
  const router = useRouter();
  const options = useStaffRead<Options>(`${api}/options`);
  const write = useStaffAction();
  const [steps, setSteps] = useState(
    () =>
      initial?.steps?.map((step) => ({ ...step, local: String(step.id) })) ??
      [],
  );
  const path = `${api}/${group}${initial ? `/${initial.id}` : ""}`;
  return (
    <Card className="content-stack">
      <h2>{initial ? "Edit draft" : "Create draft"}</h2>
      <StaffForm
        label="Save draft"
        disabled={write.busy}
        onSave={(fields) => {
          const data: Record<string, unknown> = Object.fromEntries(fields);
          if (group === "content") {
            data.video_asset_id = Number(fields.get("video_asset_id")) || null;
            data.position = Number(fields.get("position"));
          } else if (group === "opportunities") {
            data.verify_source = fields.has("verify_source");
            const deadline = fields.get("deadline");
            data.deadline = deadline
              ? new Date(String(deadline)).toISOString()
              : null;
          } else {
            data.steps = steps.map((step) => ({
              title: fields.get(`title-${step.local}`),
              instructions: fields.get(`instructions-${step.local}`),
              kind: step.kind,
              resource_id: Number(fields.get(`resource-${step.local}`)) || null,
            }));
            for (const step of steps)
              for (const prefix of [
                "title",
                "instructions",
                "kind",
                "resource",
              ])
                delete data[`${prefix}-${step.local}`];
          }
          void write.run<{ id: number }>(path, data, (result) => {
            if (!initial) router.push(listingUrl(group, result.id));
            reload?.();
          });
        }}
      >
        <Field name="title" label="Title" value={initial?.title} />
        <Choice
          name="audience"
          label="Audience"
          options={audiences}
          value={initial?.audience ?? "all"}
        />
        {group === "content" ? (
          <>
            <Choice
              name="category"
              label="Topic"
              options={categories}
              value={initial?.category ?? "resume"}
            />
            <Area
              name="body"
              label="Guide text or reel notes"
              value={initial?.body}
            />
            <p className="ui-hint">
              For a reel, choose a ready vertical video no longer than three
              minutes with captions. Upload and process assets in the existing
              video workflow.
            </p>
            <Choice
              name="video_asset_id"
              label="Reel asset"
              value={initial?.video_asset_id ?? ""}
            >
              <option value="">None (written guide)</option>
              {options.data?.video?.map((video) => (
                <option key={video.id} value={video.id}>
                  {video.title}
                </option>
              ))}
            </Choice>
            <div className="staff-grid">
              <Field
                name="collection"
                label="Reel collection"
                value={initial?.collection}
                required={false}
              />
              <Field
                name="position"
                label="Position in collection"
                value={initial?.position ?? 0}
                type="number"
              />
            </div>
          </>
        ) : (
          <Area
            name="description"
            label="Description"
            value={initial?.description}
          />
        )}
        {group === "opportunities" && (
          <>
            <Choice
              name="kind"
              label="Opportunity type"
              options={kinds}
              value={initial?.kind ?? "internship"}
            />
            <div className="staff-grid">
              <Field
                name="source_name"
                label="Official source name"
                value={initial?.source_name}
              />
              <Field
                name="source_url"
                label="Official source URL"
                type="url"
                value={initial?.source_url}
              />
              <Field
                name="location"
                label="Location or remote details"
                value={initial?.location}
                required={false}
              />
              <Field
                name="compensation"
                label="Compensation as listed at the source"
                value={initial?.compensation}
                required={false}
              />
              <Field
                name="deadline"
                label="Deadline (local time)"
                type="datetime-local"
                value={localDate(initial?.deadline)}
                required={false}
              />
            </div>
            <Area
              name="eligibility"
              label="Eligibility"
              value={initial?.eligibility}
            />
            <label className="check-label">
              <input type="checkbox" name="verify_source" /> I checked the
              official listing and its details.
            </label>
            {initial?.verified_at && (
              <p className="ui-hint">
                Previously reviewed {dateTime(initial.verified_at)}. Confirm the
                source again when saving.
              </p>
            )}
          </>
        )}
        {group === "roadmaps" && (
          <fieldset className="content-stack">
            <legend>Ordered roadmap steps</legend>
            {steps.map((step, index) => (
              <div
                className="learning-disclosure content-stack"
                key={step.local}
              >
                <h3>Step {index + 1}</h3>
                <Field
                  name={`title-${step.local}`}
                  label="Step title"
                  value={step.title}
                />
                <Area
                  name={`instructions-${step.local}`}
                  label="What to do and what evidence to keep"
                  value={step.instructions}
                />
                <Choice
                  name={`kind-${step.local}`}
                  label="Resource type"
                  value={step.kind}
                  options={resources}
                  change={(value) => {
                    setSteps((rows) =>
                      rows.map((row) =>
                        row.local === step.local
                          ? {
                              ...row,
                              kind: value as Step["kind"],
                              resource_id: null,
                            }
                          : row,
                      ),
                    );
                  }}
                />
                {step.kind !== "milestone" && (
                  <Choice
                    key={step.kind}
                    name={`resource-${step.local}`}
                    label="Academy resource"
                    value={step.resource_id ?? ""}
                  >
                    <option value="">Link to the resource library</option>
                    {options.data?.[step.kind]?.map((row) => (
                      <option key={row.id} value={row.id}>
                        {row.title}
                      </option>
                    ))}
                  </Choice>
                )}
                <div>
                  <Button
                    type="button"
                    variant="quiet"
                    onClick={() =>
                      setSteps((rows) =>
                        rows.filter((row) => row.local !== step.local),
                      )
                    }
                  >
                    Remove step {index + 1}
                  </Button>
                </div>
              </div>
            ))}
            <div>
              <Button
                type="button"
                variant="secondary"
                disabled={steps.length >= 30}
                onClick={() =>
                  setSteps((rows) => [
                    ...rows,
                    {
                      id: 0,
                      title: "",
                      instructions: "",
                      kind: "milestone",
                      local: crypto.randomUUID(),
                    },
                  ])
                }
              >
                Add step
              </Button>
            </div>
          </fieldset>
        )}
      </StaffForm>
      <Feedback error={write.error || options.error} message={write.message} />
    </Card>
  );
}

function Preview({ entry, group }: { entry: Entry; group: Group }) {
  const [play, setPlay] = useState(false);
  return (
    <details className="learning-disclosure">
      <summary>Preview saved entry</summary>
      <div className="content-stack">
        <h3>{entry.title}</h3>
        <p className="whitespace-pre-wrap">{entry.body ?? entry.description}</p>
        {entry.video_asset_id && (
          <div className="career-reel">
            {play ? (
              <VideoPlayer
                path={`${api}/content/${entry.id}/playback`}
                label={entry.title}
              />
            ) : (
              <Button variant="secondary" onClick={() => setPlay(true)}>
                Load video preview
              </Button>
            )}
          </div>
        )}
        {group === "opportunities" && (
          <>
            <OpportunityFacts entry={entry} />
            <p>{entry.eligibility}</p>
            {entry.source_url && (
              <a
                className="text-link"
                href={entry.source_url}
                target="_blank"
                rel="noreferrer"
              >
                Check source
              </a>
            )}
          </>
        )}
        {entry.steps && (
          <ol className="student-list">
            {entry.steps.map((step) => (
              <li key={step.id}>
                <strong>
                  {step.title} · {resources[step.kind]}
                </strong>
                <p>{step.instructions}</p>
              </li>
            ))}
          </ol>
        )}
      </div>
    </details>
  );
}

function Record({ group, id }: { group: Group; id: number }) {
  const query = useStaffRead<Entry>(`${api}/${group}/${id}`);
  const write = useStaffAction();
  const entry = query.data;
  return (
    <div className="student-stack">
      <Link className="text-link" href={listingUrl(group)}>
        Back to {groups[group].toLowerCase()}
      </Link>
      <Feedback error={query.error} />
      {query.loading && !entry && <p role="status">Loading draft…</p>}
      {entry && !query.error && (
        <>
          {entry.status === "draft" && (
            <Editor initial={entry} group={group} reload={query.reload} />
          )}
          <Card className="content-stack">
            <h2>Publication</h2>
            <p>
              {entry.title} · {entry.status}
              {entry.publish_at && ` · ${dateTime(entry.publish_at)}`}
            </p>
            {!entry.ready && (
              <p className="ui-hint">
                This entry needs source verification, a ready captioned video,
                or valid roadmap steps before release.
              </p>
            )}
            <Preview entry={entry} group={group} />
            <StaffForm
              label="Apply publication change"
              disabled={write.busy || query.loading}
              onSave={(fields) => {
                const date = fields.get("publish_at");
                void write.run(
                  `${api}/${group}/${id}/status`,
                  {
                    action: fields.get("action"),
                    confirm: true,
                    publish_at:
                      fields.get("action") === "schedule" && date
                        ? new Date(String(date)).toISOString()
                        : null,
                  },
                  query.reload,
                );
              }}
            >
              <Choice name="action" label="Action">
                {["draft", "scheduled"].includes(entry.status ?? "") && (
                  <>
                    <option value="publish">Publish now</option>
                    <option value="schedule">Schedule publication</option>
                  </>
                )}
                {entry.status !== "draft" && (
                  <option value="draft">Return to draft</option>
                )}
                {entry.status !== "archived" && (
                  <option value="archive">Archive</option>
                )}
              </Choice>
              <Field
                name="publish_at"
                label="Scheduled time (local time)"
                type="datetime-local"
                required={false}
              />
              <Confirm>Confirm this publication change.</Confirm>
            </StaffForm>
            <Feedback error={write.error} message={write.message} />
          </Card>
        </>
      )}
    </div>
  );
}

export function CareerStudioAdmin() {
  const params = useSearchParams();
  const requested = params.get("group");
  const group: Group =
    requested && Object.hasOwn(groups, requested)
      ? (requested as Group)
      : "content";
  const id = Number(params.get("id"));
  return (
    <div className="student-stack">
      <h1 className="page-title">Career content studio</h1>
      <nav className="staff-actions" aria-label="Career content studio">
        {Object.entries(groups).map(([key, title]) => (
          <Link
            key={key}
            className={`ui-button ${key === group ? "ui-button--primary" : "ui-button--secondary"}`}
            aria-current={key === group ? "page" : undefined}
            href={listingUrl(key as Group)}
          >
            {title}
          </Link>
        ))}
      </nav>
      {Number.isSafeInteger(id) && id > 0 ? (
        <Record key={`${group}:${id}`} group={group} id={id} />
      ) : params.get("new") ? (
        <Editor key={group} group={group} />
      ) : (
        <List key={group} group={group} />
      )}
    </div>
  );
}
