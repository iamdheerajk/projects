"use client";

import Link from "next/link";
import { useEffect, useState, type ReactNode } from "react";
import {
  accountData,
  PublicApiError,
  readAccount,
} from "@/features/marketing/services/public-api";

export function WorkspaceAccess({
  portal,
  children,
}: {
  portal: "student" | "instructor" | "admin" | "mentor" | "projects";
  children: ReactNode;
}) {
  const [status, setStatus] = useState("loading");

  useEffect(() => {
    let active = true;
    async function check() {
      try {
        await accountData(`access/${portal}`);
        if (active) setStatus("allowed");
      } catch (error) {
        if (!active) return;
        if (error instanceof PublicApiError && error.status === 401) {
          setStatus("login");
        } else if (error instanceof PublicApiError && error.status === 403) {
          const account = await readAccount().catch(() => null);
          if (active)
            setStatus(account && !account.verified ? "verify" : "denied");
        } else {
          setStatus("error");
        }
      }
    }
    void check();
    return () => {
      active = false;
    };
  }, [portal]);

  if (status === "allowed") return children;

  return (
    <section aria-live="polite">
      {status === "loading" && <p>Checking workspace access…</p>}
      {status === "login" && (
        <p>
          <Link className="text-link" href="/login/">
            Log in
          </Link>{" "}
          to access this workspace.
        </p>
      )}
      {status === "verify" && (
        <p>
          <Link className="text-link" href="/verify-email/">
            Verify your email
          </Link>{" "}
          to continue.
        </p>
      )}
      {status === "denied" && (
        <p>
          Your role can’t access this workspace.{" "}
          <Link className="text-link" href="/account/">
            Go to account settings
          </Link>
          .
        </p>
      )}
      {status === "error" && (
        <p>Couldn’t check access. Reload the page to try again.</p>
      )}
    </section>
  );
}
