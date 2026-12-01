import { useCallback, useEffect, useRef, useState } from 'react';
import type { Pace } from './game';

export const IDLE_MS = 3500;

export type StepsOptions = {
  /** How many steps the reveal has (panels to scratch, hits to land, numbers to call...). */
  total: number;
  interactive: boolean;
  pace: Pace;
  /** Milliseconds before auto step n (0-based) fires. Comes from the plan, so replays match. */
  autoGap: (step: number) => number;
  /** Milliseconds from the last step to the reveal being complete (the final animation). */
  settle: number;
  onStart: () => void;
  onDone: () => void;
  idleMs?: number;
};

/**
 * The one state machine every stage is built on. A reveal is a fixed number of steps. Player input
 * can only do one thing: move to the next step sooner. It cannot skip a step, add one, repeat one
 * or change what a step shows. If the player does nothing for `idleMs`, the stage plays itself.
 * `onDone` fires exactly once.
 */
export function useSteps(o: StepsOptions) {
  const [step, setStep] = useState(0);
  const [idleAuto, setIdleAuto] = useState(false);
  const [touches, setTouches] = useState(0);
  const [done, setDone] = useState(false);
  const stepRef = useRef(0);
  const started = useRef(false);
  const finished = useRef(false);
  const cb = useRef(o);
  cb.current = o;

  const auto = !o.interactive || idleAuto;

  const advance = useCallback((count = 1): boolean => {
    const total = cb.current.total;
    if (stepRef.current >= total) return false;
    if (!started.current) {
      started.current = true;
      cb.current.onStart();
    }
    stepRef.current = Math.min(total, stepRef.current + Math.max(1, count));
    setStep(stepRef.current);
    return true;
  }, []);

  /** A player action that does not advance (e.g. a cosmetic tap). Resets the idle timer. */
  const touch = useCallback(() => setTouches((t) => t + 1), []);

  const act = useCallback(
    (count = 1) => {
      touch();
      return advance(count);
    },
    [advance, touch],
  );

  // Auto-play: replay, preview, reveal-all, or after the idle period.
  useEffect(() => {
    if (!auto || step >= o.total) return;
    const gap =
      o.pace === 'quick' ? 30 : o.pace === 'calm' ? Math.min(o.autoGap(step), 220) : o.autoGap(step);
    const t = setTimeout(() => advance(), Math.max(0, gap));
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [auto, step, o.total, o.pace, advance]);

  // Idle: nothing from the player for a while -> finish by ourselves (rule 4).
  useEffect(() => {
    if (auto || step >= o.total) return;
    const t = setTimeout(() => setIdleAuto(true), o.idleMs ?? IDLE_MS);
    return () => clearTimeout(t);
  }, [auto, step, touches, o.total, o.idleMs]);

  // Last step reached: let the final animation play, then report done, once.
  useEffect(() => {
    if (step < o.total || finished.current) return;
    const settle =
      o.pace === 'quick' ? Math.min(o.settle, 200) : o.pace === 'calm' ? Math.min(o.settle, 500) : o.settle;
    const t = setTimeout(() => {
      if (finished.current) return;
      finished.current = true;
      setDone(true);
      cb.current.onDone();
    }, settle);
    return () => clearTimeout(t);
  }, [step, o.total, o.pace, o.settle]);

  return { step, done, auto, started: step > 0, advance: act, touch };
}
