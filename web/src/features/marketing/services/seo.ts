import type { Metadata } from "next";

const configuredOrigin = process.env.NEXT_PUBLIC_SITE_URL;
export const siteOrigin = configuredOrigin
  ? new URL(configuredOrigin).origin
  : undefined;

export const siteIndexable = Boolean(
  siteOrigin && process.env.SITE_INDEXABLE !== "false",
);

export function publicMetadata(
  title: string,
  description: string,
  path: string,
  noIndex = false,
): Metadata {
  const url = siteOrigin ? new URL(path, siteOrigin).href : undefined;
  return {
    title,
    description,
    alternates: url ? { canonical: url } : undefined,
    openGraph: {
      title,
      description,
      url,
      type: "website",
      siteName: "F5 Academy",
      images: siteOrigin
        ? [
            {
              url: new URL("/academy-social.jpg", siteOrigin).href,
              width: 1200,
              height: 630,
              alt: "Coding workspace at dusk",
            },
          ]
        : undefined,
    },
    twitter: {
      card: "summary_large_image",
      title,
      description,
      images: siteOrigin
        ? [new URL("/academy-social.jpg", siteOrigin).href]
        : undefined,
    },
    robots:
      noIndex || !siteIndexable
        ? { index: false, follow: !noIndex }
        : undefined,
  };
}

export const publicRoutes = [
  "/",
  "/courses/",
  "/learning-paths/",
  "/projects/",
  "/career-development/",
  "/about/",
  "/about/f5-coders/",
  "/workshops-internships/",
  "/contact/",
  "/faq/",
  "/privacy/",
  "/terms/",
  "/refund-policy/",
];
