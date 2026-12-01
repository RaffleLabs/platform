import { useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { asset } from '../../kit/config';
import type { StageProps } from '../../kit/game';
import { tierSymbolMap } from '../../kit/game';
import { useSteps } from '../../kit/steps';
import { symbolArt } from '../../art/symbols';
import { segmentAt } from './plan';
import type { WheelPlan } from './plan';

const css = /* css */ `
.iw-wheel{position:absolute;inset:0}
.iw-wheel::before{content:"";position:absolute;inset:-4%;border-radius:50%;background:radial-gradient(closest-side,transparent 86%,var(--iw-glow) 90%,transparent 100%);opacity:.5}
.iw-wheel svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
.iw-wheel-layer{pointer-events:none}
.iw-wheel-disc{position:absolute;inset:0;will-change:transform;transform:rotate(var(--angle,0deg));transition:transform var(--spin,0ms) cubic-bezier(.14,.62,.12,1)}
.iw-wheel-disc[data-idle="1"]{animation:iw-wheel-idle 2.4s ease-in-out infinite}
@keyframes iw-wheel-idle{0%,100%{transform:rotate(-2deg)}50%{transform:rotate(2deg)}}
.iw-root[data-iw-reduced="1"] .iw-wheel-disc,.iw-root[data-iw-pace="calm"] .iw-wheel-disc{transition:none!important;animation:none!important}
.iw-wheel-label{font:italic 900 8.5px system-ui,sans-serif;letter-spacing:.02em}
.iw-wheel-bulb{animation:iw-wheel-bulb 1s steps(1) infinite}
.iw-wheel-bulb:nth-of-type(even){animation-delay:.5s}
@keyframes iw-wheel-bulb{0%{opacity:1}50%{opacity:.35}}
.iw-wheel-pointer{transform-origin:110px 12px}
.iw-wheel[data-spinning="1"] .iw-wheel-pointer{animation:iw-wheel-flick .16s linear infinite}
@keyframes iw-wheel-flick{0%,100%{transform:rotate(0)}50%{transform:rotate(-9deg)}}
.iw-wheel-hit{animation:iw-wheel-hit .7s ease-in-out infinite}
@keyframes iw-wheel-hit{0%,100%{opacity:.25}50%{opacity:1}}
.iw-wheel-go{position:absolute;left:50%;top:50%;width:26%;aspect-ratio:1;min-width:64px;transform:translate(-50%,-50%);border-radius:50%;padding:0;font-size:clamp(14px,5cqmin,22px);letter-spacing:.06em;background:radial-gradient(circle at 50% 30%,var(--iw-surface2),var(--iw-base));color:var(--iw-accent-text);border:3px solid var(--iw-highlight);box-shadow:0 0 18px -2px var(--iw-glow),inset 0 2px 6px rgba(255,255,255,.12)}
.iw-wheel-go:active{transform:translate(-50%,-50%) scale(.94)}
.iw-wheel-go:disabled{opacity:1}
.iw-wheel-go[data-idle="1"]{animation:iw-wheel-pulse 1.2s ease-in-out infinite}
.iw-wheel-grab{position:absolute;inset:0;border-radius:50%;touch-action:none;cursor:grab}
.iw-wheel-grab[data-held="1"]{cursor:grabbing}
.iw-wheel[data-spinning="1"] .iw-wheel-bulb{animation-duration:.22s}
.iw-wheel[data-spinning="1"] .iw-wheel-bulb:nth-of-type(even){animation-delay:.11s}
.iw-wheel[data-landed="win"] .iw-wheel-bulb{animation:iw-wheel-hit .35s ease-in-out infinite;fill:var(--iw-gold)}
.iw-wheel[data-landed] .iw-wheel-pointer{animation:iw-wheel-nod .5s cubic-bezier(.3,1.6,.5,1)}
@keyframes iw-wheel-nod{0%{transform:rotate(-14deg)}100%{transform:rotate(0)}}
.iw-wheel-spark{position:absolute;left:50%;top:9%;width:5%;height:5%;margin:-2.5%;background:var(--iw-gold);clip-path:polygon(50% 0,62% 38%,100% 50%,62% 62%,50% 100%,38% 62%,0 50%,38% 38%);pointer-events:none;animation:iw-wheel-spark .8s ease-out both}
.iw-wheel-spark:nth-child(odd){background:#fff}
@keyframes iw-wheel-spark{from{transform:translate(0,0) scale(1.4) rotate(0);opacity:1}to{transform:translate(var(--dx),var(--dy)) scale(.3) rotate(220deg);opacity:0}}
@keyframes iw-wheel-pulse{0%,100%{box-shadow:0 0 18px -2px var(--iw-glow),0 0 0 0 var(--iw-glow)}50%{box-shadow:0 0 18px -2px var(--iw-glow),0 0 0 10px transparent}}
`;

const C = 110;
const R = 100;
const pt = (deg: number, r: number) => {
  const a = ((deg - 90) * Math.PI) / 180;
  return `${(C + r * Math.cos(a)).toFixed(2)},${(C + r * Math.sin(a)).toFixed(2)}`;
};

export function WheelStage({
  plan,
  tiers,
  config,
  skin,
  interactive,
  pace,
  sfx,
  onStart,
  onDone,
}: StageProps<WheelPlan>) {
  const steps = useSteps({
    total: 1,
    interactive,
    pace,
    autoGap: () => 700,
    settle: plan.settle,
    onStart,
    onDone,
  });
  const n = plan.segments.length;
  const seg = 360 / n;
  const spun = steps.step >= 1;
  // Full turns only when the spin starts at normal pace. Fixed at that moment: pressing "Reveal all"
  // mid-spin must shorten the spin, not unwind five turns backwards.
  const angle = useRef<number | null>(null);
  if (spun && angle.current === null)
    angle.current = pace === 'normal' ? plan.finalAngle : plan.finalAngle % 360;
  const spinMs = !spun ? 0 : pace === 'normal' ? plan.duration : pace === 'quick' ? 150 : 0;
  // Before the spin the player can take hold of the wheel and turn it. Letting go spins it. How far
  // or how fast they turned it changes nothing: the wheel always travels on to the planned angle.
  const [turned, setTurned] = useState(0);
  const grab = useRef<{ from: number; base: number; el: HTMLElement } | null>(null);
  const [held, setHeld] = useState(false);
  const bearing = (e: { clientX: number; clientY: number }, el: HTMLElement) => {
    const r = el.getBoundingClientRect();
    return (Math.atan2(e.clientY - r.top - r.height / 2, e.clientX - r.left - r.width / 2) * 180) / Math.PI;
  };
  const symbols = tierSymbolMap(tiers, skin, config);
  const landed = segmentAt(plan.finalAngle, n);
  const top = tiers[0]!.id;
  // A picture that fails to load falls back to the drawn symbol.
  const [noArt, setNoArt] = useState<readonly string[]>([]);

  // Ticks that slow down with the wheel. Cosmetic only.
  const timers = useRef<ReturnType<typeof setTimeout>[]>([]);
  useEffect(() => {
    if (!spun || pace !== 'normal') return;
    sfx('spin');
    let t = 0;
    let gap = 55;
    while (t < plan.duration - 250) {
      timers.current.push(setTimeout(() => sfx('tick'), t));
      t += gap;
      gap *= 1.09;
    }
    const all = timers.current;
    return () => all.forEach(clearTimeout);
  }, [spun, pace, plan.duration, sfx]);

  const spinning = spun && !steps.done && pace === 'normal';
  const landedOn = plan.segments[landed]!;
  return (
    <div
      className="iw-wheel"
      data-spinning={spinning ? 1 : 0}
      data-landed={steps.done ? ('tier' in landedOn ? 'win' : 'lose') : undefined}
      data-iw-wheel
    >
      <style href="iw-wheel" precedence="iw">
        {css}
      </style>
      <svg className="iw-wheel-layer" viewBox="0 0 220 220" aria-hidden="true">
        <circle cx={C} cy={C} r={R + 9} fill="var(--iw-base)" />
        <circle cx={C} cy={C} r={R + 8.2} fill="none" stroke={skin.look.rim} strokeWidth="1.8" />
        <circle cx={C} cy={C} r={R + 0.8} fill="none" stroke={skin.look.rim} strokeWidth="1.6" />
        {skin.look.bulbs === '1' &&
          Array.from({ length: 16 }, (_, i) => (
            <circle
              key={i}
              className="iw-wheel-bulb"
              cx={pt(i * 22.5, R + 4.5).split(',')[0]}
              cy={pt(i * 22.5, R + 4.5).split(',')[1]}
              r="2.3"
              fill="#fff"
            />
          ))}
      </svg>
      {/* The disc is its own element so the spin is a compositor-only transform: nothing is repainted. */}
      <div
        className="iw-wheel-disc"
        data-idle={!spun && pace === 'normal' && !held && turned === 0 ? 1 : 0}
        style={
          {
            ['--angle' as string]: spun ? `${angle.current}deg` : `${turned}deg`,
            ['--spin' as string]: `${spinMs}ms`,
          } as CSSProperties
        }
      >
        <svg viewBox="0 0 220 220" aria-hidden="true">
          {plan.segments.map((s, i) => {
            const isTier = 'tier' in s;
            const isTop = isTier && s.tier === top;
            const fill = isTop ? 'var(--iw-gold)' : isTier ? skin.look.prize : skin.look.miss;
            const ink = isTop ? 'var(--iw-on-gold)' : isTier ? skin.look.prizeInk : skin.look.missInk;
            const tier = isTier ? tiers.find((t) => t.id === s.tier) : undefined;
            const full = tier ? (tier.valueLabel ?? tier.name) : 'No win';
            // Labels run from the rim towards the hub, so they are kept short enough never to reach it.
            const label = full.length > 8 ? full.slice(0, 7).trimEnd() + '…' : full;
            const mid = (i + 0.5) * seg;
            const custom = tier ? config.tierSymbols[tier.id]?.imageUrl : undefined;
            const symbol = tier ? symbols.get(tier.id)! : '';
            const image =
              custom ??
              (tier && !noArt.includes(symbol) ? asset(config, `symbols/${symbol}.webp`) : undefined);
            const icon = n <= 10 ? 22 : 18;
            return (
              <g key={i}>
                <path
                  d={`M${C},${C} L${pt(i * seg, R)} A${R},${R} 0 0 1 ${pt((i + 1) * seg, R)} Z`}
                  fill={fill}
                  stroke="var(--iw-base)"
                  strokeWidth="1.6"
                />
                {steps.done && i === landed && (
                  <path
                    className="iw-wheel-hit"
                    d={`M${C},${C} L${pt(i * seg, R)} A${R},${R} 0 0 1 ${pt((i + 1) * seg, R)} Z`}
                    fill="none"
                    stroke="var(--iw-text)"
                    strokeWidth="4"
                    strokeLinejoin="round"
                  />
                )}
                <g transform={`rotate(${mid} ${C} ${C})`}>
                  {tier &&
                    (image ? (
                      <image
                        href={image}
                        x={C - icon / 2}
                        y={C - R + 5}
                        width={icon}
                        height={icon}
                        preserveAspectRatio={custom ? 'xMidYMid slice' : 'xMidYMid meet'}
                        onError={() => setNoArt((list) => (list.includes(symbol) ? list : [...list, symbol]))}
                      />
                    ) : (
                      <svg
                        x={C - icon / 2}
                        y={C - R + 5}
                        width={icon}
                        height={icon}
                        viewBox="0 0 100 100"
                        dangerouslySetInnerHTML={{ __html: symbolArt(symbol).svg }}
                      />
                    ))}
                  <text
                    className="iw-wheel-label"
                    fontSize={label.length > 6 ? 6.2 : 8.5}
                    x={C}
                    y={C}
                    fill={ink}
                    textAnchor="end"
                    dominantBaseline="central"
                    transform={`rotate(-90 ${C} ${C}) translate(${tier ? R - icon - 6 : R - 12} 0)`}
                    opacity={tier ? 1 : 0.85}
                  >
                    {label}
                  </text>
                </g>
              </g>
            );
          })}
        </svg>
      </div>
      <svg className="iw-wheel-layer" viewBox="0 0 220 220" aria-hidden="true">
        <g className="iw-wheel-pointer">
          <path
            d={`M${C - 11},2 L${C + 11},2 L${C},30 Z`}
            fill="var(--iw-highlight)"
            stroke="var(--iw-base)"
            strokeWidth="2.5"
            strokeLinejoin="round"
          />
          <circle cx={C} cy="9" r="3.5" fill="var(--iw-base)" />
        </g>
      </svg>
      {interactive && !spun && (
        <div
          className="iw-wheel-grab"
          data-held={held ? 1 : 0}
          onPointerDown={(e) => {
            const el = e.currentTarget;
            el.setPointerCapture?.(e.pointerId);
            grab.current = { from: bearing(e, el), base: turned, el };
            setHeld(true);
            steps.touch();
          }}
          onPointerMove={(e) => {
            const g = grab.current;
            if (!g) return;
            let d = bearing(e, g.el) - g.from;
            if (d > 180) d -= 360;
            if (d < -180) d += 360;
            g.from += d;
            g.base += d;
            setTurned(g.base);
          }}
          onPointerUp={() => {
            if (!grab.current) return;
            grab.current = null;
            setHeld(false);
            if (steps.advance()) sfx('tap');
          }}
          onPointerCancel={() => {
            grab.current = null;
            setHeld(false);
          }}
        />
      )}
      {steps.done &&
        pace === 'normal' &&
        'tier' in landedOn &&
        Array.from({ length: 12 }, (_, i) => (
          <span
            key={i}
            className="iw-wheel-spark"
            style={{
              ['--dx' as string]: `${Math.cos((i / 12) * Math.PI * 2) * (500 + (i % 3) * 220)}%`,
              ['--dy' as string]: `${Math.sin((i / 12) * Math.PI * 2) * (500 + (i % 3) * 220)}%`,
              animationDelay: `${(i % 4) * 40}ms`,
            }}
          />
        ))}
      <button
        type="button"
        className="iw-btn iw-wheel-go"
        data-idle={!spun ? 1 : 0}
        disabled={!interactive || spun}
        onClick={() => steps.advance() && sfx('tap')}
        data-iw-action="spin"
        aria-label="Spin the wheel"
      >
        SPIN
      </button>
    </div>
  );
}
