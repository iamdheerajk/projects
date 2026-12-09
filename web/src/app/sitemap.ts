import type { MetadataRoute } from "next";
import { getCourses } from "@/features/marketing/services/catalogue";
import {
  publicRoutes,
  siteIndexable,
  siteOrigin,
} from "@/features/marketing/services/seo";

export const dynamic = "force-static";

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  if (!siteOrigin || !siteIndexable) return [];
  const courses = await getCourses();
  return [
    ...publicRoutes,
    ...courses.map((course) => `/courses/${course.slug}/`),
  ].map((path) => ({ url: new URL(path, siteOrigin).href }));
}
