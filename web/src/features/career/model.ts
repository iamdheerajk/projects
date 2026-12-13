export const categories = {
  resume: "Resume guidance",
  interview: "Interview preparation",
  linkedin: "LinkedIn profiles",
  github: "GitHub portfolios",
  communication: "Communication skills",
  etiquette: "Professional etiquette",
  industry: "Industry insights",
  roadmaps: "Technical roadmaps",
  internship: "Internship preparation",
  technical: "Technical tips",
  productivity: "Productivity",
};
export const kinds = {
  internship: "Internship",
  job: "Job",
  hackathon: "Hackathon",
  workshop: "Workshop",
  event: "Event",
  project: "Project opportunity",
};
export const audiences = {
  all: "All students",
  enrolled: "Students with active courses",
  career_interest: "Students who selected career as an interest",
};
export const resources = {
  course: "Course",
  skill: "Skill",
  assessment: "Assessment",
  project: "Project",
  milestone: "Professional milestone",
};
export const views = {
  guides: "Guides",
  reels: "Reels",
  opportunities: "Opportunity board",
  roadmaps: "Roadmaps",
};
export type View = keyof typeof views;
export type Step = {
  id: number;
  title: string;
  instructions: string;
  kind: keyof typeof resources;
  resource_id?: number | null;
  href?: string;
  done?: boolean;
};
export type Entry = {
  id: number;
  title: string;
  body?: string;
  description?: string;
  category?: keyof typeof categories;
  kind?: keyof typeof kinds;
  collection?: string;
  position?: number;
  audience?: keyof typeof audiences;
  status?: string;
  publish_at?: string;
  ready?: boolean;
  location?: string;
  compensation?: string;
  source_name?: string;
  source_url?: string;
  verified_at?: string;
  eligibility?: string;
  deadline?: string;
  duration_seconds?: number;
  bookmarked?: number | boolean;
  video_asset_id?: number;
  steps?: Step[];
};
export const studentPage = "/student/career/";
export const adminPage = "/admin/career/";
export const api = "/admin/career-studio";
export function localDate(value?: string) {
  if (!value) return "";
  const date = new Date(
    value.replace(" ", "T") + (value.includes("T") ? "" : "Z"),
  );
  return new Date(+date - date.getTimezoneOffset() * 60000)
    .toISOString()
    .slice(0, 16);
}
