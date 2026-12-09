"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { Button, Field } from "@/components/ui/controls";
import {
  PublicApiError,
  submitAccount,
  submitRecovery,
} from "@/features/marketing/services/public-api";

export function accountError(error: unknown) {
  if (error instanceof PublicApiError) {
    if (error.status === 422)
      return (
        Object.values(error.details ?? {}).flat()[0] ?? "Please check the form."
      );
    if (error.status === 401) return "Please log in to continue.";
    if (error.status === 403)
      return "Verify your email or check that you have access.";
    if (error.status === 429) return "Too many attempts. Try again later.";
    if (error.status === 409)
      return "Browser session management is unavailable in this environment.";
  }
  return "The request could not be completed. Try again shortly.";
}

export function RecoveryForm({
  mode,
}: {
  mode: "forgot-password" | "reset-password" | "verify-email";
}) {
  const [fragment, setFragment] = useState<URLSearchParams | null>(null);
  const [verified, setVerified] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const router = useRouter();

  useEffect(() => {
    const frame = requestAnimationFrame(() => {
      if (mode === "reset-password") {
        setFragment(new URLSearchParams(window.location.hash.slice(1)));
        if (window.location.hash) {
          window.history.replaceState(
            window.history.state,
            "",
            window.location.pathname,
          );
        }
      }
      if (mode === "verify-email") {
        setVerified(
          new URLSearchParams(window.location.search).get("verified") === "1",
        );
      }
    });
    return () => cancelAnimationFrame(frame);
  }, [mode]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy) return;
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    setBusy(true);
    setError("");
    setMessage("");
    try {
      if (mode === "verify-email") {
        await submitAccount("verify/resend");
        setMessage(
          "If verification is still needed, check your inbox for a link.",
        );
      } else {
        await submitRecovery(
          mode,
          mode === "reset-password"
            ? {
                ...fields,
                token: fragment?.get("token"),
                email: fragment?.get("email"),
              }
            : fields,
        );
        if (mode === "reset-password") {
          router.replace("/login/");
        } else {
          setMessage(
            "If the address matches an account, check your inbox for a reset link.",
          );
        }
      }
    } catch (failure) {
      setError(accountError(failure));
    } finally {
      setBusy(false);
    }
  }

  if (verified)
    return (
      <p>
        Continue to{" "}
        <Link className="text-link" href="/account/">
          your account
        </Link>{" "}
        to check verification.
      </p>
    );
  if (mode === "reset-password" && !fragment)
    return <p role="status">Loading your reset form…</p>;
  if (
    mode === "reset-password" &&
    (!fragment?.get("token") || !fragment.get("email"))
  ) {
    return (
      <p>
        Open the link from your email or{" "}
        <Link className="text-link" href="/forgot-password/">
          request another link
        </Link>
        .
      </p>
    );
  }

  return (
    <form onSubmit={submit} className="marketing-form" aria-busy={busy}>
      {mode === "forgot-password" && (
        <Field
          id="recovery-email"
          name="email"
          label="Email address"
          type="email"
          autoComplete="email"
          required
        />
      )}
      {mode === "reset-password" && (
        <>
          <Field
            id="reset-password"
            name="password"
            label="New password"
            type="password"
            autoComplete="new-password"
            required
            minLength={12}
            maxLength={72}
          />
          <Field
            id="reset-confirmation"
            name="password_confirmation"
            label="Confirm new password"
            type="password"
            autoComplete="new-password"
            required
            minLength={12}
            maxLength={72}
          />
        </>
      )}
      <Button type="submit" disabled={busy}>
        {busy
          ? "Please wait…"
          : mode === "verify-email"
            ? "Resend verification email"
            : mode === "reset-password"
              ? "Reset password"
              : "Send reset link"}
      </Button>
      {message && <p role="status">{message}</p>}
      {error && (
        <p className="ui-field-error" role="alert">
          {error}
        </p>
      )}
    </form>
  );
}
