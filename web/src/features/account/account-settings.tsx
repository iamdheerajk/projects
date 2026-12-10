"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import {
  accountData,
  PublicApiError,
  submitAccount,
} from "@/features/marketing/services/public-api";
import { accountError } from "./recovery";

type Onboarding = {
  interests: string[];
  career_goal: string | null;
  skill_level: string | null;
  schedule: string | null;
  daily_minutes: number | null;
  completed: boolean;
};
type Settings = {
  profile: { display_name: string; timezone: string } | null;
  onboarding: Onboarding | null;
  portals: string[];
};
type Sessions = {
  sessions: { current: boolean; last_active_at: string }[];
  mobile_tokens: number;
};

const interests = {
  web: "Web development",
  programming: "Programming",
  design: "Design",
  "developer-tools": "Developer tools",
  projects: "Projects",
  career: "Career development",
};

export function AccountSettings() {
  const router = useRouter();
  const [settings, setSettings] = useState<Settings>();
  const [sessions, setSessions] = useState<Sessions>();
  const [securityMessage, setSecurityMessage] = useState("");
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let active = true;
    accountData<Settings>("settings").then(
      (data) => {
        if (active) setSettings(data);
      },
      (failure) => {
        if (active) setError(accountError(failure));
      },
    );
    accountData<Sessions>("sessions").then(
      (data) => {
        if (active) setSessions(data);
      },
      (failure) => {
        if (
          active &&
          failure instanceof PublicApiError &&
          failure.status === 409
        )
          setSecurityMessage(accountError(failure));
      },
    );
    return () => {
      active = false;
    };
  }, []);

  async function run(action: () => Promise<void>, success: string) {
    if (busy) return;
    setError("");
    setNotice("");
    setBusy(true);
    try {
      await action();
      setNotice(success);
    } catch (failure) {
      setError(accountError(failure));
    } finally {
      setBusy(false);
    }
  }

  function profile(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = Object.fromEntries(new FormData(event.currentTarget));
    void run(async () => {
      await submitAccount("profile", { ...form, locale: "en" });
    }, "Profile saved.");
  }

  function onboarding(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void run(async () => {
      await submitAccount("onboarding", {
        interests: form.getAll("interests"),
        career_goal: form.get("career_goal") || null,
        skill_level: form.get("skill_level") || null,
        schedule: form.get("schedule") || null,
        daily_minutes: form.get("daily_minutes") || null,
      });
    }, "Learning preferences saved.");
  }

  return (
    <div className="content-stack">
      {notice && <p role="status">{notice}</p>}
      {error && (
        <p role="alert" className="ui-field-error">
          {error}
        </p>
      )}
      {!settings && (
        <p>
          <Link className="text-link" href="/login/">
            Log in
          </Link>{" "}
          or{" "}
          <Link className="text-link" href="/verify-email/">
            verify your email
          </Link>{" "}
          to manage your account.
        </p>
      )}
      {settings && (
        <>
          {settings.portals.length > 0 && (
            <nav aria-label="Your workspaces" className="flex flex-wrap gap-4">
              {settings.portals.map((portal) => (
                <Link
                  key={portal}
                  className="text-link capitalize"
                  href={
                    portal === "projects" ? "/project-manager/" : `/${portal}/`
                  }
                >
                  {portal} workspace
                </Link>
              ))}
            </nav>
          )}
          <section id="profile" className="form-card">
            <h2>Your profile</h2>
            <form className="marketing-form" onSubmit={profile}>
              <Field
                id="display-name"
                name="display_name"
                label="Display name"
                defaultValue={settings.profile?.display_name ?? ""}
                required
                maxLength={100}
              />
              <Field
                id="profile-timezone"
                name="timezone"
                label="Time zone"
                defaultValue={settings.profile?.timezone ?? "UTC"}
                hint="Use an IANA time zone, such as Asia/Kolkata."
                required
              />
              <Button type="submit" disabled={busy}>
                Save profile
              </Button>
            </form>
          </section>
          {settings.onboarding && (
            <section className="form-card">
              <h2>Learning preferences</h2>
              <form className="marketing-form" onSubmit={onboarding}>
                <fieldset>
                  <legend>Learning interests (optional)</legend>
                  {Object.entries(interests).map(([value, label]) => (
                    <label className="check-label" key={value}>
                      <input
                        type="checkbox"
                        name="interests"
                        value={value}
                        defaultChecked={settings.onboarding?.interests.includes(
                          value,
                        )}
                      />
                      {label}
                    </label>
                  ))}
                </fieldset>
                <Field
                  id="career-goal"
                  name="career_goal"
                  label="Career goal (optional)"
                  defaultValue={settings.onboarding.career_goal ?? ""}
                  maxLength={240}
                />
                <Dropdown
                  id="skill-level"
                  name="skill_level"
                  label="Current skill level (optional)"
                  defaultValue={settings.onboarding.skill_level ?? ""}
                >
                  <option value="">Skip</option>
                  <option value="beginner">Beginner</option>
                  <option value="intermediate">Intermediate</option>
                  <option value="advanced">Advanced</option>
                </Dropdown>
                <Dropdown
                  id="schedule"
                  name="schedule"
                  label="Preferred schedule (optional)"
                  defaultValue={settings.onboarding.schedule ?? ""}
                >
                  <option value="">Skip</option>
                  <option value="weekdays">Weekdays</option>
                  <option value="weekends">Weekends</option>
                  <option value="flexible">Flexible</option>
                </Dropdown>
                <Field
                  id="daily-minutes"
                  name="daily_minutes"
                  label="Daily learning goal in minutes (optional)"
                  type="number"
                  min={5}
                  max={240}
                  defaultValue={settings.onboarding.daily_minutes ?? ""}
                />
                <div className="flex flex-wrap gap-3">
                  <Button type="submit" disabled={busy}>
                    Save learning preferences
                  </Button>
                  {!settings.onboarding.completed && (
                    <Button
                      variant="secondary"
                      disabled={busy}
                      onClick={() =>
                        void run(async () => {
                          await submitAccount("onboarding", {});
                          setSettings(await accountData<Settings>("settings"));
                        }, "Onboarding skipped.")
                      }
                    >
                      Skip for now
                    </Button>
                  )}
                </div>
              </form>
            </section>
          )}
          <section id="security" className="form-card content-stack">
            <h2>Account security</h2>
            {securityMessage && <p>{securityMessage}</p>}
            {sessions && (
              <>
                <ul>
                  {sessions.sessions.map((session, index) => (
                    <li key={index}>
                      {session.current ? "This browser" : "Other browser"} ·{" "}
                      {new Date(session.last_active_at).toLocaleString()}
                    </li>
                  ))}
                </ul>
                <p>Active mobile tokens: {sessions.mobile_tokens}</p>
                <Button
                  variant="secondary"
                  disabled={busy}
                  onClick={() =>
                    void run(async () => {
                      await submitAccount("sessions/revoke-others");
                      setSessions(await accountData<Sessions>("sessions"));
                    }, "Other browser sessions signed out.")
                  }
                >
                  Sign out other browsers
                </Button>
              </>
            )}
            <Button
              variant="secondary"
              disabled={busy}
              onClick={() =>
                void run(async () => {
                  await submitAccount("tokens/revoke-all");
                  setSessions(
                    await accountData<Sessions>("sessions").catch(
                      () => undefined,
                    ),
                  );
                }, "Mobile tokens revoked.")
              }
            >
              Revoke all mobile tokens
            </Button>
            <Link href="/forgot-password/" className="text-link">
              Reset your password
            </Link>
            <Button
              disabled={busy}
              onClick={() =>
                void run(async () => {
                  await submitAccount("logout");
                  router.replace("/login/");
                }, "Signed out.")
              }
            >
              Sign out
            </Button>
          </section>
        </>
      )}
    </div>
  );
}
