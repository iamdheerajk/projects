"use client";

import Link from "next/link";
import { useRef, useState, type FormEvent } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { Button, Field } from "@/components/ui/controls";
import { staffWrite } from "@/features/marketing/services/public-api";
import { failure } from "@/features/student/data";

export type Price = {
  subtotal_minor: number;
  discount_minor: number;
  total_minor: number;
  currency: string;
  coupon: string | null;
  access_days: number | null;
  order_id?: number;
};

export type PaymentOrder = Omit<Price, "access_days" | "order_id"> & {
  id: number;
  status: string;
  mode: string;
  reference: string;
  created_at: string;
  course: { course_title: string; slug: string; access_days: number | null };
  checkout: { key: string; order_id: string } | null;
  can_refresh: boolean;
  can_cancel: boolean;
  payments: {
    external_id: string;
    status: string;
    amount: string | number;
    created_at: string;
  }[];
  refunds: {
    external_id: string;
    amount: string | number;
    created_at: string;
  }[];
  refund_requests: {
    id: number;
    status: string;
    amount_minor: number | null;
    reason: string;
    decision: string | null;
    created_at: string;
  }[];
};

type Callback = {
  razorpay_order_id: string;
  razorpay_payment_id: string;
  razorpay_signature: string;
};
type GatewayOptions = {
  key: string;
  order_id: string;
  amount: number;
  currency: string;
  name: string;
  description: string;
  handler: (response: Callback) => void;
  modal: { ondismiss: () => void };
};
type Gateway = new (options: GatewayOptions) => {
  open: () => void;
  on: (event: string, handler: () => void) => void;
};
let loader: Promise<Gateway> | undefined;

export function cash(currency: string, minor: number) {
  return new Intl.NumberFormat(undefined, {
    style: "currency",
    currency,
  }).format(minor / 100);
}

export function label(status: string) {
  return (
    (
      {
        created: "Awaiting checkout setup",
        pending: "Payment pending",
        failed: "Payment failed",
        paid: "Paid",
        cancelled: "Checkout cancelled",
        refunded: "Refunded",
        partially_refunded: "Partially refunded",
        requested: "Awaiting review",
        sending: "Awaiting provider confirmation",
        processing: "Refund processing",
        processed: "Refund processed",
        denied: "Request declined",
      } as Record<string, string>
    )[status] ?? status
  );
}

function loadCheckout(): Promise<Gateway> {
  const current = () => (window as Window & { Razorpay?: Gateway }).Razorpay;
  const already = current();
  if (already) return Promise.resolve(already);
  loader ??= new Promise<Gateway>((resolve, reject) => {
    const script = document.createElement("script");
    script.src = "https://checkout.razorpay.com/v1/checkout.js";
    script.async = true;
    const timer = window.setTimeout(() => fail(), 12000);
    function fail() {
      clearTimeout(timer);
      script.remove();
      reject(new Error("Razorpay Checkout could not load. Try again."));
    }
    script.onload = () => {
      clearTimeout(timer);
      const gateway = current();
      if (gateway) resolve(gateway);
      else fail();
    };
    script.onerror = fail;
    document.head.append(script);
  }).catch((error) => {
    loader = undefined;
    throw error;
  });
  return loader;
}

export function Amounts({
  price,
}: {
  price: Pick<
    Price,
    "currency" | "subtotal_minor" | "discount_minor" | "total_minor" | "coupon"
  >;
}) {
  return (
    <dl className="commerce-amounts">
      <div>
        <dt>Course price</dt>
        <dd>{cash(price.currency, price.subtotal_minor)}</dd>
      </div>
      {price.discount_minor > 0 && (
        <div>
          <dt>Discount {price.coupon && `(${price.coupon})`}</dt>
          <dd>−{cash(price.currency, price.discount_minor)}</dd>
        </div>
      )}
      <div>
        <dt>Total</dt>
        <dd>{cash(price.currency, price.total_minor)}</dd>
      </div>
    </dl>
  );
}

export function PaymentControls({
  order,
  updated,
  allowCancel = false,
}: {
  order: PaymentOrder;
  updated: (order: PaymentOrder) => void;
  allowCancel?: boolean;
}) {
  const client = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState("");
  const [error, setError] = useState("");
  const callbackPending = useRef(false);
  async function send(path: string, payload: Record<string, unknown>) {
    setBusy(true);
    setError("");
    try {
      const result = await staffWrite<PaymentOrder>(
        `/student/orders/${order.id}/${path}`,
        payload,
      );
      updated(result);
      if (["paid", "partially_refunded", "refunded"].includes(result.status)) {
        void client.invalidateQueries({ queryKey: ["student"] });
      }
      return result;
    } catch (problem) {
      setError(failure(problem));
    } finally {
      setBusy(false);
    }
  }

  async function open() {
    if (!order.checkout || busy) return;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const Razorpay = await loadCheckout();
      const popup = new Razorpay({
        ...order.checkout,
        amount: order.total_minor,
        currency: order.currency,
        name: "F5 Academy",
        description: order.course.course_title,
        handler: (value) => {
          if (callbackPending.current) return;
          callbackPending.current = true;
          setNotice("Checking payment with Razorpay.");
          void send("verify", {
            razorpay_order_id: value.razorpay_order_id,
            razorpay_payment_id: value.razorpay_payment_id,
            razorpay_signature: value.razorpay_signature,
          })
            .then((result) => {
              setNotice(
                result?.status === "paid"
                  ? "Payment verified."
                  : "Check payment status before trying again.",
              );
            })
            .finally(() => {
              callbackPending.current = false;
            });
        },
        modal: {
          ondismiss: () => {
            if (!callbackPending.current) {
              setNotice(
                "Checkout closed. Your order is available in Purchase history.",
              );
              setBusy(false);
            }
          },
        },
      });
      popup.on("payment.failed", () => {
        setNotice(
          "Razorpay reported a failed attempt. Check payment status or retry this order.",
        );
      });
      popup.open();
    } catch (problem) {
      setError(
        problem instanceof Error ? problem.message : "Checkout could not open.",
      );
      setBusy(false);
    }
  }

  return (
    <div className="content-stack">
      <p role="status">
        {label(order.status)}
        {order.mode === "test" && " · Razorpay test mode"}
      </p>
      <div className="staff-actions">
        {order.checkout && (
          <Button disabled={busy} onClick={() => void open()}>
            Pay {cash(order.currency, order.total_minor)} with Razorpay
          </Button>
        )}
        {order.can_refresh && (
          <Button
            variant="secondary"
            disabled={busy}
            onClick={() => {
              setNotice("");
              void send("reconcile", {}).then((result) => {
                if (result)
                  setNotice(`Latest status: ${label(result.status)}.`);
              });
            }}
          >
            Check payment status
          </Button>
        )}
      </div>
      {allowCancel && order.can_cancel && (
        <details>
          <summary>Cancel checkout</summary>
          <form
            className="content-stack"
            onSubmit={(event) => {
              event.preventDefault();
              void send("cancel", { confirm: true });
            }}
          >
            <label className="check-label">
              <input type="checkbox" required /> Confirm checkout cancellation
            </label>
            <p className="ui-hint">
              Any payment already captured by Razorpay still applies to this
              order.
            </p>
            <div>
              <Button variant="secondary" type="submit" disabled={busy}>
                Confirm cancellation
              </Button>
            </div>
          </form>
        </details>
      )}
      {notice && <p role="status">{notice}</p>}
      {error && (
        <p role="alert" className="ui-field-error">
          {error}
        </p>
      )}
    </div>
  );
}

export function CourseCheckout({ slug }: { slug: string }) {
  const [coupon, setCoupon] = useState("");
  const [quote, setQuote] = useState<Price>();
  const [order, setOrder] = useState<PaymentOrder>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const request = useRef<{ code: string | null; key: string }>(null);
  const path = `/student/checkout/${encodeURIComponent(slug)}`;
  async function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      setQuote(
        await staffWrite<Price>(`${path}/quote`, {
          coupon: coupon.trim() || null,
        }),
      );
    } catch (problem) {
      setError(failure(problem));
    } finally {
      setBusy(false);
    }
  }

  async function place() {
    if (!quote) return;
    setBusy(true);
    setError("");
    const code = quote.coupon;
    if (request.current?.code !== code)
      request.current = { code, key: crypto.randomUUID() };
    try {
      setOrder(
        await staffWrite<PaymentOrder>(`${path}/order`, {
          coupon: code,
          request_key: request.current.key,
        }),
      );
    } catch (problem) {
      setError(failure(problem));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="content-stack">
      {order ? (
        <>
          <Amounts price={order} />
          <PaymentControls order={order} updated={setOrder} />
          <Link
            className="text-link"
            href={`/student/orders/?order=${order.id}`}
          >
            View order details
          </Link>
        </>
      ) : (
        <>
          <form
            className="content-stack"
            onSubmit={(event) => void apply(event)}
          >
            <Field
              id="checkout-coupon"
              label="Coupon code (optional)"
              maxLength={40}
              value={coupon}
              onChange={(event) => {
                setCoupon(event.target.value);
                setQuote(undefined);
              }}
            />
            <div>
              <Button type="submit" variant="secondary" disabled={busy}>
                Review total
              </Button>
            </div>
          </form>
          {quote && (
            <>
              <Amounts price={quote} />
              <p>
                {quote.access_days
                  ? `${quote.access_days} days of access after payment verification`
                  : "Lifetime access"}{" "}
                · One-time payment
              </p>
              {quote.order_id && (
                <p className="ui-hint">
                  Your existing order keeps its original price.
                </p>
              )}
              <p className="ui-hint">
                <Link className="text-link" href="/refund-policy/">
                  Read the refund policy
                </Link>
              </p>
              <div>
                <Button disabled={busy} onClick={() => void place()}>
                  {quote.order_id ? "Resume checkout" : "Create order"}
                </Button>
              </div>
            </>
          )}
        </>
      )}
      {error && (
        <p role="alert" className="ui-field-error">
          {error}
        </p>
      )}
    </div>
  );
}
