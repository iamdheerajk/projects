import type { ApiHealth } from "../types/api-health.ts";

export function isHealthy(value: unknown): value is ApiHealth {
  if (typeof value !== "object" || !value || !("data" in value)) {
    return false;
  }

  const { data } = value;
  return (
    typeof data === "object" &&
    data !== null &&
    "status" in data &&
    data.status === "ok"
  );
}

export async function checkApiHealth(
  baseUrl: string | undefined,
  signal: AbortSignal,
): Promise<void> {
  if (!baseUrl) {
    throw new Error("The API base URL is missing.");
  }

  const response = await fetch(`${baseUrl.replace(/\/+$/, "")}/api/v1/health`, {
    cache: "no-store",
    headers: { Accept: "application/json" },
    signal,
  });

  if (!response.ok || !isHealthy(await response.json())) {
    throw new Error("The API health check failed.");
  }
}
