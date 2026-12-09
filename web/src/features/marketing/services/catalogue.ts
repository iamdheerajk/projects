import { cache } from "react";
import snapshot from "../../../../../backend/resources/marketing/courses.json";

export type Course = (typeof snapshot)[number] & {
  thumbnail_url?: string | null;
  duration_minutes?: number | null;
  price?: string;
  currency?: string;
  access_days?: number | null;
  certificate_eligible?: boolean;
};

function isCourse(value: unknown): value is Course {
  if (!value || typeof value !== "object") return false;
  const course = value as Record<string, unknown>;
  const textFields = [
    "slug",
    "title",
    "category",
    "level",
    "summary",
    "description",
    "project",
    "prerequisites",
  ];
  return (
    textFields.every(
      (key) => typeof course[key] === "string" && course[key].length > 0,
    ) &&
    typeof course.slug === "string" &&
    /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(course.slug) &&
    typeof course.featured === "boolean" &&
    [course.outcomes, course.modules].every(
      (items) =>
        Array.isArray(items) &&
        items.length > 0 &&
        items.every((item) => typeof item === "string"),
    )
  );
}

export const getCourses = cache(async (): Promise<Course[]> => {
  const base =
    process.env.COURSE_API_BASE_URL || process.env.NEXT_PUBLIC_API_BASE_URL;
  if (base) {
    try {
      const response = await fetch(
        `${base.replace(/\/+$/, "")}/api/v1/courses`,
        {
          headers: { Accept: "application/json" },
          next: { revalidate: 60 },
          signal: AbortSignal.timeout(2800),
        },
      );
      if (response.ok) {
        const { data } = await response.json();
        if (
          Array.isArray(data) &&
          data.every(isCourse) &&
          new Set(data.map((course) => course.slug)).size === data.length
        )
          return data;
      }
    } catch {
      // A static catalogue build can run with the repository snapshot when the API is unavailable.
    }
  }
  if (process.env.COURSE_API_REQUIRED === "true") {
    throw new Error(
      "The published course catalogue could not be loaded from Laravel.",
    );
  }
  return snapshot;
});
