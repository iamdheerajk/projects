"use client";

import { useEffect, useState } from "react";
import { checkApiHealth } from "../services/health";
import type { HealthState } from "../types/api-health";

export function useApiHealth() {
  const [attempt, setAttempt] = useState(0);
  const [status, setStatus] = useState<HealthState>("checking");

  useEffect(() => {
    const controller = new AbortController();
    const signal = AbortSignal.any([
      controller.signal,
      AbortSignal.timeout(5000),
    ]);

    checkApiHealth(process.env.NEXT_PUBLIC_API_BASE_URL, signal).then(
      () => {
        if (!controller.signal.aborted) setStatus("online");
      },
      () => {
        if (!controller.signal.aborted) setStatus("offline");
      },
    );

    return () => controller.abort();
  }, [attempt]);

  function retry() {
    setStatus("checking");
    setAttempt((previous) => previous + 1);
  }

  return { status, retry };
}
