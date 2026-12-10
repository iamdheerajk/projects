"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense, useRef, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { Button } from "@/components/ui/controls";
import { Card, Skeleton } from "@/components/ui/data";
import { staffWrite } from "@/features/marketing/services/public-api";
import {
  dateTime,
  failure,
  links,
  QueryState,
  StudentPager,
  useStudent,
  type Page,
} from "@/features/student/data";
import {
  Amounts,
  cash,
  label,
  PaymentControls,
  type PaymentOrder,
} from "./checkout";

function History() {
  const [page, setPage] = useState(1);
  const query = useStudent<Page<PaymentOrder>>("orders", `?page=${page}`);
  return (
    <section className="content-stack">
      <h1 className="page-title">Purchase history</h1>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {query.data?.data.map((order) => (
        <Card className="staff-actions commerce-order" key={order.id}>
          <div>
            <h2>{order.course.course_title}</h2>
            <p className="ui-hint">
              {dateTime(order.created_at)} · {label(order.status)}
              {order.mode === "test" && " · Test mode"}
            </p>
          </div>
          <strong>{cash(order.currency, order.total_minor)}</strong>
          <Link
            className="text-link"
            href={`/student/orders/?order=${order.id}`}
          >
            View order
          </Link>
        </Card>
      ))}
      {query.data?.data.length === 0 && (
        <Card className="content-stack">
          <p>You have no course purchases yet.</p>
          <Link className="text-link" href={links.explore}>
            Explore courses
          </Link>
        </Card>
      )}
      {query.data && <StudentPager page={query.data} change={setPage} />}
    </section>
  );
}

function Detail({ id }: { id: number }) {
  const query = useStudent<PaymentOrder>(`orders/${id}`, "", true);
  const client = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const refundKey = useRef<{ reason: string; key: string }>(null);
  const order = query.data;
  const paid = order?.payments.find((item) => item.status === "captured");
  const openRequest = order?.refund_requests.some((item) =>
    ["requested", "sending", "processing"].includes(item.status),
  );
  function update(value: PaymentOrder) {
    client.setQueryData(["student", `orders/${id}`, ""], value);
    void client.invalidateQueries({ queryKey: ["student", "orders"] });
  }
  async function refund(reason: string) {
    setBusy(true);
    setError("");
    try {
      if (refundKey.current?.reason !== reason)
        refundKey.current = { reason, key: crypto.randomUUID() };
      update(
        await staffWrite<PaymentOrder>(`/student/orders/${id}/refunds`, {
          reason,
          request_key: refundKey.current.key,
        }),
      );
      refundKey.current = null;
    } catch (problem) {
      setError(failure(problem));
    } finally {
      setBusy(false);
    }
  }
  return (
    <div className="content-stack">
      <Link className="text-link commerce-print-hide" href="/student/orders/">
        Back to purchase history
      </Link>
      <QueryState
        pending={query.isPending}
        error={query.error}
        retry={() => void query.refetch()}
      />
      {order && (
        <>
          <Card className="content-stack commerce-receipt">
            <h1 className="page-title">
              {paid ? "F5 Academy purchase receipt" : "Course order"}
            </h1>
            <h2>{order.course.course_title}</h2>
            <p>
              {label(order.status)}
              {order.mode === "test" && " · Test mode"}
            </p>
            <p>Order reference {order.reference}</p>
            {paid && (
              <p>
                Payment {paid.external_id} · Verified{" "}
                {dateTime(paid.created_at)}
              </p>
            )}
            <Amounts price={order} />
            {order.refunds.length > 0 && (
              <div>
                <h3>Recorded refunds</h3>
                <ul className="student-list">
                  {order.refunds.map((item) => (
                    <li key={item.external_id}>
                      {cash(
                        order.currency,
                        Math.round(Number(item.amount) * 100),
                      )}{" "}
                      · {item.external_id} · {dateTime(item.created_at)}
                    </li>
                  ))}
                </ul>
              </div>
            )}
            {paid && (
              <div className="commerce-print-hide">
                <Button variant="secondary" onClick={() => window.print()}>
                  Print receipt
                </Button>
              </div>
            )}
          </Card>
          <div className="content-stack commerce-print-hide">
            <PaymentControls order={order} updated={update} allowCancel />
            {order.payments.length > 0 && (
              <Card className="content-stack">
                <h2>Payment attempts</h2>
                <ul className="student-list">
                  {order.payments.map((item) => (
                    <li key={item.external_id}>
                      {item.status === "captured"
                        ? "Captured"
                        : label(item.status)}{" "}
                      · {item.external_id} · {dateTime(item.created_at)}
                    </li>
                  ))}
                </ul>
              </Card>
            )}
            {["paid", "partially_refunded"].includes(order.status) && (
              <Link
                className="text-link"
                href={links.course(order.course.slug)}
              >
                Open course
              </Link>
            )}
            {order.refund_requests.length > 0 && (
              <Card className="content-stack">
                <h2>Refund requests</h2>
                {order.refund_requests.map((item) => (
                  <article className="learning-question" key={item.id}>
                    <strong>{label(item.status)}</strong>
                    <p className="student-player-text">{item.reason}</p>
                    {item.decision && (
                      <p className="student-player-text">{item.decision}</p>
                    )}
                  </article>
                ))}
              </Card>
            )}
            {["paid", "partially_refunded"].includes(order.status) &&
              !openRequest && (
                <Card className="content-stack">
                  <h2>Request a refund</h2>
                  <form
                    className="content-stack"
                    onSubmit={(event) => {
                      event.preventDefault();
                      void refund(
                        String(
                          new FormData(event.currentTarget).get("reason") ?? "",
                        ),
                      );
                    }}
                  >
                    <label className="ui-field">
                      <span>Reason for your request</span>
                      <textarea
                        name="reason"
                        className="ui-input"
                        required
                        minLength={5}
                        maxLength={2000}
                        rows={4}
                      />
                    </label>
                    <p className="ui-hint">
                      Billing reviews each request. Keep payment credentials and
                      card details private.
                    </p>
                    <div>
                      <Button type="submit" disabled={busy}>
                        Send refund request
                      </Button>
                    </div>
                  </form>
                  {error && (
                    <p role="alert" className="ui-field-error">
                      {error}
                    </p>
                  )}
                </Card>
              )}
          </div>
        </>
      )}
    </div>
  );
}

function Content() {
  const id = useSearchParams().get("order");
  return id && /^[1-9]\d{0,11}$/.test(id) ? (
    <Detail id={Number(id)} />
  ) : (
    <History />
  );
}

export function PurchaseHistory() {
  return (
    <Suspense fallback={<Skeleton label="Loading purchase history" />}>
      <Content />
    </Suspense>
  );
}
