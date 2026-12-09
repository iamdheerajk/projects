"use client";

import { Button } from "@/components/ui/controls";
import { useApiHealth } from "../hooks/use-api-health";

const statuses = {
  checking: "Checking API…",
  online: "API connected",
  offline: "API unavailable",
};

export function ApiStatus() {
  const { status, retry } = useApiHealth();

  return (
    <div className="flex flex-wrap items-center gap-3">
      <span className={`api-status api-status--${status}`} role="status">
        <span aria-hidden="true" className="size-2 rounded-full bg-current" />
        {statuses[status]}
      </span>
      {status === "offline" && (
        <Button variant="secondary" onClick={retry}>
          Retry
        </Button>
      )}
    </div>
  );
}
