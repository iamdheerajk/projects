"use client";

import {
  useCallback,
  useEffect,
  useRef,
  useState,
  type RefObject,
} from "react";
import {
  staffDownload,
  staffWrite,
} from "@/features/marketing/services/public-api";
import type { Progress } from "@/features/student/data";

export type Completion = {
  content_done: boolean;
  video_percent: number;
  required_video_percent: number;
  duration_seconds: number;
  pass_score: number;
  quizzes: { id: number; title: string; best_score: number | null }[];
  tasks: {
    id: number;
    title: string;
    kind: string;
    instructions: string;
    due_at: string | null;
    submission_status: string | null;
    approval_required: boolean | number;
    submission_open: boolean;
  }[];
  checks_done: boolean;
  tasks_done: boolean;
};

type Start = {
  session_id: number;
  sequence: number;
  csrf_token: string;
  closed: boolean;
};
type Save = {
  accepted: boolean;
  closed: boolean;
  progress: Progress;
  position_seconds?: number;
  completion?: Completion;
};
type Interval = [number, number];
type Command = { end?: boolean; complete?: boolean };
type Session = {
  send: (command?: Command, keepalive?: boolean) => Promise<void>;
};

function merge(ranges: Interval[]): Interval[] {
  const merged: Interval[] = [];
  for (const [start, end] of [...ranges].sort((a, b) => a[0] - b[0])) {
    const last = merged.at(-1);
    if (last && start <= last[1]) last[1] = Math.max(last[1], end);
    else merged.push([start, end]);
  }
  return merged;
}

export function useLessonSync(
  id: number,
  video: RefObject<HTMLVideoElement | null>,
  onSave: (data: Save) => void,
) {
  const update = useRef(onSave);
  const control = useRef<Session>(null);
  const [status, setStatus] = useState("Connecting progress…");
  const [revision, setRevision] = useState(0);
  useEffect(() => {
    update.current = onSave;
  }, [onSave]);

  useEffect(() => {
    let disposed = false;
    let running = false;
    let closing = false;
    let pendingCommand: Command | undefined;
    let grant: Start | undefined;
    let sequence = 0;
    let ranges: Interval[] = [];
    let inFlightRanges: Interval[] = [];
    let observed = 0;
    let visible = document.hidden ? null : performance.now();
    let sample: { time: number; wall: number } | null = null;
    const player = video.current;
    const endpoint = staffDownload(`/student/lessons/${id}/progress`);

    function record(lastFrame = false) {
      if (
        !player ||
        document.hidden ||
        (!lastFrame && player.paused && !sample) ||
        player.seeking
      ) {
        sample = null;
        return;
      }
      const wall = performance.now();
      const time = Math.round(player.currentTime * 1000);
      if (
        sample &&
        time > sample.time &&
        time - sample.time <= (wall - sample.wall) * 2.1 + 120
      ) {
        ranges = merge([...ranges, [sample.time, time]]).slice(0, 40);
      }
      sample = { time, wall };
    }

    function collect() {
      record();
    }

    function stopSample() {
      sample = null;
    }

    function countVisible() {
      const now = performance.now();
      if (visible !== null) observed += now - visible;
      visible = document.hidden ? null : now;
    }

    async function send(command: Command = {}, keepalive = false) {
      if (!grant || !endpoint || grant.closed || closing) return;
      if (running && !keepalive) {
        if (command.complete || command.end) pendingCommand = command;
        return;
      }
      if (command.end && keepalive) closing = true;
      if (!keepalive) running = true;
      countVisible();
      const batch = keepalive
        ? merge([...inFlightRanges, ...ranges]).slice(0, 40)
        : ranges;
      if (!keepalive) {
        ranges = [];
        inFlightRanges = batch;
      }
      const sent = ++sequence;
      const seconds = Math.min(35, Math.floor(observed / 1000));
      if (!keepalive) observed = 0;
      try {
        const response = await fetch(endpoint, {
          method: "POST",
          credentials: "include",
          cache: "no-store",
          keepalive,
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": grant.csrf_token,
          },
          body: JSON.stringify({
            session_id: grant.session_id,
            sequence: sent,
            position_seconds: Math.min(
              86400,
              Math.max(0, Math.floor(player?.currentTime ?? 0)),
            ),
            active_seconds: seconds,
            intervals: batch,
            ...command,
          }),
          ...(keepalive ? {} : { signal: AbortSignal.timeout(8000) }),
        });
        if (!response.ok) {
          if (response.status === 422 && !keepalive) {
            setStatus(
              "Some watch time couldn’t be saved. Keep studying to continue tracking.",
            );
            return;
          }
          throw new Error("Progress unavailable");
        }
        const { data } = (await response.json()) as { data: Save };
        if (disposed || sent !== sequence) return;
        grant.closed = data.closed;
        update.current(data);
        setStatus(
          data.closed
            ? command.end
              ? "Progress saved"
              : "Study session ended"
            : "Progress saved",
        );
      } catch {
        if (!keepalive) ranges = merge([...batch, ...ranges]).slice(0, 40);
        if (!disposed && !keepalive)
          setStatus("Couldn’t sync progress. Your next update will retry.");
      } finally {
        if (!keepalive) {
          running = false;
          inFlightRanges = [];
          if (pendingCommand && !disposed) {
            const queued = pendingCommand;
            pendingCommand = undefined;
            void send(queued);
          }
        }
      }
    }

    control.current = { send };
    const key = crypto.randomUUID();
    async function start() {
      for (let attempt = 0; attempt < 2; attempt++) {
        try {
          const started = await staffWrite<Start>(
            `/student/lessons/${id}/start`,
            { client_key: key },
          );
          if (disposed) return;
          grant = started;
          sequence = started.sequence;
          setStatus(
            started.closed ? "Study session ended" : "Progress sync is on",
          );
          return;
        } catch {
          if (disposed) return;
        }
      }
      setStatus("Couldn’t start progress sync");
    }
    void start();

    function visibility() {
      countVisible();
      if (document.hidden) {
        stopSample();
        void send({}, true);
      }
    }

    function pagehide(event: PageTransitionEvent) {
      void send({ end: !event.persisted }, true);
    }

    function pause() {
      record(true);
      stopSample();
      if (!document.hidden) void send();
    }

    const ticker = window.setInterval(() => {
      if (!document.hidden) void send();
    }, 20_000);
    player?.addEventListener("timeupdate", collect);
    player?.addEventListener("playing", collect);
    player?.addEventListener("seeking", stopSample);
    player?.addEventListener("waiting", stopSample);
    player?.addEventListener("pause", pause);
    player?.addEventListener("ended", pause);
    document.addEventListener("visibilitychange", visibility);
    window.addEventListener("pagehide", pagehide);
    return () => {
      disposed = true;
      control.current = null;
      clearInterval(ticker);
      player?.removeEventListener("timeupdate", collect);
      player?.removeEventListener("playing", collect);
      player?.removeEventListener("seeking", stopSample);
      player?.removeEventListener("waiting", stopSample);
      player?.removeEventListener("pause", pause);
      player?.removeEventListener("ended", pause);
      document.removeEventListener("visibilitychange", visibility);
      window.removeEventListener("pagehide", pagehide);
      void send({ end: true }, true);
    };
  }, [id, revision, video]);

  const save = useCallback(
    (command?: Command) => control.current?.send(command),
    [],
  );
  function reconnect() {
    setStatus("Connecting progress…");
    setRevision((value) => value + 1);
  }
  return { status, save, reconnect };
}
