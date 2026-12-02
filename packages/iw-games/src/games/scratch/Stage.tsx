import { useCallback, useEffect, useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';
import { asset } from '../../kit/config';
import type { StageProps } from '../../kit/game';
import { cellSymbol } from '../../kit/game';
import { useSteps } from '../../kit/steps';
import { Sym } from '../../kit/Sym';
import { symbolArt } from '../../art/symbols';
import { matchedTier, PANELS } from './plan';
import type { ScratchPlan } from './plan';

const css = /* css */ `
.iw-scratch{position:absolute;inset:0;container-type:size;display:grid;grid-template-rows:minmax(0,1fr) auto;gap:12px;justify-items:center;align-content:center}
.iw-scratch-ticket{align-self:center;width:min(100cqw,calc((100cqh - 66px) / 1.21));padding:0 3% 3%;border-radius:22px;background:linear-gradient(165deg,color-mix(in oklab,var(--iw-highlight) 72%,white),var(--iw-highlight) 42%,var(--iw-highlight-deep));box-shadow:inset 0 2px 0 rgba(255,255,255,.55),inset 0 -4px 0 rgba(0,0,0,.18),0 12px 30px rgba(0,0,0,.5),0 0 34px -6px var(--iw-glow)}
.iw-scratch-head{display:flex;align-items:center;justify-content:space-between;gap:8px;height:0;padding:9.6% 2%;color:var(--iw-on-highlight);font:italic 900 clamp(18px,8.4cqw,42px)/.9 "Arial Black",Impact,sans-serif;text-transform:uppercase;white-space:nowrap}
.iw-scratch-head small{display:block;font:800 clamp(8px,2.7cqw,13px)/1.5 system-ui,sans-serif;letter-spacing:.18em}
.iw-scratch-head b{display:block;padding:.4em .7em;border-radius:.6em;background:#14181c;color:var(--iw-gold);font-size:.6em;line-height:1;text-align:center;box-shadow:inset 0 0 0 2px var(--iw-gold)}.iw-scratch-head b small{color:#fff;letter-spacing:.14em}
.iw-scratch-card{position:relative;display:grid;grid-template-columns:repeat(3,1fr);grid-template-rows:repeat(3,1fr);gap:3%;padding:4%;touch-action:none;aspect-ratio:1;width:100%;border-radius:16px;background:#0e1114;box-shadow:inset 0 3px 12px rgba(0,0,0,.7)}
.iw-scratch-cell{position:relative;appearance:none;border:0;padding:9%;margin:0;border-radius:18%;background:radial-gradient(circle at 50% 40%,color-mix(in oklab,var(--iw-highlight) 22%,var(--iw-base)),var(--iw-base) 75%);box-shadow:inset 0 3px 10px rgba(0,0,0,.5);cursor:pointer;overflow:hidden;min-width:44px;min-height:44px;font:inherit;color:inherit}
.iw-scratch-cell canvas{position:absolute;inset:0;width:100%;height:100%;border-radius:inherit;transition:opacity .28s,transform .28s;pointer-events:none;box-shadow:inset 0 0 0 2px rgba(255,255,255,.5)}
.iw-scratch-cell[data-open="1"] canvas{opacity:0;transform:scale(1.12)}
.iw-scratch-cell[data-open="1"] .iw-sym{animation:iw-squash .4s cubic-bezier(.3,1.5,.5,1)}
.iw-scratch-cell[data-open="0"] .iw-sym{visibility:hidden}
.iw-scratch-cell[data-match="1"]{box-shadow:inset 0 0 0 4px var(--iw-gold),0 0 22px var(--iw-glow)}
.iw-scratch-cell[data-match="1"] .iw-sym{animation:iw-pulse .7s ease-in-out infinite}
.iw-scratch-cell[data-match="0"]{opacity:.45}
.iw-scratch-tick{position:absolute;right:6%;top:6%;width:26%;height:26%;border-radius:50%;background:var(--iw-gold);color:var(--iw-on-gold);display:grid;place-items:center;font-size:clamp(10px,3cqmin,16px);font-weight:900;animation:iw-pop .35s both}
.iw-fleck{position:absolute;left:50%;top:50%;width:9%;height:9%;border-radius:2px;background:#e9edf2;pointer-events:none;animation:iw-fleck .5s ease-out both}
@keyframes iw-fleck{from{transform:translate(-50%,-50%) rotate(0);opacity:1}to{transform:translate(calc(-50% + var(--dx)),calc(-50% + var(--dy))) rotate(200deg);opacity:0}}
.iw-scratch-actions{display:flex;justify-content:center}
.iw-scratch-coin{position:absolute;left:0;top:0;width:15%;aspect-ratio:1;margin:-7.5%;border-radius:50%;z-index:3;pointer-events:none;background:radial-gradient(circle at 34% 28%,#fff6c9,var(--iw-gold) 55%,color-mix(in oklab,var(--iw-gold) 60%,#000));box-shadow:inset 0 0 0 3px rgba(255,255,255,.35),0 6px 10px rgba(0,0,0,.45);opacity:0;transition:opacity .15s;will-change:transform}
.iw-scratch-coin[data-on="1"]{opacity:1}
.iw-scratch-twinkle{position:absolute;left:10%;top:8%;width:24%;height:24%;pointer-events:none;background:#fff;clip-path:polygon(50% 0,60% 40%,100% 50%,60% 60%,50% 100%,40% 60%,0 50%,40% 40%);animation:iw-scratch-twinkle .7s .1s ease-out both}
@keyframes iw-scratch-twinkle{0%{transform:scale(0);opacity:0}40%{transform:scale(1) rotate(40deg);opacity:1}100%{transform:scale(0) rotate(90deg);opacity:0}}
.iw-scratch-cell[data-match="1"]{animation:iw-scratch-hop .5s calc(var(--n)*90ms) cubic-bezier(.3,1.5,.5,1) both}
@keyframes iw-scratch-hop{40%{transform:translateY(-10%) scale(1.1)}}
`;

const RES = 160;
const GRID = 6;

/** Paints the foil on one panel: the brushed-metal picture if it is there, a drawn sheen if not. */
function paintFoil(
  canvas: HTMLCanvasElement,
  picture: HTMLImageElement | null,
  a: string,
  b: string,
  index: number,
) {
  const ctx = canvas.getContext('2d');
  if (!ctx) return;
  canvas.width = RES;
  canvas.height = RES;
  ctx.globalCompositeOperation = 'source-over';
  if (picture) {
    // Each panel shows a different part of the sheet, so the nine panels do not look stamped.
    const s = picture.naturalWidth / 3;
    ctx.drawImage(
      picture,
      (index % 3) * s * 0.66,
      Math.floor(index / 3) * s * 0.66,
      s * 1.3,
      s * 1.3,
      0,
      0,
      RES,
      RES,
    );
    return;
  }
  const g = ctx.createLinearGradient(0, 0, RES, RES);
  g.addColorStop(0, a);
  g.addColorStop(0.5, b);
  g.addColorStop(1, a);
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, RES, RES);
}

export function ScratchStage({
  plan,
  tiers,
  config,
  skin,
  interactive,
  pace,
  sfx,
  onStart,
  onDone,
}: StageProps<ScratchPlan>) {
  const steps = useSteps({
    total: PANELS,
    interactive,
    pace,
    autoGap: (i) => plan.gaps[i] ?? 300,
    settle: plan.settle,
    onStart,
    onDone,
  });
  const [open, setOpen] = useState<number[]>([]);
  const openRef = useRef<number[]>([]);
  const canvases = useRef<(HTMLCanvasElement | null)[]>([]);
  const coverage = useRef<Set<number>[]>(Array.from({ length: PANELS }, () => new Set<number>()));
  const lastScratch = useRef(0);
  // Under the finger: a coin doing the scratching. It is moved directly (no re-render).
  const coin = useRef<HTMLSpanElement>(null);
  const card = useRef<HTMLDivElement>(null);
  /** Where the card and its panels are on screen, measured once per stroke, not once per movement. */
  const geo = useRef<{ card: DOMRect; panels: DOMRect[] } | null>(null);
  /** The last point scratched, so a fast finger leaves a line, not a row of dots. */
  const last = useRef<{ i: number; x: number; y: number } | null>(null);
  const lift = () => {
    coin.current?.setAttribute('data-on', '0');
    geo.current = null;
    last.current = null;
  };

  // Foil: drawn straight away, then repainted from the picture when it arrives. A panel the player
  // has already started scratching is left alone, so the picture never "heals" their scratches.
  useEffect(() => {
    const paint = (picture: HTMLImageElement | null) =>
      canvases.current.forEach((c, i) => {
        if (c && coverage.current[i]!.size === 0 && !openRef.current.includes(i))
          paintFoil(c, picture, skin.look.foilA!, skin.look.foilB!, i);
      });
    paint(null);
    const img = new Image();
    img.onload = () => paint(img);
    img.src = asset(config, skin.look.foil!);
    return () => {
      img.onload = null;
    };
  }, [skin, config]);

  const uncover = useCallback(
    (i: number) => {
      if (openRef.current.includes(i)) return false;
      openRef.current = [...openRef.current, i];
      setOpen(openRef.current);
      sfx('pop');
      return true;
    },
    [sfx],
  );

  // The step counter is the truth. If it is ahead of what is uncovered (auto-play, "scratch all",
  // idle), uncover panels in the plan's order until they agree.
  useEffect(() => {
    while (openRef.current.length < steps.step) {
      const nextIndex = plan.autoOrder.find((i) => !openRef.current.includes(i));
      if (nextIndex === undefined) break;
      uncover(nextIndex);
    }
  }, [steps.step, plan.autoOrder, uncover]);

  const reveal = (i: number) => {
    if (!interactive) return;
    if (uncover(i)) steps.advance();
  };

  const scratchPoint = (cx: number, cy: number) => {
    const g = geo.current;
    if (!g) return;
    const i = g.panels.findIndex((r) => cx >= r.left && cx <= r.right && cy >= r.top && cy <= r.bottom);
    const canvas = canvases.current[i];
    if (i < 0 || !canvas || openRef.current.includes(i)) {
      last.current = null;
      return;
    }
    const rect = g.panels[i]!;
    const x = ((cx - rect.left) / rect.width) * RES;
    const y = ((cy - rect.top) / rect.height) * RES;
    const from = last.current?.i === i ? last.current : { i, x, y };
    const ctx = canvas.getContext('2d');
    if (ctx) {
      ctx.globalCompositeOperation = 'destination-out';
      ctx.lineCap = ctx.lineJoin = 'round';
      ctx.lineWidth = RES * 0.36;
      ctx.beginPath();
      ctx.moveTo(from.x, from.y);
      ctx.lineTo(x + 0.01, y + 0.01);
      ctx.stroke();
    }
    last.current = { i, x, y };
    const cell = RES / GRID;
    // Count what the stroke uncovered: the grid squares near its two ends and its middle.
    for (const [px, py] of [
      [x, y],
      [(x + from.x) / 2, (y + from.y) / 2],
    ] as const)
      for (let gy = 0; gy < GRID; gy++)
        for (let gx = 0; gx < GRID; gx++)
          if (Math.hypot((gx + 0.5) * cell - px, (gy + 0.5) * cell - py) < RES * 0.22)
            coverage.current[i]!.add(gy * GRID + gx);
    if (coverage.current[i]!.size >= GRID * GRID * 0.5) reveal(i);
  };

  const scratchAt = (e: ReactPointerEvent<HTMLDivElement>) => {
    // Only a touch, or a pressed mouse or pen, scratches: hovering does nothing.
    if (!interactive || (e.pointerType !== 'touch' && e.buttons === 0)) return;
    const el = e.currentTarget;
    if (!geo.current) {
      geo.current = {
        card: el.getBoundingClientRect(),
        panels: [...el.querySelectorAll('[data-panel]')].map((p) => p.getBoundingClientRect()),
      };
      if (e.type === 'pointerdown') el.setPointerCapture?.(e.pointerId);
    }
    // Phones report several finger positions per frame; using them all keeps the line smooth.
    const points = e.nativeEvent.getCoalescedEvents?.() ?? [];
    for (const p of points.length ? points : [e]) scratchPoint(p.clientX, p.clientY);
    if (coin.current && pace === 'normal') {
      const c = geo.current.card;
      coin.current.style.transform = `translate3d(${e.clientX - c.left}px,${e.clientY - c.top}px,0)`;
      coin.current.setAttribute('data-on', '1');
    }
    steps.touch();
    const now = performance.now();
    if (now - lastScratch.current > 90) {
      lastScratch.current = now;
      sfx('scratch');
    }
  };

  const allOpen = open.length >= PANELS;
  const matched = allOpen ? matchedTier(plan.cells) : null;
  const top = tiers.reduce((a, b) => (b.rank < a.rank ? b : a));

  return (
    <div className="iw-scratch" data-iw-scratch>
      <style href="iw-scratch" precedence="iw">
        {css}
      </style>
      <div className="iw-scratch-ticket">
        <div className="iw-scratch-head" aria-hidden="true">
          <span>
            Match 3<small>to win a prize</small>
          </span>
          <b>
            <small>Top prize</small>
            {top.valueLabel ?? top.name}
          </b>
        </div>
        <div
          ref={card}
          className="iw-scratch-card"
          onPointerDown={scratchAt}
          onPointerMove={scratchAt}
          onPointerUp={lift}
          onPointerLeave={lift}
          onPointerCancel={lift}
        >
          <span ref={coin} className="iw-scratch-coin" data-on="0" aria-hidden="true" />
          {plan.cells.map((cell, i) => {
            const isOpen = open.includes(i);
            const sym = cellSymbol(cell, tiers, skin, config);
            const image = 'tier' in cell ? config.tierSymbols[cell.tier]?.imageUrl : undefined;
            const tierName = 'tier' in cell ? tiers.find((t) => t.id === cell.tier)?.name : undefined;
            const label = image && tierName ? tierName : symbolArt(sym).label;
            const isMatch = matched !== null && 'tier' in cell && cell.tier === matched;
            return (
              <button
                key={i}
                type="button"
                className="iw-scratch-cell"
                data-panel={i}
                data-open={isOpen ? 1 : 0}
                data-match={matched !== null ? (isMatch ? 1 : 0) : undefined}
                style={{ ['--n' as string]: i % 3 }}
                aria-label={
                  isOpen
                    ? `Panel ${i + 1}: ${label}${isMatch ? ', match' : ''}`
                    : `Panel ${i + 1}: covered. Scratch or press to reveal`
                }
                onClick={(e) => e.detail === 0 && reveal(i)}
              >
                <Sym id={sym} base={config.assetBase} imageUrl={image} hidden />
                <canvas ref={(el) => void (canvases.current[i] = el)} aria-hidden="true" />
                {isOpen &&
                  pace === 'normal' &&
                  !allOpen &&
                  [0, 1, 2, 3, 4, 5].map((k) => (
                    <span
                      key={k}
                      className="iw-fleck"
                      style={{
                        ['--dx' as string]: `${Math.cos(k * 1.05 + i) * 320}%`,
                        ['--dy' as string]: `${Math.sin(k * 1.05 + i) * 320}%`,
                      }}
                    />
                  ))}
                {isOpen && pace === 'normal' && !allOpen && <span className="iw-scratch-twinkle" />}
                {isMatch && (
                  <span className="iw-scratch-tick" aria-hidden="true">
                    ✓
                  </span>
                )}
              </button>
            );
          })}
        </div>
      </div>
      <div className="iw-scratch-actions" style={{ visibility: allOpen ? 'hidden' : undefined }}>
        <button
          type="button"
          className="iw-btn"
          disabled={!interactive || allOpen}
          onClick={() => steps.advance(PANELS)}
          data-iw-action="scratch-all"
        >
          Scratch all
        </button>
      </div>
    </div>
  );
}
