"use client";

import { useEffect, useRef, useState, type RefObject } from "react";
import { Button, Dropdown } from "@/components/ui/controls";
import {
  staffRead,
  staffWrite,
} from "@/features/marketing/services/public-api";
import type Hls from "hls.js";

type Source = {
  kind: "file" | "hls";
  url: string;
  poster?: string;
  captions?: string;
  caption_language?: string;
  expires_at?: number;
};

export function VideoPlayer({
  path,
  samplePath,
  label,
  initialPosition = 0,
  elementRef,
}: {
  path: string;
  samplePath?: string;
  label: string;
  initialPosition?: number;
  elementRef?: RefObject<HTMLVideoElement | null>;
}) {
  const localRef = useRef<HTMLVideoElement>(null);
  const videoRef = elementRef ?? localRef;
  const pendingPosition = useRef(initialPosition);
  const shouldPlay = useRef(false);
  const engine = useRef<Hls>(null);
  const playbackRate = useRef(1);
  const selectedQuality = useRef(-1);
  const [source, setSource] = useState<Source>();
  const [status, setStatus] = useState("Authorizing video…");
  const [failure, setFailure] = useState("");
  const [revision, setRevision] = useState(0);
  const [levels, setLevels] = useState<number[]>([]);
  const [quality, setQuality] = useState(-1);

  useEffect(() => {
    let cancelled = false;
    let refresh: ReturnType<typeof setTimeout>;
    async function load(renewing = false) {
      try {
        const next = await staffRead<Source>(path);
        if (cancelled) return;
        const video = videoRef.current;
        if (renewing && video) {
          pendingPosition.current = video.currentTime;
          shouldPlay.current = !video.paused && !video.ended;
        }
        setSource(next);
        setFailure("");
        if (next.expires_at) {
          refresh = setTimeout(
            () => void load(true),
            Math.max(1000, next.expires_at * 1000 - Date.now() - 20_000),
          );
        }
      } catch {
        if (!cancelled) {
          setStatus("");
          setFailure("Video is unavailable. Check your access or try again.");
        }
      }
    }
    void load();
    return () => {
      cancelled = true;
      clearTimeout(refresh);
    };
  }, [path, revision, videoRef]);

  useEffect(() => {
    const video = videoRef.current;
    if (!video || !source) return;
    let disposed = false;
    let recoveries = 0;
    let startup: number | undefined;
    let requested: number | undefined;
    let waiting: number | undefined;
    let playing: number | undefined;
    let played = 0;
    let buffered = 0;
    const now = () => performance.now();
    function stopWaiting() {
      if (waiting !== undefined) buffered += now() - waiting;
      waiting = undefined;
    }
    function stopPlaying() {
      if (playing !== undefined) played += now() - playing;
      playing = undefined;
    }
    function sample(failed: boolean) {
      stopPlaying();
      stopWaiting();
      if (samplePath && (played > 0 || startup !== undefined || failed)) {
        void staffWrite(samplePath, {
          id: crypto.randomUUID(),
          startup_ms: startup === undefined ? null : Math.round(startup),
          played_ms: Math.round(played),
          buffering_ms: Math.round(buffered),
          failed,
        }).catch(() => {});
      }
      startup = undefined;
      played = 0;
      buffered = 0;
    }
    function fail() {
      sample(true);
      setStatus("");
      setFailure(
        "Playback stopped. Retry to continue from the current position.",
      );
    }
    function metadata() {
      if (!video) return;
      video.playbackRate = playbackRate.current;
      if (
        pendingPosition.current > 0 &&
        pendingPosition.current < video.duration
      )
        video.currentTime = pendingPosition.current;
      pendingPosition.current = 0;
      if (shouldPlay.current) {
        shouldPlay.current = false;
        void video.play().catch(() => {});
      }
      setStatus("");
    }
    function play() {
      requested = now();
    }
    function playingNow() {
      if (requested !== undefined) {
        startup = now() - requested;
        requested = undefined;
      }
      stopWaiting();
      playing ??= now();
      setStatus("");
    }
    function buffering() {
      if (video?.paused || video?.ended) return;
      if (!video?.seeking && playing !== undefined) waiting ??= now();
      stopPlaying();
      setStatus("Buffering…");
    }
    function pause() {
      stopPlaying();
      stopWaiting();
      setStatus("");
    }
    function finished() {
      pause();
      sample(false);
    }
    function seeking() {
      stopPlaying();
      stopWaiting();
    }
    const events = {
      loadedmetadata: metadata,
      play,
      playing: playingNow,
      waiting: buffering,
      seeking,
      pause,
      ended: finished,
      error: fail,
    };
    for (const [name, listener] of Object.entries(events))
      video.addEventListener(name, listener);
    window.addEventListener("pagehide", finished);
    async function attach() {
      if (!video || !source) return;
      if (
        source.kind === "file" ||
        video.canPlayType("application/vnd.apple.mpegurl")
      ) {
        video.src = source.url;
        return;
      }
      try {
        const { default: Engine } = await import("hls.js");
        if (disposed) return;
        if (!Engine.isSupported()) {
          fail();
          return;
        }
        const hls = new Engine({
          maxBufferLength: 24,
          maxMaxBufferLength: 36,
          backBufferLength: 30,
        });
        engine.current = hls;
        hls.on(Engine.Events.MANIFEST_PARSED, () => {
          setLevels(hls.levels.map((level) => level.height));
          if (
            selectedQuality.current >= 0 &&
            selectedQuality.current < hls.levels.length
          )
            hls.loadLevel = selectedQuality.current;
        });
        hls.on(Engine.Events.ERROR, (_, error) => {
          if (!error.fatal) return;
          const responseCode = error.response?.code;
          if (recoveries++ < 2 && responseCode !== 403) {
            if (error.type === Engine.ErrorTypes.NETWORK_ERROR) {
              setStatus("Reconnecting…");
              if (
                error.details === Engine.ErrorDetails.MANIFEST_LOAD_ERROR ||
                error.details === Engine.ErrorDetails.MANIFEST_LOAD_TIMEOUT
              ) {
                hls.loadSource(source.url);
              } else {
                hls.startLoad();
              }
              return;
            }
            if (error.type === Engine.ErrorTypes.MEDIA_ERROR) {
              hls.recoverMediaError();
              return;
            }
          }
          fail();
        });
        hls.loadSource(source.url);
        hls.attachMedia(video);
      } catch {
        if (!disposed) fail();
      }
    }
    void attach();
    return () => {
      disposed = true;
      window.removeEventListener("pagehide", finished);
      for (const [name, listener] of Object.entries(events))
        video.removeEventListener(name, listener);
      sample(false);
      engine.current?.destroy();
      engine.current = null;
      video.removeAttribute("src");
      video.load();
    };
  }, [source, samplePath, videoRef]);

  function retry() {
    pendingPosition.current =
      videoRef.current?.currentTime || pendingPosition.current;
    setSource(undefined);
    setLevels([]);
    selectedQuality.current = -1;
    setQuality(-1);
    setFailure("");
    setStatus("Reconnecting…");
    setRevision((value) => value + 1);
  }

  return (
    <div className="content-stack video-player">
      <video
        ref={videoRef}
        aria-label={label}
        controls
        playsInline
        preload="metadata"
        crossOrigin={source?.kind === "file" ? "use-credentials" : "anonymous"}
        poster={source?.poster}
      >
        {source?.captions && (
          <track
            kind="captions"
            label={
              source.caption_language === "und"
                ? "Captions"
                : source.caption_language
            }
            srcLang={source.caption_language}
            src={source.captions}
          />
        )}
      </video>
      <div className="staff-actions">
        <Dropdown
          id={`speed-${path}`}
          label="Playback speed"
          defaultValue="1"
          onChange={(event) => {
            playbackRate.current = Number(event.target.value);
            if (videoRef.current)
              videoRef.current.playbackRate = playbackRate.current;
          }}
        >
          {[0.5, 0.75, 1, 1.25, 1.5, 1.75, 2].map((rate) => (
            <option key={rate} value={rate}>
              {rate}×
            </option>
          ))}
        </Dropdown>
        {source?.kind === "hls" && levels.length > 1 && (
          <Dropdown
            id={`quality-${path}`}
            label="Video quality"
            value={quality}
            onChange={(event) => {
              const selected = Number(event.target.value);
              selectedQuality.current = selected;
              if (engine.current) engine.current.currentLevel = selected;
              setQuality(selected);
            }}
          >
            <option value={-1}>Auto</option>
            {levels.map((height, index) => (
              <option key={index} value={index}>
                {height}p
              </option>
            ))}
          </Dropdown>
        )}
      </div>
      {status && <p role="status">{status}</p>}
      {failure && (
        <div className="staff-actions">
          <p role="alert" className="ui-field-error">
            {failure}
          </p>
          <Button variant="secondary" onClick={retry}>
            Retry video
          </Button>
        </div>
      )}
    </div>
  );
}

export function VideoPreview({ path }: { path: string }) {
  const [open, setOpen] = useState(false);
  return (
    <div className="content-stack">
      <div>
        <Button
          variant="secondary"
          aria-expanded={open}
          onClick={() => setOpen(!open)}
        >
          {open ? "Close video preview" : "Preview video"}
        </Button>
      </div>
      {open && <VideoPlayer path={path} label="Video preview" />}
    </div>
  );
}
