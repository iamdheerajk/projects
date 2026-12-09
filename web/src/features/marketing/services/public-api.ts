const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/+$/, "");

export class PublicApiError extends Error {
  constructor(
    public status: number,
    public details?: Record<string, string[]>,
  ) {
    super("The request could not be completed.");
  }
}

async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
  if (!baseUrl) throw new PublicApiError(0);
  const response = await fetch(`${baseUrl}/api/v1${path}`, {
    ...init,
    headers: { Accept: "application/json", ...init.headers },
    cache: "no-store",
    signal: AbortSignal.timeout(10000),
  });
  const result = await response.json().catch(() => null);
  if (!response.ok)
    throw new PublicApiError(response.status, result?.error?.details);
  if (!result?.data) throw new PublicApiError(0);
  return result.data as T;
}

export function submitMarketing(path: string, body: Record<string, unknown>) {
  return request<{ received: boolean }>(path, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(body),
  });
}

export function readAccount() {
  return request<{ name: string }>("/account", { credentials: "include" });
}

export async function submitAccount(
  path: "login" | "register" | "logout",
  body?: Record<string, unknown>,
) {
  const { token } = await request<{ token: string }>("/account/csrf", {
    credentials: "include",
  });
  return request<{ name?: string }>(`/account/${path}`, {
    credentials: "include",
    method: "POST",
    headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": token },
    body: JSON.stringify(body ?? {}),
  });
}
