"use client";

import Link from "next/link";
import { useState } from "react";
import { Button } from "@/components/ui/controls";
import { staffWrite } from "@/features/marketing/services/public-api";
import { Card } from "@/components/ui/data";
import {
  Feedback,
  StaffForm,
  useStaffAction,
  useStaffRead,
} from "@/features/admin/shared";
import { channelLabels, purposeLabels, type Channel } from "./channels";

type Preferences = {
  web_push_public_key: string | null;
  quiet_start: number;
  quiet_end: number;
  choices: { channel: Channel; topic: string; enabled: boolean | number }[];
};
const path = "/account/communication";

export function CommunicationPreferences() {
  const settings = useStaffRead<Preferences>(path);
  const save = useStaffAction();
  const [pushStatus, setPushStatus] = useState("");
  const [connecting, setConnecting] = useState(false);

  async function connectBrowser(key: string) {
    setConnecting(true);
    try {
      if (
        !("serviceWorker" in navigator) ||
        !("PushManager" in window) ||
        !("Notification" in window)
      ) {
        setPushStatus("This browser does not support web push here.");
        return;
      }
      if ((await Notification.requestPermission()) !== "granted") {
        setPushStatus("Browser notifications are turned off.");
        return;
      }
      await navigator.serviceWorker.register("/academy-push.js");
      const registration = await navigator.serviceWorker.ready;
      const subscription =
        (await registration.pushManager.getSubscription()) ??
        (await registration.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: key,
        }));
      await staffWrite(
        `${path}/web-push`,
        subscription.toJSON() as Record<string, unknown>,
      );
      setPushStatus(
        "This browser is connected. Choose which messages you want to receive above.",
      );
    } catch {
      setPushStatus("Couldn’t connect this browser.");
    } finally {
      setConnecting(false);
    }
  }

  return (
    <section className="site-wrap section-space content-stack">
      <h1 className="page-title">Communication preferences</h1>
      <p>
        Choose which Academy messages you receive and when they can be sent.
      </p>
      <Feedback error={settings.error || save.error} message={save.message} />
      {settings.error && (
        <Link className="inline-cta" href="/login/">
          Go to sign in
        </Link>
      )}
      {settings.loading && <p role="status">Loading preferences…</p>}
      {settings.data && !settings.error && (
        <>
          <Card className="content-stack">
            <h2>Message permissions</h2>
            <p className="ui-hint">
              External channels also require a connected provider or device.
              Essential account security email is managed separately.
            </p>
            <div className="staff-grid">
              {Object.entries(purposeLabels).map(([purpose, title]) => (
                <fieldset className="content-stack" key={purpose}>
                  <legend>{title}</legend>
                  {Object.entries(channelLabels).map(([channel, label]) => (
                    <label className="check-label" key={channel}>
                      <input
                        type="checkbox"
                        disabled={save.busy || settings.loading}
                        checked={Boolean(
                          settings.data?.choices.find(
                            (choice) =>
                              choice.topic === purpose &&
                              choice.channel === channel,
                          )?.enabled,
                        )}
                        onChange={(event) =>
                          void save.run(
                            path,
                            { channel, purpose, enabled: event.target.checked },
                            settings.reload,
                          )
                        }
                      />
                      {label}
                    </label>
                  ))}
                </fieldset>
              ))}
            </div>
            {settings.data.web_push_public_key && (
              <div>
                <Button
                  variant="secondary"
                  disabled={connecting}
                  onClick={() =>
                    void connectBrowser(
                      settings.data?.web_push_public_key ?? "",
                    )
                  }
                >
                  Connect this browser for web push
                </Button>
                {pushStatus && <p role="status">{pushStatus}</p>}
              </div>
            )}
          </Card>
          <Card className="content-stack">
            <h2>Quiet hours</h2>
            <p className="ui-hint">
              Hours follow your profile time zone. Use the same start and end
              hour to turn quiet hours off.
            </p>
            <StaffForm
              label="Save quiet hours"
              disabled={save.busy}
              onSave={(values) =>
                void save.run(
                  path,
                  {
                    quiet_start: Number(values.get("quiet_start")),
                    quiet_end: Number(values.get("quiet_end")),
                  },
                  settings.reload,
                )
              }
            >
              <div className="staff-grid">
                <label className="ui-field">
                  <span>Start hour (0–23)</span>
                  <input
                    className="ui-input"
                    name="quiet_start"
                    type="number"
                    min={0}
                    max={23}
                    defaultValue={settings.data.quiet_start}
                    required
                  />
                </label>
                <label className="ui-field">
                  <span>End hour (0–23)</span>
                  <input
                    className="ui-input"
                    name="quiet_end"
                    type="number"
                    min={0}
                    max={23}
                    defaultValue={settings.data.quiet_end}
                    required
                  />
                </label>
              </div>
            </StaffForm>
          </Card>
        </>
      )}
    </section>
  );
}
