"use client";

import { useState } from "react";
import { Button } from "@/components/ui/controls";
import { Card } from "@/components/ui/data";
import {
  Feedback,
  Pager,
  useStaffAction,
  useStaffRead,
  type Page,
} from "@/features/admin/shared";

type Ticket = {
  id: number;
  subject: string;
  body: string;
  status: string;
  reply: string | null;
};

function Reply({ ticket, reload }: { ticket: Ticket; reload: () => void }) {
  const action = useStaffAction();
  return (
    <form
      className="content-stack"
      onSubmit={(event) => {
        event.preventDefault();
        void action.run(
          `/mentor/tickets/${ticket.id}/reply`,
          { reply: new FormData(event.currentTarget).get("reply") },
          reload,
        );
      }}
    >
      <label className="ui-field">
        <span>Reply to the student</span>
        <textarea
          name="reply"
          className="ui-input"
          rows={4}
          maxLength={6000}
          required
        />
      </label>
      <div>
        <Button type="submit" disabled={action.busy}>
          Send reply
        </Button>
      </div>
      <Feedback error={action.error} message={action.message} />
    </form>
  );
}

export function MentorInbox() {
  const [page, setPage] = useState(1);
  const list = useStaffRead<Page<Ticket>>(`/mentor/tickets?page=${page}`);
  return (
    <section className="content-stack">
      <h1 className="page-title">Lesson support inbox</h1>
      <div>
        <Button variant="secondary" onClick={list.reload}>
          Refresh questions
        </Button>
      </div>
      <Feedback error={list.error} />
      {list.loading && <p role="status">Loading lesson questions…</p>}
      {list.data?.data.length === 0 && !list.loading && (
        <p>No lesson questions.</p>
      )}
      {list.data?.data.map((ticket) => (
        <Card className="content-stack" key={ticket.id}>
          <h2>{ticket.subject}</h2>
          <p className="student-player-text">{ticket.body}</p>
          {ticket.status === "open" ? (
            <Reply ticket={ticket} reload={list.reload} />
          ) : (
            <div className="content-stack">
              <h3>Reply sent</h3>
              <p className="student-player-text">{ticket.reply}</p>
            </div>
          )}
        </Card>
      ))}
      {list.data && <Pager page={list.data} change={setPage} />}
    </section>
  );
}
