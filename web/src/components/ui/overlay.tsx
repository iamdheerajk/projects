"use client";

import { useId, useRef, type KeyboardEvent, type ReactNode } from "react";
import { X } from "lucide-react";
import { tabbable } from "tabbable";
import { Button } from "./controls";

export function Overlay({
  trigger,
  title,
  children,
  drawer = false,
}: {
  trigger: ReactNode;
  title: string;
  children: ReactNode;
  drawer?: boolean;
}) {
  const dialog = useRef<HTMLDialogElement>(null);
  const titleId = useId();

  function wrapFocus(event: KeyboardEvent<HTMLDialogElement>) {
    if (event.key !== "Tab") return;
    const stops = tabbable(event.currentTarget);
    const first = stops.at(0);
    const last = stops.at(-1);
    const start = event.shiftKey ? first : last;
    const end = event.shiftKey ? last : first;
    if (end && document.activeElement === start) {
      event.preventDefault();
      end.focus();
    }
  }

  return (
    <>
      <Button
        variant="secondary"
        onClick={() => dialog.current?.showModal()}
        aria-haspopup="dialog"
      >
        {trigger}
      </Button>
      <dialog
        ref={dialog}
        onKeyDown={wrapFocus}
        aria-labelledby={titleId}
        className={drawer ? "ui-overlay ui-drawer" : "ui-overlay"}
      >
        <div className="ui-overlay-head">
          <h2 id={titleId}>{title}</h2>
          <form method="dialog">
            <Button variant="quiet" aria-label="Close" type="submit">
              <X size={20} aria-hidden />
            </Button>
          </form>
        </div>
        <div
          className="ui-overlay-body"
          onClick={
            drawer
              ? (event) => {
                  if (
                    event.target instanceof Element &&
                    event.target.closest("a[href]")
                  )
                    dialog.current?.close();
                }
              : undefined
          }
        >
          {children}
        </div>
      </dialog>
    </>
  );
}

export function Drawer(props: Omit<Parameters<typeof Overlay>[0], "drawer">) {
  return <Overlay {...props} drawer />;
}

export function Dialog(props: Omit<Parameters<typeof Overlay>[0], "drawer">) {
  return <Overlay {...props} />;
}
