"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { Button } from "@/components/ui/controls";
import { Card } from "@/components/ui/data";
import {
  Confirm,
  Feedback,
  StaffForm,
  useStaffAction,
  useStaffRead,
} from "@/features/admin/shared";
import { categories, endpoint, type Detail, type Skill } from "./types";

export function localDate(value?: string | null) {
  if (!value) return "";
  const date = new Date(
    value.replace(" ", "T") + (value.includes("T") ? "" : "Z"),
  );
  return new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
    .toISOString()
    .slice(0, 16);
}

export function utcDate(value: FormDataEntryValue | null) {
  return typeof value === "string" && value
    ? new Date(value).toISOString()
    : null;
}

export function DraftForm({
  initial,
  reload,
}: {
  initial?: Detail;
  reload?: () => void;
}) {
  const [milestones, setMilestones] = useState(
    () =>
      initial?.milestones.map((row) => ({ ...row, key: String(row.id) })) ?? [],
  );
  const [chosen, setChosen] = useState<(Skill & { required: boolean })[]>(
    () => initial?.matches ?? [],
  );
  const [skill, setSkill] = useState("");
  const router = useRouter();
  const options = useStaffRead<{ skills: Skill[] }>(`${endpoint}/manage`);
  const draft = useStaffAction();
  const publish = useStaffAction();
  const addMilestone = () =>
    setMilestones((previous) => [
      ...previous,
      {
        key: crypto.randomUUID(),
        id: 0,
        title: "",
        criteria: "",
        due_at: "",
        amount_minor: 0,
      },
    ]);

  return (
    <div className="student-stack">
      <Card className="content-stack">
        <h2>Opportunity and terms</h2>
        <StaffForm
          label="Save draft"
          disabled={draft.busy}
          onSave={(values) => {
            const body = {
              title: values.get("title"),
              description: values.get("description"),
              requirements: values.get("requirements"),
              terms: values.get("terms"),
              category: values.get("category"),
              currency: values.get("currency") || null,
              repository_url: values.get("repository_url") || null,
              applications_close_at: utcDate(
                values.get("applications_close_at"),
              ),
              due_at: utcDate(values.get("due_at")),
              skills: chosen.map(({ id, required }) => ({ id, required })),
              milestones: milestones.map(({ key }) => ({
                title: values.get(`title-${key}`),
                criteria: values.get(`criteria-${key}`),
                due_at: utcDate(values.get(`due-${key}`)),
                amount_minor: Math.round(
                  100 * Number(values.get(`amount-${key}`)),
                ),
              })),
            };
            void draft.run<{ id: number }>(
              initial
                ? `${endpoint}/${initial.id}/draft`
                : `${endpoint}/manage`,
              body,
              (data) => {
                if (!initial)
                  router.push(`/project-manager/?project=${data.id}`);
                reload?.();
              },
            );
          }}
        >
          <div className="staff-grid">
            <label className="ui-field">
              <span>Project title</span>
              <input
                className="ui-input"
                name="title"
                required
                maxLength={160}
                defaultValue={initial?.title}
              />
            </label>
            <label className="ui-field">
              <span>Category</span>
              <select
                name="category"
                className="ui-input"
                defaultValue={initial?.category}
              >
                {Object.entries(categories).map(([key, value]) => (
                  <option key={key} value={key}>
                    {value}
                  </option>
                ))}
              </select>
            </label>
          </div>
          <label className="ui-field">
            <span>Description</span>
            <textarea
              className="ui-input"
              name="description"
              rows={3}
              required
              maxLength={5000}
              defaultValue={initial?.description}
            />
          </label>
          <label className="ui-field">
            <span>Requirements</span>
            <textarea
              className="ui-input"
              name="requirements"
              rows={3}
              required
              maxLength={5000}
              defaultValue={initial?.requirements}
            />
          </label>
          <label className="ui-field">
            <span>Project terms</span>
            <textarea
              className="ui-input"
              name="terms"
              rows={4}
              required
              maxLength={8000}
              defaultValue={initial?.terms}
            />
          </label>
          <div className="staff-grid">
            <label className="ui-field">
              <span>Application deadline</span>
              <input
                type="datetime-local"
                className="ui-input"
                name="applications_close_at"
                required
                defaultValue={localDate(initial?.applications_close_at)}
              />
            </label>
            <label className="ui-field">
              <span>Project deadline</span>
              <input
                type="datetime-local"
                className="ui-input"
                name="due_at"
                required
                defaultValue={localDate(initial?.due_at)}
              />
            </label>
            <label className="ui-field">
              <span>Compensation currency</span>
              <select
                className="ui-input"
                name="currency"
                defaultValue={initial?.currency ?? ""}
              >
                <option value="">Unpaid</option>
                {["INR", "USD", "EUR", "GBP"].map((value) => (
                  <option key={value}>{value}</option>
                ))}
              </select>
            </label>
            <label className="ui-field">
              <span>GitHub repository (optional)</span>
              <input
                type="url"
                className="ui-input"
                name="repository_url"
                placeholder="https://github.com/owner/repository"
                defaultValue={initial?.repository_url ?? ""}
              />
            </label>
          </div>
          <p className="ui-hint">
            Dates use your browser’s local time zone. Milestone amounts are per
            selected participant.
          </p>
          <fieldset className="content-stack">
            <legend>Project skills</legend>
            <div className="staff-actions">
              <label className="ui-field">
                <span>Skill to add</span>
                <select
                  className="ui-input"
                  value={skill}
                  onChange={(event) => setSkill(event.target.value)}
                >
                  <option value="">Choose a skill</option>
                  {options.data?.skills
                    .filter(
                      (row) =>
                        !chosen.some((selected) => selected.id === row.id),
                    )
                    .map((row) => (
                      <option key={row.id} value={row.id}>
                        {row.name}
                      </option>
                    ))}
                </select>
              </label>
              <Button
                type="button"
                variant="secondary"
                disabled={!skill}
                onClick={() => {
                  const selected = options.data?.skills.find(
                    (item) => item.id === Number(skill),
                  );
                  if (selected)
                    setChosen((rows) => [
                      ...rows,
                      { ...selected, required: false },
                    ]);
                  setSkill("");
                }}
              >
                Add skill
              </Button>
            </div>
            {chosen.map((row) => (
              <div className="staff-actions" key={row.id}>
                <strong>{row.name}</strong>
                <label className="check-label">
                  <input
                    type="checkbox"
                    checked={row.required}
                    onChange={(event) => {
                      const required = event.target.checked;
                      setChosen((rows) =>
                        rows.map((item) =>
                          item.id === row.id ? { ...item, required } : item,
                        ),
                      );
                    }}
                  />{" "}
                  Require verified evidence
                </label>
                <Button
                  type="button"
                  variant="quiet"
                  onClick={() =>
                    setChosen((rows) =>
                      rows.filter((item) => item.id !== row.id),
                    )
                  }
                >
                  Remove {row.name}
                </Button>
              </div>
            ))}
            <Feedback error={options.error} />
          </fieldset>
          <fieldset className="content-stack">
            <legend>Milestones and approval criteria</legend>
            <p className="ui-hint">
              Add at least one milestone before publishing.
            </p>
            {milestones.map((row) => (
              <div className="learning-disclosure content-stack" key={row.key}>
                <div className="staff-grid">
                  <label className="ui-field">
                    <span>Milestone title</span>
                    <input
                      className="ui-input"
                      name={`title-${row.key}`}
                      required
                      maxLength={160}
                      defaultValue={row.title}
                    />
                  </label>
                  <label className="ui-field">
                    <span>Milestone deadline</span>
                    <input
                      className="ui-input"
                      type="datetime-local"
                      name={`due-${row.key}`}
                      required
                      defaultValue={localDate(row.due_at)}
                    />
                  </label>
                </div>
                <label className="ui-field">
                  <span>Deliverable and approval criteria</span>
                  <textarea
                    className="ui-input"
                    name={`criteria-${row.key}`}
                    rows={3}
                    required
                    maxLength={3000}
                    defaultValue={row.criteria}
                  />
                </label>
                <label className="ui-field">
                  <span>Amount per participant</span>
                  <input
                    className="ui-input"
                    type="number"
                    name={`amount-${row.key}`}
                    step=".01"
                    min="0"
                    max="1000000"
                    required
                    defaultValue={row.amount_minor / 100}
                  />
                </label>
                <div>
                  <Button
                    type="button"
                    variant="quiet"
                    onClick={() =>
                      setMilestones((rows) =>
                        rows.filter((item) => item.key !== row.key),
                      )
                    }
                  >
                    Remove milestone
                  </Button>
                </div>
              </div>
            ))}
            <div>
              <Button
                type="button"
                variant="secondary"
                onClick={addMilestone}
                disabled={milestones.length >= 20}
              >
                Add milestone
              </Button>
            </div>
          </fieldset>
        </StaffForm>
        <Feedback error={draft.error} message={draft.message} />
      </Card>
      {initial && (
        <Card className="content-stack">
          <h2>Publish saved draft</h2>
          <p>
            Save any changes before publishing. Published terms and compensation
            are locked.
          </p>
          <StaffForm
            label="Publish opportunity"
            disabled={publish.busy || draft.busy}
            onSave={() =>
              void publish.run(
                `${endpoint}/${initial.id}/manage/publish`,
                { confirm: true },
                reload,
              )
            }
          >
            <Confirm>
              I approve the saved requirements, terms and milestone amounts.
            </Confirm>
          </StaffForm>
          <Feedback error={publish.error} message={publish.message} />
        </Card>
      )}
    </div>
  );
}
