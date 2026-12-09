import { Suspense } from "react";
import {
  CourseCards,
  PageIntro,
} from "@/features/marketing/components/content";
import { CatalogueResults } from "@/features/marketing/components/catalogue-results";
import { getCourses } from "@/features/marketing/services/catalogue";
import { publicMetadata } from "@/features/marketing/services/seo";

const description =
  "Explore project-based courses in web development, programming, design, and developer tools.";
export const metadata = publicMetadata(
  "Course catalogue | F5 Academy",
  description,
  "/courses/",
);

export default async function CoursesPage() {
  const courses = await getCourses();
  return (
    <div className="site-wrap marketing-page">
      <PageIntro title="Course catalogue" description={description} />
      <Suspense fallback={<CourseCards courses={courses} />}>
        <CatalogueResults courses={courses} />
      </Suspense>
    </div>
  );
}
