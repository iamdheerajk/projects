"use client";

import { Button } from "@/components/ui/controls";
import { State } from "@/components/ui/data";

export default function ErrorPage({ reset }: { reset: () => void }) {
  return (
    <main id="content" tabIndex={-1} className="focus-content content-stack">
      <h1 className="page-title">This page couldn’t load</h1>
      <State
        title="Something went wrong"
        error
        action={<Button onClick={reset}>Try again</Button>}
      >
        Reload the page if the problem continues.
      </State>
    </main>
  );
}
