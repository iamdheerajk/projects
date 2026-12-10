"use client";

import {
  QueryClient,
  QueryClientProvider,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import { useState, type ReactNode } from "react";
import { Button } from "@/components/ui/controls";
import { Skeleton, State } from "@/components/ui/data";
import {
  PublicApiError,
  staffRead,
  staffWrite,
} from "@/features/marketing/services/public-api";

export type Page<T> = {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
};
export type Progress = {
  completed: number;
  total: number;
  resume_lesson_id: number | null;
  started: boolean;
  completed_ids: number[];
};
export type Course = {
  id: number;
  slug: string;
  title: string;
  summary: string;
  difficulty: string;
  duration_minutes: number | null;
  price: string | number;
  currency: string;
};
export type Enrollment = {
  id: number;
  slug: string;
  title: string;
  summary: string;
  status: string;
  has_access: boolean;
  progress: Progress;
};
export type Row = {
  id: number;
  title: string;
  description?: string | null;
  body?: string | null;
  serial?: string;
  type?: string;
  kind?: string;
  level?: "self_declared" | "assessed" | "verified";
  created_at?: string;
  read_at?: string | null;
  due_at?: string | null;
  course_title?: string;
  instructions?: string;
  submission_status?: string | null;
  score?: string | null;
  feedback?: string | null;
};

export function StudentDataProvider({ children }: { children: ReactNode }) {
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: {
            staleTime: 45_000,
            retry: (count, error) =>
              count < 1 &&
              (!(error instanceof PublicApiError) ||
                error.status >= 500 ||
                error.status === 0),
          },
        },
      }),
  );
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

export function useStudent<T>(
  key: string,
  params = "",
  refreshOnMount = false,
) {
  return useQuery({
    queryKey: ["student", key, params],
    queryFn: () => staffRead<T>(`/student/${key}${params}`),
    ...(refreshOnMount ? { refetchOnMount: "always" as const } : {}),
  });
}

export function useStudentMutation<T>() {
  const query = useQueryClient();
  return useMutation({
    mutationFn: ({
      path,
      values = {},
    }: {
      path: string;
      values?: Record<string, unknown>;
    }) => staffWrite<T>(`/student/${path}`, values),
    onSuccess: () => {
      void query.invalidateQueries({ queryKey: ["student"] });
    },
  });
}

export function failure(error: unknown) {
  if (error instanceof PublicApiError) {
    const detail = Object.values(error.details ?? {}).flat()[0];
    if (detail) return detail;
    if (error.status === 403)
      return "Your account doesn’t have access to this content.";
    if (error.status === 404) return "This item is no longer available.";
    if (error.status === 409)
      return "This action isn’t available for the current record.";
    if (error.status === 429)
      return "Too many requests. Try again in a minute.";
  }
  return "Please try again in a moment.";
}

export function QueryState({
  pending,
  error,
  retry,
}: {
  pending: boolean;
  error: Error | null;
  retry: () => void;
}) {
  if (pending) return <Skeleton label="Loading learning content" />;
  if (error)
    return (
      <State
        title="Couldn’t load this page"
        error
        action={
          <Button variant="secondary" onClick={retry}>
            Try again
          </Button>
        }
      >
        {failure(error)}
      </State>
    );
  return null;
}

export function StudentPager({
  page,
  change,
}: {
  page: Page<unknown>;
  change: (page: number) => void;
}) {
  if (page.last_page <= 1) return null;
  return (
    <nav className="ui-pagination" aria-label="Pages">
      <Button
        variant="secondary"
        disabled={page.current_page <= 1}
        onClick={() => change(page.current_page - 1)}
      >
        Previous
      </Button>
      <span>
        Page {page.current_page} of {page.last_page}
      </span>
      <Button
        variant="secondary"
        disabled={page.current_page >= page.last_page}
        onClick={() => change(page.current_page + 1)}
      >
        Next
      </Button>
    </nav>
  );
}

export const links = {
  explore: "/student/explore/",
  library: "/student/library/",
  progress: "/student/progress/",
  focus: "/student/focus/",
  course: (slug: string) =>
    `/student/explore/?course=${encodeURIComponent(slug)}`,
  lesson: (id: number) => `/learn/?lesson=${id}`,
};

export function price(course: Course) {
  if (+course.price === 0) return "Free";
  return `${course.currency} ${Number(course.price).toFixed(2)}`;
}

export function dateTime(value: string) {
  return new Date(
    value.includes("T") ? value : value.replace(" ", "T") + "Z",
  ).toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });
}
