import { Card } from "@/components/ui/data";
import { Breadcrumbs } from "@/components/ui/navigation";

export default function LearningPage() {
  return (
    <div className="content-stack">
      <Breadcrumbs
        items={[
          { label: "Student dashboard", href: "/student/" },
          { label: "Sample lesson" },
        ]}
      />
      <div>
        <h1 className="page-title">Structure a page with HTML</h1>
        <p className="intro-copy">Web foundations · Sample lesson</p>
      </div>
      <Card className="content-stack">
        <h2>Start with a main heading</h2>
        <p>
          A clear heading tells readers and assistive technology where the page
          begins. Place the heading and introductory paragraph inside the main
          landmark.
        </p>
        <pre className="lesson-code" tabIndex={0} aria-label="Example HTML">
          <code>{`<main>\n  <h1>My first page</h1>\n  <p>Welcome to my project.</p>\n</main>`}</code>
        </pre>
        <p>
          <strong>Try it:</strong> Change the heading and paragraph to describe
          something you want to build.
        </p>
      </Card>
    </div>
  );
}
