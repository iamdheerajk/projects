"use client";
import Link from "next/link";
import { useState } from "react";
import { Card } from "@/components/ui/data";
import { Button } from "@/components/ui/controls";
import { DeclareSkill } from "@/features/student/panels";
import {
  failure,
  QueryState,
  useStudent,
  useStudentMutation,
} from "@/features/student/data";
import {
  type Certificate,
  type Exhibit,
  type Profile,
  verifyUrl,
} from "./shared";
import { staffRead } from "@/features/marketing/services/public-api";

type Evidence = {
  title: string;
  level: string;
  score: string | number | null;
  feedback: string | null;
};
type Skill = Exhibit & {
  courses: string[];
  projects: string[];
  evidence: Evidence[];
};
type Passport = {
  skills: Skill[];
  practical: {
    title: string;
    description: string;
    feedback: string | null;
    score: number | string | null;
  }[];
  completed_courses: number;
  verified_skills: number;
  approved_evidence: number;
};

export function PassportPage() {
  const q = useStudent<Passport>("passport");
  return (
    <div className="content-stack">
      <h1>Skill passport</h1>
      <QueryState pending={q.isPending} error={q.error} retry={q.refetch} />
      {q.data && (
        <>
          <Card>
            <h2>Career readiness milestones</h2>
            <p>
              {q.data.completed_courses} completed courses ·{" "}
              {q.data.verified_skills} reviewer-verified skills ·{" "}
              {q.data.approved_evidence} permission-cleared project
              contributions
            </p>
            <p>
              Proficiency reflects the reviewer’s score on each assessed task.
            </p>
          </Card>
          {q.data.practical.length > 0 && (
            <Card>
              <h2>Practical project evidence</h2>
              <ul>
                {q.data.practical.map((work, i) => (
                  <li key={i}>
                    <strong>{work.title}</strong>
                    <p>{work.description}</p>
                    {work.score !== null && <p>Review score · {work.score}</p>}
                    {work.feedback && <blockquote>{work.feedback}</blockquote>}
                  </li>
                ))}
              </ul>
            </Card>
          )}
          {q.data.skills.length === 0 && (
            <p>
              Your skills will appear here as you complete courses, submit work
              or declare a skill.
            </p>
          )}
          {q.data.skills.map((s) => (
            <Card key={s.key}>
              <h2>{s.title}</h2>
              <p>{s.detail}</p>
              {s.courses.length > 0 && (
                <p>Related courses · {s.courses.join(", ")}</p>
              )}
              {s.projects.length > 0 && (
                <p>Related projects · {s.projects.join(", ")}</p>
              )}
              <ul>
                {s.evidence.map((e, i) => (
                  <li key={i}>
                    {e.title} · {e.level.replace("_", " ")}
                    {e.score !== null && <strong> · {e.score}/100</strong>}
                    {e.feedback && <blockquote>{e.feedback}</blockquote>}
                  </li>
                ))}
              </ul>
            </Card>
          ))}
        </>
      )}
      <DeclareSkill />
      <Link href="/student/portfolio/">Edit professional portfolio</Link>
    </div>
  );
}

export function CertificatesPage() {
  const q = useStudent<Certificate[]>("certificates");
  const [message, setMessage] = useState("");
  async function download(c: Certificate) {
    try {
      setMessage("Preparing PDF…");
      const live = await staffRead<Certificate>("/certificates/" + c.serial);
      if (live.status !== "Valid") {
        setMessage("Certificate revoked.");
        return;
      }
      await (await import("./download")).downloadCertificate(live);
      setMessage("PDF prepared.");
    } catch {
      setMessage("Could not prepare the PDF. Try again.");
    }
  }
  return (
    <div className="content-stack">
      <h1>Certificates</h1>
      <QueryState pending={q.isPending} error={q.error} retry={q.refetch} />
      {q.data?.length === 0 && (
        <p>Certificates appear here once issued for eligible completed work.</p>
      )}
      {q.data?.map((c) => (
        <Card key={c.serial}>
          <h2>{c.title}</h2>
          <p>
            {c.name} · Issued {c.issued_at.slice(0, 10)} ·{" "}
            {c.revoked_at ? "Revoked" : "Valid"}
          </p>
          <p>{c.serial}</p>
          <Link href={verifyUrl(c.serial)}>Verify certificate</Link>{" "}
          {!c.revoked_at && (
            <Button onClick={() => download(c)}>Download PDF</Button>
          )}
        </Card>
      ))}
      <p role="status">{message}</p>
    </div>
  );
}

type Editor = {
  profile:
    | (Profile & { public_id: string; published: boolean; selection: string[] })
    | null;
  choices: Exhibit[];
};
export function PortfolioEditor() {
  const q = useStudent<Editor>("portfolio");
  const save = useStudentMutation<Editor>();
  return (
    <div className="content-stack">
      <h1>Professional portfolio</h1>
      <QueryState pending={q.isPending} error={q.error} retry={q.refetch} />
      {q.data && (
        <form
          className="marketing-form staff-form content-stack"
          onSubmit={(e) => {
            e.preventDefault();
            const f = new FormData(e.currentTarget);
            save.mutate({
              path: "portfolio",
              values: {
                introduction: f.get("introduction"),
                education: f.get("education"),
                github: f.get("github"),
                linkedin: f.get("linkedin"),
                published: f.has("published"),
                selection: f.getAll("selection"),
              },
            });
          }}
        >
          <Card className="content-stack">
            <h2>Profile</h2>
            {(["introduction", "education"] as const).map((k) => (
              <label key={k}>
                {k === "introduction" ? "Profile introduction" : "Education"}
                <textarea
                  name={k}
                  maxLength={k === "education" ? 1000 : 1500}
                  defaultValue={q.data?.profile?.[k] ?? ""}
                />
              </label>
            ))}
            {(["github", "linkedin"] as const).map((k) => (
              <label key={k}>
                {k === "github" ? "GitHub" : "LinkedIn"} profile URL
                <input
                  type="url"
                  name={k}
                  defaultValue={q.data?.profile?.[k] ?? ""}
                />
              </label>
            ))}
          </Card>
          <Card>
            <h2>Evidence to share</h2>
            <p>
              Select the skills, achievements, certificates and approved project
              summaries to display.
            </p>
            {q.data.choices.map((c) => (
              <label key={c.key} className="block">
                <input
                  type="checkbox"
                  name="selection"
                  value={c.key}
                  defaultChecked={q.data?.profile?.selection.includes(c.key)}
                />{" "}
                {c.title} · {c.kind} · {c.detail}
              </label>
            ))}
          </Card>
          <Card>
            <h2>Visibility</h2>
            <p>
              Publishing shares your name, profile fields and selected evidence
              with anyone who has the link.
            </p>
            <label>
              <input
                name="published"
                type="checkbox"
                defaultChecked={q.data.profile?.published}
              />{" "}
              Publish my portfolio
            </label>
          </Card>
          <Button type="submit" disabled={save.isPending}>
            Save portfolio
          </Button>
          {save.error && <p role="alert">{failure(save.error)}</p>}
          {save.isSuccess && <p role="status">Portfolio saved.</p>}
          {q.data.profile?.published && (
            <Link href={"/portfolio/?id=" + q.data.profile.public_id}>
              View public portfolio
            </Link>
          )}
        </form>
      )}
    </div>
  );
}
