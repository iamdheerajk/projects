"use client";

import { useRef, useState } from "react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import { Card } from "@/components/ui/data";
import {
  Confirm,
  Feedback,
  Pager,
  StaffForm,
  TextArea,
  useStaffAction,
  useStaffRead,
  type Page,
} from "@/features/admin/shared";
import { cash, label } from "./checkout";

type Refund = {
  id: number;
  order_id: number;
  course_title: string;
  learner: string;
  mode: string;
  status: string;
  reason: string;
  decision: string | null;
  amount_minor: number | null;
  remaining_minor: number;
  currency: string;
};
type Coupon = {
  id: number;
  code: string;
  discount_type: string;
  amount: string;
  active: boolean | number;
  currency: string | null;
  max_redemptions: number | null;
  expires_at: string | null;
};
function toMinor(value: FormDataEntryValue | null) {
  const [whole, fraction = ""] = String(value ?? "").split(".");
  return Number(whole) * 100 + Number(fraction.padEnd(2, "0"));
}

function RefundCard({ row, reload }: { row: Refund; reload: () => void }) {
  const [decision, setDecision] = useState("approve");
  const action = useStaffAction();
  return (
    <Card className="content-stack">
      <h3>{row.course_title}</h3>
      <p className="ui-hint">
        {row.learner} · Order #{row.order_id} ·{" "}
        {row.mode === "test" ? "Test mode" : "Live"}
      </p>
      <p>
        <strong>{label(row.status)}</strong>
        {row.amount_minor !== null &&
          ` · ${cash(row.currency, row.amount_minor)}`}
      </p>
      <p className="student-player-text">{row.reason}</p>
      {row.decision && <p className="student-player-text">{row.decision}</p>}
      {row.status === "requested" && (
        <details className="learning-disclosure">
          <summary>Review refund request</summary>
          <p>
            Remaining refundable amount{" "}
            {cash(row.currency, row.remaining_minor)}
          </p>
          <StaffForm
            label={
              decision === "approve"
                ? "Approve and send refund"
                : "Decline request"
            }
            disabled={action.busy}
            onSave={(form) =>
              void action.run(
                `/admin/commerce/refunds/${row.id}`,
                {
                  action: decision,
                  confirm: form.get("confirm"),
                  decision: form.get("decision"),
                  ...(decision === "approve"
                    ? { amount_minor: toMinor(form.get("amount")) }
                    : {}),
                },
                reload,
              )
            }
          >
            <Dropdown
              id={`refund-action-${row.id}`}
              label="Decision"
              value={decision}
              onChange={(event) => setDecision(event.target.value)}
            >
              <option value="approve">Approve refund</option>
              <option value="deny">Decline request</option>
            </Dropdown>
            {decision === "approve" && (
              <Field
                id={`refund-amount-${row.id}`}
                name="amount"
                label={`Refund amount (${row.currency})`}
                type="number"
                step="0.01"
                min="0.01"
                max={(row.remaining_minor / 100).toFixed(2)}
                defaultValue={(row.remaining_minor / 100).toFixed(2)}
                required
              />
            )}
            <TextArea
              name="decision"
              label="Decision note for the learner"
              required
            />
            <Confirm>
              {decision === "approve"
                ? "Send this amount to Razorpay."
                : "Decline this refund request."}
            </Confirm>
          </StaffForm>
        </details>
      )}
      {["sending", "processing"].includes(row.status) && (
        <div>
          <Button
            variant="secondary"
            disabled={action.busy}
            onClick={() =>
              void action.run(
                `/admin/commerce/orders/${row.order_id}/reconcile`,
                {},
                reload,
              )
            }
          >
            Check Razorpay status
          </Button>
        </div>
      )}
      <Feedback error={action.error} message={action.message} />
    </Card>
  );
}

function RefundQueue() {
  const [page, setPage] = useState(1);
  const list = useStaffRead<Page<Refund>>(
    `/admin/commerce/refunds?page=${page}`,
  );
  return (
    <div className="content-stack">
      <h2>Refund requests</h2>
      <Feedback error={list.error} />
      {list.loading && <p role="status">Loading refund requests…</p>}
      {list.data?.data.length === 0 && <p>No refund requests.</p>}
      {list.data?.data.map((row) => (
        <RefundCard row={row} reload={list.reload} key={row.id} />
      ))}
      {list.data && <Pager page={list.data} change={setPage} />}
    </div>
  );
}

function CouponCard({
  coupon,
  reload,
}: {
  coupon: Coupon;
  reload: () => void;
}) {
  const action = useStaffAction();
  return (
    <Card className="content-stack">
      <h3>{coupon.code}</h3>
      <p>
        {coupon.discount_type === "fixed" && coupon.currency
          ? cash(coupon.currency, Math.round(Number(coupon.amount) * 100))
          : `${coupon.amount}%`}{" "}
        off · {coupon.active ? "Available" : "Disabled"}
      </p>
      {coupon.max_redemptions && (
        <p>Limit {coupon.max_redemptions} redemptions</p>
      )}
      {coupon.active ? (
        <details className="learning-disclosure">
          <summary>Disable coupon</summary>
          <StaffForm
            label="Disable coupon"
            disabled={action.busy}
            onSave={(form) =>
              void action.run(
                `/admin/commerce/coupons/${coupon.id}/disable`,
                { confirm: form.get("confirm") },
                reload,
              )
            }
          >
            <Confirm>Disable this code for new orders.</Confirm>
          </StaffForm>
        </details>
      ) : null}
      <Feedback error={action.error} message={action.message} />
    </Card>
  );
}

function Coupons() {
  const [type, setType] = useState("percent");
  const [page, setPage] = useState(1);
  const list = useStaffRead<Page<Coupon>>(
    `/admin/commerce/coupons?page=${page}`,
  );
  const action = useStaffAction();
  return (
    <div className="content-stack">
      <h2>Coupons</h2>
      <Card className="content-stack">
        <h3>Create a coupon</h3>
        <StaffForm
          label="Create coupon"
          disabled={action.busy}
          onSave={(form) =>
            void action.run(
              "/admin/commerce/coupons",
              {
                ...Object.fromEntries(form),
                discount_type: type,
              },
              list.reload,
            )
          }
        >
          <Field
            id="coupon-code"
            name="code"
            label="Coupon code"
            maxLength={40}
            required
          />
          <Dropdown
            id="coupon-type"
            label="Discount type"
            value={type}
            onChange={(event) => setType(event.target.value)}
          >
            <option value="percent">Percentage</option>
            <option value="fixed">Fixed amount</option>
          </Dropdown>
          <Field
            id="coupon-amount"
            name="amount"
            label={type === "percent" ? "Percentage" : "Amount"}
            type="number"
            min="0.01"
            max={type === "percent" ? "99.99" : "1000000"}
            step="0.01"
            required
          />
          {type === "fixed" && (
            <Dropdown id="coupon-currency" name="currency" label="Currency">
              {["INR", "USD", "EUR", "GBP"].map((currency) => (
                <option key={currency}>{currency}</option>
              ))}
            </Dropdown>
          )}
          <Field
            id="coupon-expiry"
            name="expires_at"
            label="Expiry (UTC, optional)"
            type="datetime-local"
          />
          <Field
            id="coupon-limit"
            name="max_redemptions"
            label="Redemption limit (optional)"
            type="number"
            min={1}
            max={100000}
          />
        </StaffForm>
        <Feedback error={list.error || action.error} message={action.message} />
      </Card>
      {list.data?.data.map((coupon) => (
        <CouponCard coupon={coupon} reload={list.reload} key={coupon.id} />
      ))}
      {list.data && <Pager page={list.data} change={setPage} />}
    </div>
  );
}

function Access() {
  const [mode, setMode] = useState("grant");
  const action = useStaffAction();
  const pending = useRef<{ fingerprint: string; key: string }>(null);
  return (
    <Card className="content-stack">
      <h2>Course access</h2>
      <StaffForm
        label={mode === "grant" ? "Grant access" : "Revoke access"}
        disabled={action.busy}
        onSave={(form) => {
          const values = { ...Object.fromEntries(form), action: mode };
          const fingerprint = JSON.stringify(values);
          if (pending.current?.fingerprint !== fingerprint)
            pending.current = { fingerprint, key: crypto.randomUUID() };
          void action.run(
            "/admin/commerce/access",
            { ...values, request_key: pending.current.key },
            () => {
              pending.current = null;
            },
          );
        }}
      >
        <Dropdown
          id="access-action"
          label="Action"
          value={mode}
          onChange={(event) => setMode(event.target.value)}
        >
          <option value="grant">Grant</option>
          <option value="revoke">Revoke</option>
        </Dropdown>
        <Field
          id="access-user"
          name="user_id"
          label="Learner ID"
          type="number"
          min={1}
          required
        />
        <Field
          id="access-course"
          name="course_id"
          label="Course ID"
          type="number"
          min={1}
          required
        />
        {mode === "grant" && (
          <Field
            id="access-days"
            name="access_days"
            label="Access days (blank for lifetime)"
            type="number"
            min={1}
            max={36500}
          />
        )}
        <Field
          id="access-reason"
          name="reason"
          label="Audit reason"
          minLength={5}
          maxLength={160}
          required
        />
        <Confirm>
          {mode === "grant"
            ? "Grant this learner access."
            : "Revoke all current access sources for this learner and course."}
        </Confirm>
      </StaffForm>
      <Feedback error={action.error} message={action.message} />
    </Card>
  );
}

function Reconciliation() {
  const action = useStaffAction();
  const [status, setStatus] = useState("");
  return (
    <Card className="content-stack">
      <h2>Reconcile an order</h2>
      <p>Check the local order against Razorpay for captures and refunds.</p>
      <StaffForm
        label="Reconcile order"
        disabled={action.busy}
        onSave={(form) => {
          setStatus("");
          void action.run<{ id: number; status: string }>(
            `/admin/commerce/orders/${Number(form.get("order"))}/reconcile`,
            {},
            (record) =>
              setStatus(`Order #${record.id} · ${label(record.status)}`),
          );
        }}
      >
        <Field
          id="reconcile-order"
          name="order"
          label="Order ID"
          type="number"
          min={1}
          required
        />
      </StaffForm>
      <Feedback error={action.error} message={status} />
    </Card>
  );
}

export function CommerceAdmin() {
  const [tab, setTab] = useState("refunds");
  return (
    <section className="content-stack">
      <h1 className="page-title">Commerce</h1>
      <nav aria-label="Commerce tools" className="staff-actions">
        {Object.entries({
          refunds: "Refund queue",
          coupons: "Coupons",
          access: "Course access",
          reconcile: "Reconciliation",
        }).map(([value, caption]) => (
          <Button
            key={value}
            variant={value === tab ? "primary" : "secondary"}
            aria-current={value === tab ? "page" : undefined}
            onClick={() => setTab(value)}
          >
            {caption}
          </Button>
        ))}
      </nav>
      {tab === "refunds" && <RefundQueue />}
      {tab === "coupons" && <Coupons />}
      {tab === "access" && <Access />}
      {tab === "reconcile" && <Reconciliation />}
    </section>
  );
}
