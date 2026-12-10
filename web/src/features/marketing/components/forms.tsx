"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { ArrowRight, CheckCircle2 } from "lucide-react";
import { Button, Dropdown, Field } from "@/components/ui/controls";
import {
  captureAttribution,
  emitConversion,
  type ConversionName,
} from "../services/attribution";
import {
  PublicApiError,
  readAccount,
  submitAccount,
  submitMarketing,
} from "../services/public-api";

const flows = {
  newsletter: {
    path: "/newsletter",
    action: "Subscribe",
    event: "newsletter_subscribed",
    success: "Your subscription request was received.",
  },
  contact: {
    path: "/enquiries",
    action: "Send enquiry",
    event: "contact_submitted",
    success: "Thank you. Your enquiry has been received.",
  },
  course: {
    path: "/course-interest",
    action: "Request course updates",
    event: "course_interest_submitted",
    success: "Your interest in this course has been recorded.",
  },
} satisfies Record<
  string,
  { path: string; action: string; success: string; event: ConversionName }
>;

const topics = [
  "Courses",
  "Projects",
  "Workshops",
  "Career development",
  "Privacy and billing",
  "Other",
];

function errorMessage(error: unknown, login = false) {
  if (error instanceof PublicApiError) {
    if (error.status === 422)
      return (
        Object.values(error.details ?? {}).flat()[0] ??
        "Check the form and try again."
      );
    if (error.status === 401 && login)
      return "The email or password is incorrect.";
    if (error.status === 419)
      return "The session expired. Try submitting the form again.";
    if (error.status === 429)
      return "Too many attempts. Wait a minute and try again.";
  }
  return "The service could not be reached. Try again shortly.";
}

export function MarketingForm({
  kind,
  course,
}: {
  kind: "newsletter" | "contact" | "course";
  course?: string;
}) {
  const flow = flows[kind];
  const [pending, setPending] = useState(false);
  const [success, setSuccess] = useState(false);
  const [error, setError] = useState("");

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending || success) return;
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    setError("");
    setPending(true);
    try {
      await submitMarketing(flow.path, {
        ...fields,
        ...(course ? { course_slug: course } : {}),
        attribution: captureAttribution(window.location),
      });
      setSuccess(true);
      emitConversion(flow.event, course ? { course_slug: course } : {});
    } catch (failure) {
      setError(errorMessage(failure));
    } finally {
      setPending(false);
    }
  }

  if (success)
    return (
      <div className="marketing-success" role="status">
        <CheckCircle2 size={20} aria-hidden /> {flow.success}
      </div>
    );

  return (
    <form
      onSubmit={onSubmit}
      aria-busy={pending}
      className={`marketing-form marketing-form--${kind}`}
    >
      {kind !== "newsletter" && (
        <Field
          id={`${kind}-name`}
          name="name"
          label={kind === "course" ? "Name (optional)" : "Your name"}
          autoComplete="name"
          required={kind === "contact"}
          maxLength={100}
          placeholder="Your name"
        />
      )}
      <Field
        id={`${kind}-email`}
        name="email"
        type="email"
        label="Email address"
        autoComplete="email"
        required
        maxLength={254}
        placeholder="you@example.com"
      />
      {kind === "contact" && (
        <>
          <Dropdown
            id="contact-topic"
            name="topic"
            label="What can we help with?"
            defaultValue=""
            required
          >
            <option value="" disabled>
              Choose a topic
            </option>
            {topics.map((topic) => (
              <option key={topic}>{topic}</option>
            ))}
          </Dropdown>
          <div className="ui-field">
            <label htmlFor="contact-message">Message</label>
            <textarea
              className="ui-input"
              id="contact-message"
              name="message"
              rows={5}
              maxLength={3000}
              required
              placeholder="Tell us what you’d like to know."
            />
          </div>
        </>
      )}
      {kind === "newsletter" && (
        <label className="check-label">
          <input type="checkbox" name="consent" value="yes" required />
          <span>Send me F5 Academy updates.</span>
        </label>
      )}
      <Button type="submit" disabled={pending}>
        {pending ? "Submitting…" : flow.action}
        <ArrowRight size={16} aria-hidden />
      </Button>
      {kind !== "newsletter" && (
        <p className="ui-hint">
          We’ll use your details to follow up.{" "}
          <Link className="text-link" href="/privacy/">
            Privacy policy
          </Link>
        </p>
      )}
      {error && (
        <p className="ui-field-error" role="alert">
          {error}
        </p>
      )}
    </form>
  );
}

export function AccountForm({ mode }: { mode: "login" | "register" }) {
  const register = mode === "register";
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState("");

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending) return;
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    setPending(true);
    setError("");
    try {
      const result = await submitAccount(mode, {
        ...fields,
        ...(register
          ? { academy_updates: fields.academy_updates === "yes" }
          : {}),
      });
      if (register) emitConversion("registration_completed");
      router.push(
        !register && result.verified ? "/account/" : "/verify-email/",
      );
    } catch (failure) {
      setError(errorMessage(failure, !register));
      setPending(false);
    }
  }

  return (
    <form onSubmit={onSubmit} aria-busy={pending} className="marketing-form">
      {register && (
        <Field
          id="account-name"
          name="name"
          label="Your name"
          autoComplete="name"
          required
          maxLength={100}
        />
      )}
      <Field
        id="account-email"
        name="email"
        type="email"
        label="Email address"
        autoComplete="email"
        required
        maxLength={254}
      />
      <Field
        id="account-password"
        name="password"
        type="password"
        label="Password"
        required
        minLength={register ? 12 : undefined}
        maxLength={72}
        autoComplete={register ? "new-password" : "current-password"}
        hint={register ? "Use at least 12 characters." : undefined}
      />
      {register && (
        <label className="check-label">
          <input type="checkbox" name="terms" value="yes" required />
          <span>
            I agree to the{" "}
            <Link className="text-link" href="/terms/">
              terms
            </Link>{" "}
            and have read the{" "}
            <Link className="text-link" href="/privacy/">
              privacy policy
            </Link>
            .
          </span>
        </label>
      )}
      {register && (
        <label className="check-label">
          <input type="checkbox" name="academy_updates" value="yes" />
          Receive welcome and course updates in the app
        </label>
      )}
      <Button type="submit" disabled={pending}>
        {pending ? "Please wait…" : register ? "Create account" : "Log in"}{" "}
        <ArrowRight size={16} aria-hidden />
      </Button>
      {error && (
        <p className="ui-field-error" role="alert">
          {error}
        </p>
      )}
    </form>
  );
}

export function AccountStatus() {
  const [account, setAccount] = useState<string | null>(null);
  const [signingOut, setSigningOut] = useState(false);
  const [error, setError] = useState("");
  useEffect(() => {
    let active = true;
    readAccount().then(
      (user) => {
        if (active) setAccount(user.name);
      },
      () => {},
    );
    return () => {
      active = false;
    };
  }, []);

  if (!account) return null;

  async function signOut() {
    setSigningOut(true);
    setError("");
    try {
      await submitAccount("logout");
      setAccount(null);
    } catch (failure) {
      setError(errorMessage(failure));
    } finally {
      setSigningOut(false);
    }
  }

  return (
    <div className="account-status">
      <span>
        Signed in as <strong>{account}</strong> ·{" "}
        <Link href="/account/" className="text-link">
          Account settings
        </Link>
      </span>
      <Button variant="secondary" disabled={signingOut} onClick={signOut}>
        Sign out
      </Button>
      {error && (
        <p className="ui-field-error" role="alert">
          {error}
        </p>
      )}
    </div>
  );
}
