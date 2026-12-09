"use client";

import { useState } from "react";
import { Share2 } from "lucide-react";
import { Button } from "@/components/ui/controls";
import { emitConversion } from "../services/attribution";

export function ShareCourse({ slug, title }: { slug: string; title: string }) {
  const [message, setMessage] = useState("");
  const [manual, setManual] = useState("");

  async function share() {
    const url = new URL(`/courses/${slug}/`, window.location.origin).href;
    try {
      if (navigator.share) {
        await navigator.share({ title, url });
        setMessage("Share link opened.");
      } else {
        await navigator.clipboard.writeText(url);
        setMessage("Link copied.");
      }
      emitConversion("course_shared", { course_slug: slug });
    } catch (error) {
      if (error instanceof DOMException && error.name === "AbortError") return;
      setManual(url);
      setMessage("Copy the course link below.");
    }
  }

  return (
    <div className="share-course">
      <Button variant="secondary" onClick={share}>
        <Share2 size={17} aria-hidden /> Share course
      </Button>
      <p role="status" className="ui-hint">
        {message}
      </p>
      {manual && (
        <input
          className="ui-input"
          aria-label="Course link"
          value={manual}
          readOnly
          onFocus={(event) => event.currentTarget.select()}
        />
      )}
    </div>
  );
}
