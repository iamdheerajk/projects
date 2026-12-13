"use client";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import {
  publicRead,
  PublicApiError,
} from "@/features/marketing/services/public-api";
import { Card } from "@/components/ui/data";
import {
  type Certificate,
  type Exhibit,
  type Profile,
  Exhibits,
} from "./shared";

type Portfolio = Profile & { name: string; items: Exhibit[] };
export function PublicIdentity({ kind }: { kind: "verify" | "portfolio" }) {
  const id = useSearchParams().get("id") ?? "";
  return (
    <section className="site-wrap content-stack">
      <h1>
        {kind === "verify"
          ? "Certificate verification"
          : "Professional portfolio"}
      </h1>
      {kind === "verify" && (
        <form className="marketing-form" action="/verify/">
          <label>
            Certificate ID <input required name="id" defaultValue={id} />
          </label>{" "}
          <button type="submit">Verify</button>
        </form>
      )}
      {id ? (
        <RecordView key={kind + id} kind={kind} id={id} />
      ) : kind === "portfolio" ? (
        <p>Open the link shared by the portfolio owner.</p>
      ) : null}
    </section>
  );
}
function RecordView({
  kind,
  id,
}: {
  kind: "verify" | "portfolio";
  id: string;
}) {
  const [record, setRecord] = useState<Portfolio | Certificate | null>(null),
    [error, setError] = useState("");
  useEffect(() => {
    let live = true;
    publicRead<Portfolio | Certificate>(
      "/" +
        (kind === "verify" ? "certificates" : "portfolios") +
        "/" +
        encodeURIComponent(id),
    )
      .then((r) => {
        if (live) setRecord(r);
      })
      .catch((e) => {
        if (live)
          setError(
            e instanceof PublicApiError && e.status === 404
              ? "No public record found."
              : "Could not load this record. Please refresh to retry.",
          );
      });
    return () => {
      live = false;
    };
  }, [id, kind]);
  if (!record) return <p role="status">{error || "Checking record…"}</p>;
  if ("serial" in record)
    return (
      <Card className="content-stack">
        <strong>{record.status}</strong>
        <h2>{record.title}</h2>
        <p>Awarded to {record.name}</p>
        <p>
          Issued {record.issued_at} · {record.serial}
        </p>
      </Card>
    );
  return (
    <Card className="content-stack">
      <h2>{record.name}</h2>
      {record.introduction && <p>{record.introduction}</p>}
      {record.education && (
        <section>
          <h3>Education</h3>
          <p>{record.education}</p>
        </section>
      )}
      {record.github && <a href={record.github}>GitHub profile</a>}
      {record.linkedin && <a href={record.linkedin}>LinkedIn profile</a>}
      {record.items.length > 0 && (
        <section>
          <h3>Selected work and credentials</h3>
          <Exhibits items={record.items} />
        </section>
      )}
    </Card>
  );
}
