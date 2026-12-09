import Link from "next/link";
import { StudentAnnouncements } from "@/features/student/announcements";
import { AccountStatus } from "@/features/marketing/components/forms";
import { ArrowRight } from "lucide-react";
import { Card, BarChart, ProgressBar } from "@/components/ui/data";
import { buttonClass } from "@/components/ui/controls";
import { Breadcrumbs } from "@/components/ui/navigation";

export default function StudentPage() {
  return (
    <>
      <Breadcrumbs
        items={[{ label: "Home", href: "/" }, { label: "Student dashboard" }]}
      />
      <div id="overview">
        <h1 className="page-title">Your learning workspace</h1>
        <p className="intro-copy">
          Preview a study plan and try a sample lesson.
        </p>
      </div>
      <AccountStatus />
      <StudentAnnouncements />
      <div className="workspace-grid" id="learning">
        <Card className="content-stack portal-accent">
          <div>
            <h2>Web foundations</h2>
            <p className="intro-copy">Next up: Structure a page with HTML</p>
          </div>
          <ProgressBar label="Sample learning progress" value={33} />
          <div>
            <Link href="/learn/" className={buttonClass()}>
              Open sample lesson <ArrowRight size={17} aria-hidden />
            </Link>
          </div>
        </Card>
        <Card>
          <BarChart
            title="Sample study activity"
            unit="minutes"
            values={[
              { label: "Mon", value: 25 },
              { label: "Tue", value: 40 },
              { label: "Wed", value: 15 },
              { label: "Thu", value: 30 },
              { label: "Fri", value: 20 },
            ]}
          />
        </Card>
      </div>
    </>
  );
}
