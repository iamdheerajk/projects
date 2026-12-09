"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import { Button, Field } from "@/components/ui/controls";
import { Confirm, Feedback, errorText } from "@/features/admin/shared";
import {
  PublicApiError,
  staffWrite,
} from "@/features/marketing/services/public-api";

type Authorization = {
  id: number;
  upload_url: string;
  content_type: string;
  expires_at: number;
};

export function VideoUpload({ onChange }: { onChange: () => void }) {
  const [file, setFile] = useState<File>();
  const [progress, setProgress] = useState(0);
  const [busy, setBusy] = useState(false);
  const [transferring, setTransferring] = useState(false);
  const [message, setMessage] = useState("");
  const [failure, setFailure] = useState("");
  const [asset, setAsset] = useState<number>();
  const authorization = useRef<Authorization>(null);
  const active = useRef<XMLHttpRequest>(null);
  const sent = useRef(false);
  const cancelled = useRef(false);
  const cancelling = useRef(false);
  useEffect(
    () => () => {
      cancelled.current = true;
      active.current?.abort();
    },
    [],
  );

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!file || busy) return;
    cancelled.current = false;
    setBusy(true);
    setFailure("");
    setMessage("");
    try {
      let grant = authorization.current;
      if (!grant) {
        grant = await staffWrite<Authorization>("/admin/video-uploads", {
          name: file.name,
          bytes: file.size,
        });
        authorization.current = grant;
        setAsset(grant.id);
      }
      if (cancelled.current) return;
      if (!sent.current) {
        if (grant.expires_at * 1000 <= Date.now()) {
          throw new Error(
            "Upload window expired. Discard the upload and choose the file again.",
          );
        }
        const upload = new XMLHttpRequest();
        active.current = upload;
        setTransferring(true);
        upload.open("PUT", grant.upload_url);
        upload.setRequestHeader("Content-Type", grant.content_type);
        upload.upload.onprogress = (event) =>
          setProgress(Math.floor((event.loaded / file.size) * 100));
        await new Promise<void>((resolve, reject) => {
          upload.onload = () =>
            upload.status >= 200 && upload.status < 300
              ? resolve()
              : reject(
                  new Error(
                    `Storage rejected the upload (HTTP ${upload.status}).`,
                  ),
                );
          upload.onerror = () =>
            reject(new Error("The connection to storage was interrupted."));
          upload.onabort = () => reject(new Error("Upload cancelled."));
          upload.send(file);
        });
        sent.current = true;
      }
      if (cancelled.current) return;
      active.current = null;
      setTransferring(false);
      await staffWrite(`/admin/video-uploads/${grant.id}/complete`, {});
      authorization.current = null;
      sent.current = false;
      setAsset(undefined);
      setFile(undefined);
      setMessage(
        "Upload received. Processing will begin when a worker is available.",
      );
      onChange();
    } catch (error) {
      if (!cancelled.current)
        setFailure(
          error instanceof Error && !(error instanceof PublicApiError)
            ? error.message
            : errorText(error),
        );
    } finally {
      active.current = null;
      setTransferring(false);
      if (!cancelling.current) setBusy(false);
    }
  }

  async function discard() {
    if (
      !authorization.current ||
      cancelling.current ||
      (!active.current && busy)
    )
      return;
    cancelling.current = true;
    cancelled.current = true;
    active.current?.abort();
    setBusy(true);
    setFailure("");
    try {
      await staffWrite(
        `/admin/video-uploads/${authorization.current.id}/change`,
        {
          action: "cancel",
          confirm: true,
        },
      );
      authorization.current = null;
      sent.current = false;
      setFile(undefined);
      setAsset(undefined);
      setProgress(0);
      setMessage("Upload cancelled.");
      onChange();
    } catch (error) {
      setFailure(errorText(error));
    } finally {
      cancelling.current = false;
      setBusy(false);
    }
  }

  return (
    <div className="content-stack">
      <form
        className="marketing-form staff-form"
        onSubmit={(event) => void submit(event)}
      >
        <Field
          key={message ? "empty" : "file"}
          id="direct-video-file"
          type="file"
          label="Source video (MP4, MOV or WebM)"
          accept=".mp4,.mov,.webm"
          disabled={busy || !!asset}
          onChange={(event) => {
            setFile(event.target.files?.[0]);
            setProgress(0);
            setFailure("");
          }}
        />
        <Button type="submit" disabled={!file || busy}>
          {busy
            ? "Working…"
            : asset
              ? "Retry upload"
              : "Upload to private storage"}
        </Button>
        {(busy || asset) && (
          <progress aria-label="Upload progress" max={100} value={progress}>
            {progress}%
          </progress>
        )}
      </form>
      {asset && (
        <form
          onSubmit={(event) => {
            event.preventDefault();
            void discard();
          }}
        >
          <Confirm>Discard this upload.</Confirm>
          <Button
            type="submit"
            variant="secondary"
            disabled={busy && !transferring}
          >
            Cancel upload
          </Button>
        </form>
      )}
      <Feedback error={failure} message={message} />
    </div>
  );
}
