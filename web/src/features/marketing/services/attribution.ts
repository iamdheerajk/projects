const utmKeys = [
  "utm_source",
  "utm_medium",
  "utm_campaign",
  "utm_term",
  "utm_content",
  "utm_id",
] as const;
type Attribution = Partial<
  Record<(typeof utmKeys)[number] | "ref" | "landing_path", string>
>;
const attributionStorageName = "f5-marketing-attribution";
let current: Attribution = {};

export function captureAttribution(
  location: Pick<Location, "pathname" | "search">,
) {
  if (!current.landing_path) {
    try {
      const saved = sessionStorage.getItem(attributionStorageName);
      if (saved) {
        const data = JSON.parse(saved) as Attribution | null;
        if (data?.landing_path) current = data;
      }
    } catch {
      // Attribution remains available in memory when browser storage is unavailable.
    }
  }

  const query = new URLSearchParams(location.search);
  const campaign: Attribution = {};
  for (const key of utmKeys) {
    const value = query
      .get(key)
      ?.trim()
      .replace(/[\u0000-\u001f\u007f]/g, "");
    if (value) campaign[key] = value.slice(0, 100);
  }
  const ref = query.get("ref");
  const landing = /^\/(?!\/)[a-z0-9/_-]{0,199}$/i.test(location.pathname)
    ? location.pathname
    : "/";
  const hasNewCampaign = Object.keys(campaign).length > 0;
  const retained = hasNewCampaign ? { ref: current.ref } : current;
  current = {
    ...retained,
    landing_path: current.landing_path || landing,
    ...campaign,
    ...(ref && /^[a-z0-9_-]{1,64}$/i.test(ref) ? { ref } : {}),
  };
  try {
    sessionStorage.setItem(attributionStorageName, JSON.stringify(current));
  } catch {
    // The current request can still include in-memory attribution.
  }
  return current;
}

export type ConversionName =
  | "explore_courses"
  | "course_view"
  | "course_interest_submitted"
  | "newsletter_subscribed"
  | "contact_submitted"
  | "registration_completed"
  | "course_shared";

export function emitConversion(
  name: ConversionName,
  properties: { course_slug?: string; placement?: string } = {},
) {
  const event = {
    event: name,
    ...properties,
    attribution: captureAttribution(window.location),
  };
  window.dispatchEvent(new CustomEvent("f5:conversion", { detail: event }));
  const { dataLayer } = window as Window & {
    dataLayer?: Record<string, unknown>[];
  };
  if (Array.isArray(dataLayer)) dataLayer.push(event);
}
