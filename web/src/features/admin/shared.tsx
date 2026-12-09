"use client";

import { useEffect, useState, type FormEvent, type ReactNode } from "react";
import { Button } from "@/components/ui/controls";
import {
  PublicApiError,
  staffRead,
  staffWrite,
} from "@/features/marketing/services/public-api";

export type Page<T> = {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
};
export function errorText(error: unknown) {
  if (error instanceof PublicApiError) {
    const detail = Object.values(error.details ?? {}).flat()[0];
    if (detail) return detail;
    if (error.status === 403) return "Your role cannot perform this action.";
    if (error.status === 409)
      return "The record changed or its current state does not allow this action. Refresh and try again.";
    if (error.status === 422)
      return "Check the values and requirements before continuing.";
    if (error.status === 429) return "Too many requests. Try again shortly.";
  }
  return "The request could not be completed.";
}

export function useStaffRead<T>(path: string) {
  const [data, setData] = useState<T>();
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    let active = true;
    void staffRead<T>(path).then(
      (value) => {
        if (active) {
          setData(value);
          setError("");
          setLoading(false);
        }
      },
      (failure) => {
        if (active) {
          setError(errorText(failure));
          setLoading(false);
        }
      },
    );
    return () => {
      active = false;
    };
  }, [path, revision]);

  function reload() {
    setLoading(true);
    setRevision((value) => value + 1);
  }

  return { data, error, loading, reload };
}

export function useStaffAction() {
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  async function run<T>(
    path: string,
    values: Record<string, unknown> | FormData,
    done?: (data: T) => void,
  ) {
    if (busy) return;
    setBusy(true);
    setMessage("");
    setError("");
    try {
      const result = await staffWrite<T>(path, values);
      done?.(result);
      setMessage("Saved.");
    } catch (failure) {
      setError(errorText(failure));
    } finally {
      setBusy(false);
    }
  }
  return { busy, message, error, run };
}

export function Feedback({
  error,
  message,
}: {
  error?: string;
  message?: string;
}) {
  return (
    <>
      {error && (
        <p className="ui-field-error" role="alert">
          {error}
        </p>
      )}
      {message && (
        <p className="marketing-success" role="status">
          {message}
        </p>
      )}
    </>
  );
}

export function Pager({
  page,
  change,
}: {
  page: Page<unknown>;
  change: (value: number) => void;
}) {
  return (
    <nav className="ui-pagination" aria-label="Result pages">
      <Button
        variant="secondary"
        disabled={page.current_page <= 1}
        onClick={() => change(page.current_page - 1)}
      >
        Previous
      </Button>
      <span>
        Page {page.current_page} of {page.last_page} · {page.total} records
      </span>
      <Button
        variant="secondary"
        disabled={page.current_page >= page.last_page}
        onClick={() => change(page.current_page + 1)}
      >
        Next
      </Button>
    </nav>
  );
}

export function StaffForm({
  onSave,
  disabled,
  label = "Save",
  children,
}: {
  disabled?: boolean;
  onSave: (values: FormData) => void;
  label?: string;
  children: ReactNode;
}) {
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onSave(new FormData(event.currentTarget));
  }
  return (
    <form className="marketing-form staff-form" onSubmit={submit}>
      {children}
      <Button disabled={disabled} type="submit">
        {label}
      </Button>
    </form>
  );
}

export function Confirm({ children }: { children: ReactNode }) {
  return (
    <label className="check-label">
      <input type="checkbox" name="confirm" value="yes" required />
      {children}
    </label>
  );
}

export function TextArea({
  label,
  name,
  value,
  required = false,
}: {
  label: string;
  name: string;
  value?: string | null;
  required?: boolean;
}) {
  return (
    <label className="ui-field">
      <span>{label}</span>
      <textarea
        className="ui-input"
        rows={4}
        name={name}
        defaultValue={value ?? ""}
        required={required}
      />
    </label>
  );
}
