import type { MetadataRoute } from "next";
import { siteIndexable, siteOrigin } from "@/features/marketing/services/seo";

export const dynamic = "force-static";

export default function robots(): MetadataRoute.Robots {
  if (!siteOrigin || !siteIndexable)
    return { rules: { userAgent: "*", disallow: "/" } };
  return {
    rules: {
      userAgent: "*",
      allow: "/",
      disallow: [
        "/design-system/",
        "/login/",
        "/register/",
        "/student/",
        "/instructor/",
        "/admin/",
      ],
    },
    sitemap: `${siteOrigin}/sitemap.xml`,
  };
}
