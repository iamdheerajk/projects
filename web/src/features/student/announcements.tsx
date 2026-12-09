"use client";

import { Card } from "@/components/ui/data";
import { useStaffRead } from "@/features/admin/shared";

export function StudentAnnouncements() {
  const { data, error } = useStaffRead<
    { id: number; title: string; body: string }[]
  >("/account/announcements");
  if (!data?.length && !error) return null;
  return (
    <Card className="content-stack">
      <h2>Academy announcements</h2>
      {error && <p role="status">Announcements are temporarily unavailable.</p>}
      {data?.map((item) => (
        <article key={item.id}>
          <h3>{item.title}</h3>
          <p className="whitespace-pre-wrap">{item.body}</p>
        </article>
      ))}
    </Card>
  );
}
