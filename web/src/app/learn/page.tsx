"use client";

import { useSearchParams } from "next/navigation";
import { Suspense } from "react";
import { WorkspaceAccess } from "@/features/account/workspace-access";
import { StudentDataProvider } from "@/features/student/data";
import { LearningLesson } from "@/features/learning/lesson";
import { SampleLesson } from "@/features/learning/sample";
import { Skeleton } from "@/components/ui/data";

function Content() {
  const lesson = useSearchParams().get("lesson");
  if (!lesson) return <SampleLesson />;
  if (!/^[1-9]\d{0,11}$/.test(lesson))
    return <p>Choose a lesson from My Learning.</p>;
  return (
    <WorkspaceAccess portal="student">
      <StudentDataProvider>
        <LearningLesson key={lesson} id={Number(lesson)} />
      </StudentDataProvider>
    </WorkspaceAccess>
  );
}

export default function LearningPage() {
  return (
    <Suspense fallback={<Skeleton label="Loading lesson" />}>
      <Content />
    </Suspense>
  );
}
