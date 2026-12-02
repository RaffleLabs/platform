import { useEffect, useRef } from 'react';
import { createRng } from './rng';
import type { Palette } from './theme';

export type Intensity = 'small' | 'medium' | 'big';

/** Prize rank -> how big the celebration is. The top prize always gets the biggest. */
export function intensityFor(rank: number, tierCount: number): Intensity {
  if (rank <= 1) return 'big';
  return rank <= Math.max(2, Math.ceil(tierCount / 2)) ? 'medium' : 'small';
}

const COUNT: Record<Intensity, number> = { small: 36, medium: 80, big: 150 };
const LIFE: Record<Intensity, number> = { small: 1500, medium: 2400, big: 3400 };

/**
 * Confetti on a canvas over the whole game. Seeded (so a replay throws the same confetti), driven by
 * elapsed wall-clock time (so a hidden tab just skips ahead), and it cleans itself up.
 */
export function Celebration({
  seed,
  intensity,
  palette,
}: {
  seed: string;
  intensity: Intensity;
  palette: Palette;
}) {
  const ref = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    const canvas = ref.current;
    const ctx = canvas?.getContext('2d');
    if (!canvas || !ctx) return;
    // Confetti is small and fast: one canvas pixel per CSS pixel is plenty, and a quarter of the work
    // of a 2x canvas on the phones that need the help most.
    const dpr = 1;
    const w = canvas.clientWidth;
    const h = canvas.clientHeight;
    canvas.width = w * dpr;
    canvas.height = h * dpr;
    ctx.scale(dpr, dpr);
    const rng = createRng(`confetti:${seed}`);
    const colors = [palette.gold, palette.glow, palette.highlight, palette.text];
    // Small wins pop from the middle; bigger ones fire from both bottom corners across the screen, and
    // the top prize also rains from above.
    const cannons = intensity !== 'small';
    const parts = Array.from({ length: COUNT[intensity] }, (_, i) => {
      const rain = intensity === 'big' && i % 3 === 0;
      const left = i % 2 === 0;
      const a = rain
        ? rng.range(Math.PI * 0.35, Math.PI * 0.65)
        : cannons
          ? rng.range(-Math.PI * 0.46, -Math.PI * 0.14) - (left ? 0 : Math.PI * 0.4)
          : rng.range(-Math.PI * 0.95, -Math.PI * 0.05);
      const speed =
        rng.range(0.4, 1) * (rain ? h * 0.5 : cannons ? Math.hypot(w, h) * 1.75 : Math.min(w, h) * 1.5);
      return {
        x: rain ? rng.range(0, w) : cannons ? (left ? -10 : w + 10) : w * 0.5,
        y: rain ? -20 : cannons ? h * 0.86 : h * 0.6,
        vx: Math.cos(a) * speed,
        vy: Math.sin(a) * speed,
        size: rng.range(6, 13),
        spin: rng.range(-9, 9),
        color: rng.pick(colors),
        round: rng.next() < 0.25,
        delay: rain ? rng.range(0.2, 1.1) : cannons && i % 4 > 1 ? 0.22 : 0,
      };
    });
    const start = performance.now();
    let raf = 0;
    const frame = (now: number) => {
      const elapsed = now - start;
      ctx.clearRect(0, 0, w, h);
      if (elapsed > LIFE[intensity]) return;
      for (const p of parts) {
        const t = elapsed / 1000 - p.delay;
        if (t < 0) continue;
        const drag = Math.exp(-1.6 * t);
        const x = p.x + (p.vx * (1 - drag)) / 1.6;
        const y = p.y + (p.vy * (1 - drag)) / 1.6 + 420 * t * t;
        ctx.globalAlpha = Math.max(0, Math.min(1, (LIFE[intensity] - elapsed) / 500));
        ctx.fillStyle = p.color;
        ctx.save();
        ctx.translate(x, y);
        ctx.rotate(p.spin * t);
        if (p.round) {
          ctx.beginPath();
          ctx.arc(0, 0, p.size / 2, 0, Math.PI * 2);
          ctx.fill();
        } else
          ctx.fillRect(
            -p.size / 2,
            (-p.size * Math.cos(p.spin * t * 1.3)) / 4,
            p.size,
            (p.size * Math.cos(p.spin * t * 1.3)) / 2 || 1,
          );
        ctx.restore();
      }
      raf = requestAnimationFrame(frame);
    };
    raf = requestAnimationFrame(frame);
    return () => cancelAnimationFrame(raf);
  }, [seed, intensity, palette]);
  return <canvas ref={ref} className="iw-confetti" aria-hidden="true" data-iw-celebration={intensity} />;
}
