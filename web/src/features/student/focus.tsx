"use client";

import { Suspense } from "react";
import { useSearchParams } from "next/navigation";
import { Skeleton } from "@/components/ui/data";
import { LearningLesson } from "@/features/learning/lesson";
import { FocusTimer } from "@/features/learning/timer";

function FocusContent() {
  const lesson = useSearchParams().get("lesson");
  return lesson && /^[1-9]\d{0,11}$/.test(lesson) ? (
    <LearningLesson key={lesson} id={Number(lesson)} />
  ) : (
    <FocusTimer />
  );
}

export function FocusZone() {
  return (
    <Suspense fallback={<Skeleton label="Loading your Focus Zone" />}>
      <FocusContent />
    </Suspense>
  );
}
