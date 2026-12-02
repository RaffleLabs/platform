import { useEffect, useRef } from 'react';
import { symbolUrl } from '../../kit/config';
import type { StageProps } from '../../kit/game';
import { cellSymbol } from '../../kit/game';
import { clamp01, easeOutCubic, pixiCss, usePixiScene } from '../../kit/pixi';
import type { Scene } from '../../kit/pixi';
import { useSteps } from '../../kit/steps';
import { symbolArt } from '../../art/symbols';
import { PAYLINE, readSlots } from './plan';
import type { SlotsPlan } from './plan';

const W = 600;
const H = 714;
/** The lit sign across the top of the machine. */
const SIGN = 128;
/** The reel window: three full rows; the middle one is the payline. */
const WX = 46;
const WW = W - WX * 2;
const WTOP = 156;
const CELL = 150;
const WH = CELL * 3;
/** Where a reel's first cell sits when it has stopped: the payline row is centred in the window. */
const TOP = WTOP;
/** Reel speed at full spin, in logical pixels per millisecond. */
const SPEED = 3;
const SPIN_UP = 200;
/** A stopping reel covers this far while it slows; the time follows from the speed so nothing jerks. */
const STOP_DIST = CELL * 4;
const STOP_MS = (3 * STOP_DIST) / SPEED;
const SETTLE = STOP_MS + 600;

const prizeCss = /* css */ `.iw-slots-sign{position:absolute;left:10%;right:10%;top:10%;transform:translateY(-50%);z-index:2;pointer-events:none;display:grid;justify-items:center;line-height:1;text-align:center;white-space:nowrap;color:var(--iw-gold);font:italic 900 clamp(17px,7cqw,38px) "Arial Black",Impact,sans-serif;text-shadow:0 0 18px var(--iw-gold),0 2px 0 rgba(0,0,0,.6)}.iw-slots-sign small{font:800 clamp(8px,2.5cqw,13px) system-ui,sans-serif;letter-spacing:.24em;text-transform:uppercase;color:#fff;opacity:.85;text-shadow:none;margin-bottom:.25em}.iw-slots-sign[data-won="1"]{color:#fff;animation:iw-pop .45s cubic-bezier(.3,1.5,.5,1) both,iw-pulse .7s .5s ease-in-out infinite}`;

type SlotsScene = Scene & {
  spinAt: number | null;
  /** When each reel was told to stop. */
  stopAt: (number | null)[];
  instant: boolean;
  done: boolean;
};

export function SlotsStage({
  plan,
  tiers,
  config,
  skin,
  theme,
  interactive,
  pace,
  sfx,
  onStart,
  onDone,
}: StageProps<SlotsPlan>) {
  // One step starts the spin, then one step per reel stops it, left to right. Pressing STOP only
  // brings the next stop forward: where each reel stops was fixed by the plan before the spin.
  const total = 1 + plan.reels;
  const steps = useSteps({
    total,
    interactive,
    pace,
    // The last reel takes a beat longer, on every ticket alike.
    autoGap: (i) => (i === 0 ? 700 : i === 1 ? 800 : i === total - 1 ? 950 : 380),
    settle: SETTLE,
    onStart,
    onDone,
  });
  const host = useRef<HTMLDivElement>(null);
  const spinAt = useRef<number | null>(null);
  const stopAt = useRef<(number | null)[]>(plan.window.map(() => null));
  const sfxRef = useRef(sfx);
  sfxRef.current = sfx;

  const { scene, status, built } = usePixiScene<SlotsScene>(
    host,
    W,
    H,
    (PIXI, app) => {
      const p = theme.pixi;
      const trim = p[(skin.look.trim as 'gold' | 'glow' | 'highlight') ?? 'gold'];
      const n = plan.reels;
      const reelW = WW / n;
      const cabinet = new PIXI.Container();
      app.stage.addChild(cabinet);
      // Reel strips first (white, like a real machine), then the reels, then the cabinet on top with a
      // window cut out of it. Covering the overflow is much cheaper than clipping each reel.
      cabinet.addChild(new PIXI.Graphics().rect(WX, WTOP, WW, WH).fill(skin.look.reel!));
      const reels = plan.window.map((window, i) => {
        const cells = [...window, ...plan.strips[i]!, ...plan.start[i]!];
        const box = new PIXI.Container();
        box.x = WX + i * reelW;
        const icons = cells.map((cell, k) => {
          const id = cellSymbol(cell, tiers, skin, config);
          const custom = 'tier' in cell ? config.tierSymbols[cell.tier]?.imageUrl : undefined;
          const g = app.sprite(custom ?? symbolUrl(config, id), Math.min(reelW * 0.86, CELL * 0.84), id);
          g.position.set(reelW / 2, k * CELL + CELL / 2);
          box.addChild(g);
          return g;
        });
        cabinet.addChild(box);
        return { box, icons, travel: (plan.strips[i]!.length + 3) * CELL, stopped: false };
      });
      // Over the reels: the gaps between them, and shading top and bottom that makes the strips look
      // like drums curving away.
      const shade = new PIXI.Graphics();
      for (let i = 1; i < n; i++) shade.rect(WX + i * reelW - 4, WTOP, 8, WH).fill(skin.look.divider!);
      for (const [h, alpha] of [
        [60, 0.16],
        [38, 0.2],
        [18, 0.26],
      ] as const)
        shade
          .rect(WX, WTOP, WW, h)
          .fill({ color: 0x000000, alpha })
          .rect(WX, WTOP + WH - h, WW, h)
          .fill({ color: 0x000000, alpha });
      cabinet.addChild(shade);
      // The machine: a body in the brand colour, a dark marquee and base, and a bright metal frame
      // round the window. Each ring is cut out where the next begins, so nothing is painted twice.
      cabinet.addChild(
        new PIXI.Graphics()
          .roundRect(0, 0, W, H, 40)
          .fill(p.highlightDeep)
          .roundRect(8, 8, W - 16, H - 16, 34)
          .cut(),
        new PIXI.Graphics()
          .roundRect(8, 8, W - 16, H - 16, 34)
          .fill(p.highlight)
          .roundRect(WX - 18, WTOP - 18, WW + 36, WH + 36, 26)
          .cut(),
        new PIXI.Graphics()
          .roundRect(WX - 18, WTOP - 18, WW + 36, WH + 36, 26)
          .fill(0xe9edf2)
          .roundRect(WX - 8, WTOP - 8, WW + 16, WH + 16, 18)
          .cut(),
        new PIXI.Graphics()
          .roundRect(WX - 8, WTOP - 8, WW + 16, WH + 16, 18)
          .fill(0x14181c)
          .roundRect(WX, WTOP, WW, WH, 10)
          .cut(),
        // Marquee and base plates.
        new PIXI.Graphics()
          .roundRect(34, 16, W - 68, SIGN - 16, 24)
          .fill(0x14181c)
          .roundRect(60, H - 48, W - 120, 30, 15)
          .fill(0x14181c),
      );
      // Two sets of bulbs on the marquee and the base, lit in turn.
      const bulbs = [0, 1].map((set) => {
        const g = new PIXI.Graphics();
        // Round the sign: a row along its top edge and one along its bottom.
        for (let k = set; k < 16; k += 2)
          g.circle(62 + k * ((W - 124) / 15), 28, 6)
            .fill(0xffffff)
            .circle(62 + (15 - k) * ((W - 124) / 15), SIGN - 12, 6)
            .fill(0xffffff);
        for (let k = set; k < 14; k += 2) g.circle(84 + k * ((W - 168) / 13), H - 33, 6).fill(0xffffff);
        cabinet.addChild(g);
        return g;
      });
      // Payline markers at the sides of the window, and the bar that lights a winning line.
      const y = WTOP + WH / 2;
      const marks = new PIXI.Graphics()
        .poly([WX - 26, y - 20, WX + 4, y, WX - 26, y + 20])
        .fill(trim)
        .poly([WX + WW + 26, y - 20, WX + WW - 4, y, WX + WW + 26, y + 20])
        .fill(trim);
      const bar = new PIXI.Graphics()
        .roundRect(WX + 4, y - CELL / 2 + 2, WW - 8, CELL - 4, 12)
        .stroke({ width: 10, color: p.gold });
      bar.alpha = 0;
      cabinet.addChild(marks, bar);
      // Sparks and coins thrown from the payline on a win.
      const sparks = Array.from({ length: 26 }, (_, k) => {
        const g =
          k % 2
            ? new PIXI.Graphics()
                .circle(0, 0, 13)
                .fill(0xb7791f)
                .circle(0, -1.5, 11)
                .fill(p.gold)
                .circle(-3, -4, 3.5)
                .fill({ color: 0xffffff, alpha: 0.75 })
            : new PIXI.Graphics().poly([0, -11, 6, 0, 0, 11, -6, 0]).fill(k % 3 ? p.gold : 0xffffff);
        g.visible = false;
        cabinet.addChild(g);
        const a = -Math.PI / 2 + ((k % 9) - 4) * 0.3;
        return {
          g,
          x: 70 + (k / 25) * (W - 140),
          vx: Math.cos(a) * 0.4,
          vy: Math.sin(a) * (0.45 + (k % 5) * 0.11),
          coin: k % 2 === 1,
        };
      });
      const isWin = readSlots(plan).kind === 'win';
      let doneAt = 0;
      let thump = -1e9;
      const s: SlotsScene = {
        spinAt: null,
        stopAt: reels.map(() => null),
        instant: false,
        done: false,
        frame(now) {
          const spinning = s.spinAt !== null && !s.instant;
          reels.forEach((reel, i) => {
            const stop = s.stopAt[i] ?? null;
            let u = reel.travel; // distance still to roll before the final position
            let fast = false;
            let settle = 0;
            if (s.spinAt !== null && s.instant) u = 0;
            else if (s.spinAt !== null && stop !== null) {
              const since = now - stop;
              u = STOP_DIST * (1 - easeOutCubic(clamp01(since / STOP_MS)));
              fast = since < STOP_MS * 0.3;
              // Ease to the stop without overshooting (an overshoot would drag another row across the
              // payline), then a small settle that only ever shows the reel's own next symbol.
              const after = since - STOP_MS;
              settle = after > 0 && after < 200 ? 10 * Math.sin((Math.PI * after) / 200) : 0;
              if (since >= STOP_MS && !reel.stopped) {
                reel.stopped = true;
                thump = now;
                sfxRef.current('pop');
              }
            } else if (s.spinAt !== null) {
              // Each reel starts a moment after the one before, gets up to speed, then loops its strip.
              const d = now - s.spinAt - i * 60;
              if (d > 0) {
                const rolled = d < SPIN_UP ? (SPEED * d * d) / (2 * SPIN_UP) : SPEED * (d - SPIN_UP / 2);
                const loop = reel.travel - STOP_DIST;
                u = STOP_DIST + ((((reel.travel - rolled - STOP_DIST) % loop) + loop) % loop);
                fast = d > SPIN_UP * 0.6;
              }
            }
            reel.box.y = TOP - u - settle;
            for (let k = 0; k < reel.icons.length; k++) {
              const icon = reel.icons[k]!;
              const yy = reel.box.y + k * CELL;
              icon.visible = yy > WTOP - CELL && yy < WTOP + WH;
              // Symbols stretch a little at speed, which reads as motion blur. (Fading them as well cost
              // several frames a second on a slow phone.) Only the few
              // on screen are touched, and only when that changes.
              const stretch = fast ? 1.22 : 1;
              if (icon.visible && icon.scale.y !== stretch) icon.scale.set(1, stretch);
            }
            if (s.done && isWin && !s.instant)
              reel.icons[PAYLINE]!.scale.set(1 + 0.09 * Math.sin(now / 110 + i));
          });
          // A reel landing gives the whole cabinet a small knock.
          const k = now - thump;
          cabinet.y = k < 160 ? 5 * Math.sin((Math.PI * k) / 80) * (1 - k / 160) : 0;
          // Lights: a slow blink at rest, a fast chase while spinning, all on and gold for a win.
          const won = s.done && isWin;
          const phase = Math.floor(now / (spinning && !s.done ? 110 : 520)) % 2;
          bulbs.forEach((g, set) => {
            g.tint = won ? p.gold : 0xffffff;
            g.alpha = won
              ? s.instant
                ? 1
                : 0.6 + 0.4 * Math.sin(now / 90 + set * 3)
              : set === phase
                ? 1
                : 0.25;
          });
          bar.alpha = won ? (s.instant ? 1 : 0.65 + 0.35 * Math.sin(now / 160)) : 0;
          if (won && !doneAt) doneAt = now;
          const since = now - doneAt;
          for (const sp of sparks) {
            sp.g.visible = won && !s.instant && since < 1300;
            if (!sp.g.visible) continue;
            sp.g.position.set(sp.x + sp.vx * since, y + sp.vy * since + 0.0011 * since * since);
            if (sp.coin) sp.g.scale.x = Math.cos(since / 90 + sp.x);
            else sp.g.rotation = since / 120;
            sp.g.alpha = Math.min(1, (1300 - since) / 300);
          }
        },
      };
      return s;
    },
    [plan, skin, theme],
  );

  // Hand the scene the wall-clock moments the spin began and each reel was stopped. If Pixi arrives
  // late it catches up.
  useEffect(() => {
    if (steps.step >= 1 && spinAt.current === null) {
      spinAt.current = performance.now();
      if (pace === 'normal') sfx('spin');
    }
    for (let i = 0; i < steps.step - 1; i++) stopAt.current[i] ??= performance.now();
    const s = scene.current;
    if (!s) return;
    s.spinAt = spinAt.current;
    s.stopAt = stopAt.current;
    s.instant = pace !== 'normal';
    s.done = steps.done;
  }, [steps.step, steps.done, pace, status, built, scene, sfx]);

  // Once spinning, the reels stop by themselves in turn. STOP (or a tap on the reels) only brings the
  // next one forward.
  const { step, auto, advance } = steps;
  useEffect(() => {
    if (auto || step < 1 || step >= total) return;
    const t = setTimeout(
      () => advance(),
      pace !== 'normal' ? 60 : step === 1 ? 800 : step === total - 1 ? 950 : 380,
    );
    return () => clearTimeout(t);
  }, [auto, step, total, pace, advance]);

  const press = () => steps.advance() && sfx('tap');
  const outcome = readSlots(plan);
  const won = outcome.kind === 'win' ? tiers.find((t) => t.id === outcome.prizeTierId) : undefined;
  const spinning = step >= 1 && step < total;
  const top = tiers.reduce((a, b) => (b.rank < a.rank ? b : a));

  const line = plan.window
    .map((reel) => symbolArt(cellSymbol(reel[PAYLINE]!, tiers, skin, config)).label)
    .join(', ');
  return (
    <div className="iw-pixi" data-iw-slots data-pixi={status}>
      <style href="iw-pixi" precedence="iw">
        {pixiCss}
      </style>
      <style href="iw-slots" precedence="iw">
        {prizeCss}
      </style>
      <div ref={host} className="iw-pixi-canvas" style={{ aspectRatio: `${W} / ${H}` }}>
        {status === 'failed' && (
          <div className="iw-pixi-fallback">{steps.done ? `The reels show: ${line}` : 'Reels ready'}</div>
        )}
        {/* A second way to do what the button does: tap the reels to stop the next one. The button below
            is the one keyboards and screen readers use. */}
        <button
          type="button"
          className="iw-pixi-tap"
          style={{
            inset: '22% 7% 15%',
            width: 'auto',
            height: 'auto',
            cursor: spinning ? 'pointer' : 'default',
          }}
          disabled={!interactive || !spinning}
          onClick={press}
          tabIndex={-1}
          aria-hidden="true"
        />
        <span className="iw-slots-sign" data-won={steps.done && won ? 1 : 0} aria-hidden="true">
          <small>{steps.done && won ? config.winHeading : 'Top prize'}</small>
          {steps.done && won ? `${won.valueLabel ?? won.name}!` : (top.valueLabel ?? top.name)}
        </span>
      </div>
      <div className="iw-pixi-actions" style={{ visibility: steps.done ? 'hidden' : undefined }}>
        <button
          type="button"
          className="iw-btn iw-btn-xl"
          disabled={!interactive || step >= total}
          onClick={press}
          data-iw-action="spin"
        >
          {spinning ? 'STOP' : 'SPIN'}
        </button>
      </div>
      {steps.done && <span className="iw-sr">The reels show: {line}</span>}
    </div>
  );
}
