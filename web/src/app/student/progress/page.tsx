import type { Metadata } from "next";
import { LearningProgress } from "@/features/student/engagement";

export const metadata: Metadata = { title: "Learning progress" };

export default function Page() {
  return <LearningProgress />;
}
