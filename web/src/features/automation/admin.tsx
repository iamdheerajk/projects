"use client";

import { useState } from "react";
import { Button } from "@/components/ui/controls";
import { Card, DataTable } from "@/components/ui/data";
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
import { channelLabels, type Channel } from "./channels";

type Scenario = {
  key: string;
  event: string;
  enabled: boolean | number;
  segment: string;
  subject: string;
  body: string;
  channels: Channel[];
  whatsapp_template: string | null;
};
type Overview = {
  enabled: boolean;
  make_configured: boolean;
  scenarios: Scenario[];
};
type Log = {
  id: number;
  public_id: string;
  event_type?: string;
  scenario?: string;
  channel?: Channel;
  status?: string;
  attempts?: number;
  failure?: string | null;
  updated_at?: string;
  created_at?: string;
  processed_at?: string | null;
};

const segments = {
  students: "Verified students",
  enrolled: "Students with active course access",
  inactive: "Inactive students with course access",
  project_skills: "Students with matching verified project skills",
};

const base = "/admin/automation";

function ScenarioEditor({
  row,
  reload,
}: {
  row: Scenario;
  reload: () => void;
}) {
  const save = useStaffAction();
  const available =
    row.key === "project_opportunity"
      ? (["project_skills"] as const)
      : row.key === "mentor_escalation"
        ? (["students"] as const)
        : (["students", "enrolled", "inactive"] as const);
  return (
    <div className="content-stack">
      <p className="ui-hint">
        {row.event} · {row.enabled ? "Enabled" : "Paused"}
      </p>
      <StaffForm
        label="Save scenario"
        disabled={save.busy}
        onSave={(values) =>
          void save.run(
            `${base}/scenarios/${row.key}`,
            {
              enabled: values.has("enabled"),
              segment: values.get("segment"),
              channels: values.getAll("channels"),
              subject: values.get("subject"),
              body: values.get("body"),
              whatsapp_template: values.get("whatsapp_template") || null,
            },
            reload,
          )
        }
      >
        <label className="check-label">
          <input
            type="checkbox"
            name="enabled"
            defaultChecked={Boolean(row.enabled)}
          />{" "}
          Enable scenario
        </label>
        <label className="ui-field">
          <span>Audience</span>
          <select
            className="ui-input"
            name="segment"
            defaultValue={row.segment}
          >
            {available.map((value) => (
              <option key={value} value={value}>
                {row.key === "mentor_escalation"
                  ? "Eligible mentors"
                  : segments[value]}
              </option>
            ))}
          </select>
        </label>
        <fieldset className="content-stack">
          <legend>Channels</legend>
          <div className="staff-actions">
            {Object.entries(channelLabels).map(([channel, label]) => (
              <label key={channel} className="check-label">
                <input
                  type="checkbox"
                  name="channels"
                  value={channel}
                  defaultChecked={row.channels.includes(channel as Channel)}
                />{" "}
                {label}
              </label>
            ))}
          </div>
        </fieldset>
        <label className="ui-field">
          <span>Subject</span>
          <input
            name="subject"
            className="ui-input"
            maxLength={150}
            defaultValue={row.subject}
            required
          />
        </label>
        <label className="ui-field">
          <span>Message</span>
          <textarea
            name="body"
            className="ui-input"
            rows={4}
            maxLength={2500}
            defaultValue={row.body}
            required
          />
        </label>
        <label className="ui-field">
          <span>Approved WhatsApp template name</span>
          <input
            name="whatsapp_template"
            className="ui-input"
            maxLength={80}
            defaultValue={row.whatsapp_template ?? ""}
          />
        </label>
      </StaffForm>
      <Feedback error={save.error} message={save.message} />
    </div>
  );
}

function Logs() {
  const [view, setView] = useState("events");
  const [page, setPage] = useState(1);
  const [retryId, setRetryId] = useState<number>();
  const logs = useStaffRead<Page<Log>>(
    `${base}/logs?view=${view}&page=${page}`,
  );
  const retry = useStaffAction();
  return (
    <Card className="content-stack">
      <h2>Events and delivery</h2>
      <div className="staff-actions">
        <label className="ui-field">
          <span>Show</span>
          <select
            className="ui-input"
            value={view}
            onChange={(event) => {
              setView(event.target.value);
              setPage(1);
              setRetryId(undefined);
            }}
          >
            <option value="events">Event log</option>
            <option value="delivery">Delivery status</option>
            <option value="failed">Failed deliveries</option>
          </select>
        </label>
        <Button variant="secondary" onClick={logs.reload}>
          Refresh log
        </Button>
      </div>
      <Feedback error={logs.error || retry.error} message={retry.message} />
      {logs.loading ? (
        <p role="status">Loading log…</p>
      ) : (
        !logs.error &&
        logs.data && (
          <>
            {logs.data.data.length ? (
              <DataTable
                caption="Automation records"
                columns={
                  view === "events"
                    ? ["Event", "Status", "Recorded"]
                    : ["Scenario", "Channel", "Status", "Attempts", "Action"]
                }
                rows={logs.data.data.map((row) => ({
                  id: row.public_id,
                  cells:
                    view === "events"
                      ? [
                          row.event_type,
                          row.processed_at ? "Processed" : "Pending",
                          dateTime(row.created_at ?? ""),
                        ]
                      : [
                          row.scenario,
                          row.channel && channelLabels[row.channel],
                          row.failure
                            ? `${row.status} · ${row.failure.replaceAll("_", " ")}`
                            : row.status,
                          row.attempts ?? 0,
                          row.status === "failed" &&
                          row.failure !== "provider_outcome_unknown" ? (
                            retryId === row.id ? (
                              <StaffForm
                                label="Queue retry"
                                disabled={retry.busy}
                                onSave={() =>
                                  void retry.run(
                                    `${base}/deliveries/${row.id}/retry`,
                                    { confirm: true },
                                    () => {
                                      setRetryId(undefined);
                                      logs.reload();
                                    },
                                  )
                                }
                              >
                                <Confirm>Confirm retry</Confirm>
                              </StaffForm>
                            ) : (
                              <Button
                                type="button"
                                variant="secondary"
                                onClick={() => setRetryId(row.id)}
                              >
                                Retry
                              </Button>
                            )
                          ) : (
                            "—"
                          ),
                        ],
                }))}
              />
            ) : (
              <p className="ui-hint">No records in this view.</p>
            )}
            <Pager page={logs.data} change={setPage} />
          </>
        )
      )}
    </Card>
  );
}

function Campaigns() {
  const [segment, setSegment] = useState<keyof typeof segments>("students");
  const [channel, setChannel] = useState<Channel>("in_app");
  const [project, setProject] = useState("");
  const [estimate, setEstimate] = useState<number>();
  const [error, setError] = useState("");
  const [estimating, setEstimating] = useState(false);
  const [operation, setOperation] = useState<string>();
  const campaign = useStaffAction();
  const publish = useStaffAction();
  return (
    <div className="staff-grid">
      <Card className="content-stack">
        <h2>Marketing audiences</h2>
        <StaffForm
          label="Count opted-in students"
          disabled={estimating}
          onSave={async () => {
            setEstimating(true);
            setError("");
            setEstimate(undefined);
            try {
              const { staffRead } =
                await import("@/features/marketing/services/public-api");
              const query = new URLSearchParams({ segment, channel });
              if (segment === "project_skills")
                query.set("project_id", project);
              setEstimate(
                (
                  await staffRead<{ marketing_opt_ins: number }>(
                    `${base}/audience?${query}`,
                  )
                ).marketing_opt_ins,
              );
            } catch {
              setError("Couldn’t calculate the audience.");
            } finally {
              setEstimating(false);
            }
          }}
        >
          <label className="ui-field">
            <span>Segment</span>
            <select
              className="ui-input"
              value={segment}
              onChange={(event) => {
                setEstimate(undefined);
                setSegment(event.target.value as keyof typeof segments);
              }}
            >
              {Object.entries(segments).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </select>
          </label>
          {segment === "project_skills" && (
            <label className="ui-field">
              <span>Project ID</span>
              <input
                className="ui-input"
                type="number"
                min={1}
                required
                value={project}
                onChange={(event) => {
                  setEstimate(undefined);
                  setProject(event.target.value);
                }}
              />
            </label>
          )}
          <label className="ui-field">
            <span>Channel</span>
            <select
              className="ui-input"
              value={channel}
              onChange={(event) => {
                setEstimate(undefined);
                setChannel(event.target.value as Channel);
              }}
            >
              {Object.entries(channelLabels).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </select>
          </label>
        </StaffForm>
        <Feedback error={error} />
        {estimate !== undefined && (
          <p role="status">
            {estimate} students opted in for this segment and channel.
          </p>
        )}
        <h3>Queue campaign</h3>
        <p className="ui-hint">
          Delivery uses the saved Marketing scenario, including its message,
          audience and channels.
        </p>
        <StaffForm
          label="Queue campaign"
          disabled={campaign.busy}
          onSave={(values) => {
            const key = operation ?? crypto.randomUUID();
            setOperation(key);
            void campaign.run(
              `${base}/campaigns`,
              { title: values.get("title"), operation_key: key, confirm: true },
              () => setOperation(undefined),
            );
          }}
        >
          <label className="ui-field">
            <span>Campaign name</span>
            <input className="ui-input" name="title" maxLength={150} required />
          </label>
          <Confirm>
            I confirm this campaign can be sent to opted-in students.
          </Confirm>
        </StaffForm>
        <Feedback error={campaign.error} message={campaign.message} />
      </Card>
      <Card className="content-stack">
        <h2>Project and career actions</h2>
        <StaffForm
          label="Apply action"
          disabled={publish.busy}
          onSave={(values) =>
            void publish.run(`${base}/publication`, {
              action: values.get("action"),
              id: Number(values.get("id")),
              confirm: true,
            })
          }
        >
          <label className="ui-field">
            <span>Action</span>
            <select className="ui-input" name="action">
              <option value="publish_project">Publish project</option>
              <option value="select_project_applicant">
                Select project application
              </option>
              <option value="complete_project">Mark project complete</option>
              <option value="publish_career_content">
                Publish career content
              </option>
              <option value="publish_internship">Publish internship</option>
            </select>
          </label>
          <label className="ui-field">
            <span>Existing record ID</span>
            <input
              className="ui-input"
              type="number"
              name="id"
              min={1}
              required
            />
          </label>
          <Confirm>Confirm this status change.</Confirm>
        </StaffForm>
        <Feedback error={publish.error} message={publish.message} />
      </Card>
    </div>
  );
}

export function AutomationCenter() {
  const api = useStaffRead<Overview>(base);
  const save = useStaffAction();
  const [selected, setSelected] = useState("inactivity");
  const scenario = api.data?.scenarios.find((row) => row.key === selected);
  return (
    <div className="student-stack">
      <h1 className="page-title">Automation center</h1>
      <Feedback error={api.error || save.error} message={save.message} />
      {api.data && !api.error && (
        <>
          <Card className="content-stack">
            <h2>Delivery controls</h2>
            <p>
              {api.data.enabled
                ? "Automation is running."
                : "Delivery is paused."}{" "}
              {api.data.make_configured
                ? "Make.com connection settings are present."
                : "External delivery needs Make.com configuration."}
            </p>
            <div>
              <Button
                variant="secondary"
                disabled={save.busy || api.loading}
                onClick={() =>
                  void save.run(
                    `${base}/toggle`,
                    { enabled: !api.data?.enabled },
                    api.reload,
                  )
                }
              >
                {api.data.enabled ? "Pause delivery" : "Enable delivery"}
              </Button>
            </div>
          </Card>
          <Card className="content-stack">
            <h2>Scenarios and templates</h2>
            <label className="ui-field">
              <span>Scenario</span>
              <select
                className="ui-input"
                value={selected}
                onChange={(event) => setSelected(event.target.value)}
              >
                {api.data.scenarios.map((row) => (
                  <option key={row.key} value={row.key}>
                    {row.key.replaceAll("_", " ")} ·{" "}
                    {row.enabled ? "enabled" : "paused"}
                  </option>
                ))}
              </select>
            </label>
            {scenario && (
              <ScenarioEditor
                key={scenario.key}
                row={scenario}
                reload={api.reload}
              />
            )}
          </Card>
          <Logs />
          <Campaigns />
        </>
      )}
      {api.loading && <p role="status">Loading automation settings…</p>}
    </div>
  );
}
