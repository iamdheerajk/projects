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
  return request<{ name: string; verified: boolean }>("/account", {
    credentials: "include",
  });
}

export async function submitAccount<T = { name?: string; verified?: boolean }>(
  path:
    | "login"
    | "register"
    | "logout"
    | "verify/resend"
    | "profile"
    | "onboarding"
    | "sessions/revoke-others"
    | "tokens/revoke-all",
  body?: Record<string, unknown>,
) {
  const { token } = await request<{ token: string }>("/account/csrf", {
    credentials: "include",
  });
  return request<T>(`/account/${path}`, {
    credentials: "include",
    method: "POST",
    headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": token },
    body: JSON.stringify(body ?? {}),
  });
}

export function accountData<T>(path: string) {
  return request<T>(`/account/${path}`, { credentials: "include" });
}

export function submitRecovery(
  path: "forgot-password" | "reset-password",
  body: Record<string, unknown>,
) {
  return request<unknown>(`/auth/${path}`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(body),
  });
}

export function publicRead<T>(path: string) {
  return request<T>(path, { credentials: "omit" });
}

export function staffRead<T>(path: string) {
  return request<T>(path, { credentials: "include" });
}

export async function staffWrite<T>(
  path: string,
  values: Record<string, unknown> | FormData,
  csrfToken?: string,
) {
  const token =
    csrfToken ??
    (
      await request<{ token: string }>("/account/csrf", {
        credentials: "include",
      })
    ).token;
  const multipart = values instanceof FormData;
  return request<T>(path, {
    credentials: "include",
    method: "POST",
    headers: multipart
      ? { "X-CSRF-TOKEN": token }
      : { "Content-Type": "application/json", "X-CSRF-TOKEN": token },
    body: multipart ? values : JSON.stringify(values),
  });
}

export function staffDownload(path: string) {
  return baseUrl ? `${baseUrl}/api/v1${path}` : undefined;
}
