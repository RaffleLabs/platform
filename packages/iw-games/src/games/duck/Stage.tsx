import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { StageProps } from '../../kit/game';
import { tierSymbolMap } from '../../kit/game';
import { useSteps } from '../../kit/steps';
import { Sym } from '../../kit/Sym';
import { DUCKS } from './plan';
import type { DuckPlan } from './plan';

const css = /* css */ `
.iw-duck-stall{--w:min(100cqw,calc(100cqh / 1.31));position:absolute;inset:0;container-type:size;display:grid;align-content:center;justify-items:center}
.iw-duck-awning{position:relative;z-index:4;width:calc(var(--w) * 1.04);height:calc(var(--w) * .19);margin-bottom:calc(var(--w) * -.05);border-radius:16px 16px 0 0;background:repeating-linear-gradient(90deg,var(--iw-highlight) 0 8.333%,#fff 8.333% 16.666%);-webkit-mask:linear-gradient(#000,#000) 0 0/100% 62% no-repeat,radial-gradient(farthest-side at 50% 0,#000 96%,#0000) 0 100%/8.333% 40% repeat-x;mask:linear-gradient(#000,#000) 0 0/100% 62% no-repeat,radial-gradient(farthest-side at 50% 0,#000 96%,#0000) 0 100%/8.333% 40% repeat-x;filter:drop-shadow(0 6px 6px rgba(0,0,0,.45))}
.iw-duck-counter{width:calc(var(--w) * 1.04);height:calc(var(--w) * .14);display:flex;align-items:center;justify-content:center;gap:.5em;border-radius:0 0 16px 16px;background:linear-gradient(180deg,#d39a58,#9a6532 60%,#6e4520);box-shadow:inset 0 3px 0 rgba(255,255,255,.3),0 10px 20px rgba(0,0,0,.5);color:#fff;font:italic 900 clamp(13px,5cqw,24px) "Arial Black",Impact,sans-serif;text-transform:uppercase;text-shadow:0 2px 0 rgba(0,0,0,.45);white-space:nowrap}
.iw-duck-counter small{font:800 clamp(8px,2.6cqw,12px) system-ui,sans-serif;letter-spacing:.18em;opacity:.9}
.iw-duck{position:relative;width:var(--w);aspect-ratio:1;overflow:hidden;background:radial-gradient(circle at 50% 58%,var(--water),var(--deep) 78%);box-shadow:inset 0 0 0 5px var(--iw-highlight),inset 0 0 0 9px rgba(0,0,0,.35),0 0 26px -6px var(--iw-glow)}
.iw-duck::before,.iw-duck::after{content:"";position:absolute;left:50%;top:58%;width:60%;aspect-ratio:1;margin:-30% 0 0 -30%;border-radius:50%;border:3px solid rgba(255,255,255,.35);animation:iw-duck-ripple 3.2s linear infinite}
.iw-duck::after{animation-delay:-1.6s}
@keyframes iw-duck-ripple{from{transform:scale(.3);opacity:.9}to{transform:scale(1.5);opacity:0}}
.iw-duck-ring{position:absolute;left:10%;top:22%;width:80%;height:72%;animation:iw-duck-spin 28s linear infinite}
@keyframes iw-duck-spin{to{transform:rotate(360deg)}}
.iw-duck-b{position:absolute;width:26%;aspect-ratio:1/.9;margin:-13% 0 0 -13%;appearance:none;border:0;background:none;padding:0;cursor:pointer;min-width:44px;min-height:44px;-webkit-tap-highlight-color:transparent;animation:iw-duck-unspin 28s linear infinite}
@keyframes iw-duck-unspin{to{transform:rotate(-360deg)}}
.iw-duck-b:disabled{cursor:default}
.iw-duck-b[data-gone="1"]{visibility:hidden}
.iw-duck-b svg,.iw-duck-up svg{width:100%;height:100%;overflow:visible;display:block;filter:drop-shadow(0 5px 4px rgba(0,0,0,.3))}
.iw-duck-b svg{animation:iw-duck-bob 1.9s calc(var(--i)*-270ms) ease-in-out infinite}
@keyframes iw-duck-bob{0%,100%{transform:translateY(-4%) rotate(-4deg)}50%{transform:translateY(4%) rotate(4deg)}}
.iw-duck-b:not(:disabled):active svg{transform:scale(.9);animation:none}
.iw-duck-up{position:absolute;left:0;top:0;z-index:2;pointer-events:none;transform:translate(var(--x1),var(--y1)) scale(var(--s))}
.iw-duck-up::before{content:"";position:absolute;left:68%;bottom:88%;width:3px;height:400vh;margin-left:-1.5px;background:rgba(255,255,255,.75);border-radius:2px}
.iw-duck-flip{position:relative;width:100%;height:100%;transform-style:preserve-3d;transform:rotateX(180deg);animation:iw-duck-turn .7s 1.15s cubic-bezier(.3,1.3,.5,1) both}
@keyframes iw-duck-turn{from{transform:rotateX(0)}to{transform:rotateX(180deg)}}
.iw-duck-face{position:absolute;inset:0;backface-visibility:hidden;display:grid;place-items:center}
.iw-duck-belly{transform:rotateX(180deg)}
.iw-duck-belly>span{width:86%;aspect-ratio:1.25;border-radius:50%;background:var(--c);display:grid;place-items:center;box-shadow:inset 0 -6px 0 rgba(0,0,0,.14),0 4px 8px rgba(0,0,0,.3)}
.iw-duck-belly>span>span{width:62%;aspect-ratio:1;border-radius:50%;background:#fff;display:grid;place-items:center;padding:8%;box-shadow:inset 0 2px 4px rgba(0,0,0,.25)}
.iw-duck-belly[data-prize="1"]>span{box-shadow:inset 0 -6px 0 rgba(0,0,0,.14),0 0 0 3px var(--iw-gold),0 0 18px var(--iw-gold)}
.iw-duck-none{font:italic 900 clamp(7px,2.4cqmin,11px) "Arial Black",Impact,sans-serif;text-transform:uppercase;color:#7a3140;text-align:center;line-height:1.05}
.iw-duck-rod{position:absolute;left:50%;top:0;width:14%;height:7%;margin-left:-7%;border-radius:0 0 12px 12px;background:linear-gradient(90deg,#8a5a2b,#c98a4b 45%,#8a5a2b);box-shadow:0 3px 6px rgba(0,0,0,.4);z-index:3}
`;

/** A rubber duck, side on, with the ring the hook goes through. */
function Duck({ colour }: { colour: string }) {
  return (
    <svg viewBox="0 0 100 90" aria-hidden="true">
      <circle cx="68" cy="11" r="6" fill="none" stroke="#cfd6de" strokeWidth="3" />
      <path d="M14 54 L2 42 L22 48z" fill={colour} />
      <ellipse cx="48" cy="60" rx="38" ry="23" fill={colour} />
      <ellipse cx="48" cy="67" rx="38" ry="16" fill="rgba(0,0,0,.08)" />
      <circle cx="70" cy="34" r="19" fill={colour} />
      <ellipse cx="42" cy="58" rx="17" ry="10" fill="rgba(0,0,0,.12)" />
      <path d="M86 30 L100 36 L86 42z" fill="#ff8a1f" />
      <circle cx="75" cy="29" r="3.4" fill="#14181c" />
      <circle cx="76" cy="28" r="1.1" fill="#fff" />
      <ellipse cx="60" cy="24" rx="5" ry="3" fill="rgba(255,255,255,.5)" />
    </svg>
  );
}

type Lift = { duck: number; size: number; x1: number; y1: number; s: number };

export function DuckStage({
  plan,
  tiers,
  config,
  skin,
  interactive,
  pace,
  sfx,
  onStart,
  onDone,
}: StageProps<DuckPlan>) {
  // One step: a duck is hooked, lifted and turned over. Which duck never matters.
  const steps = useSteps({
    total: 1,
    interactive,
    pace,
    autoGap: () => 900,
    settle: plan.settle,
    onStart,
    onDone,
  });
  const root = useRef<HTMLDivElement>(null);
  const [lift, setLift] = useState<Lift | null>(null);
  const lifted = useRef(false);
  // Where the duck was floating when it was hooked. Only the lift animation uses it, so it is kept
  // out of the markup: two replays of a ticket end on exactly the same page.
  const from = useRef({ x: 0, y: 0 });
  const up = useRef<HTMLDivElement>(null);

  const hook = useCallback(
    (duck: number) => {
      if (lifted.current) return false;
      lifted.current = true;
      const box = root.current?.getBoundingClientRect();
      const at = root.current?.querySelector(`[data-duck="${duck}"]`)?.getBoundingClientRect();
      const w = box?.width || 300;
      // The duck's laid-out size: its on-screen box wobbles by a hair as the pond turns.
      const size = root.current?.querySelector<HTMLElement>('.iw-duck-b')?.offsetWidth || w * 0.2;
      const s = (w * 0.46) / size;
      from.current = {
        x: at && box ? at.left - box.left : w * 0.4,
        y: at && box ? at.top - box.top : w * 0.5,
      };
      setLift({
        duck,
        size,
        s,
        x1: w / 2 - size / 2,
        y1: (box?.height || w) * 0.36 - (size * 0.9) / 2,
      });
      sfx('tap');
      return true;
    },
    [sfx],
  );

  // Auto-play and an idle player: the plan's own duck is hooked.
  useEffect(() => {
    if (steps.step >= 1) hook(plan.auto);
  }, [steps.step, plan.auto, hook]);
  useLayoutEffect(() => {
    const el = up.current;
    if (!lift || pace !== 'normal' || !el?.animate) return;
    const { x, y } = from.current;
    const end = `translate(${lift.x1}px,${lift.y1}px) scale(${lift.s})`;
    // A small dip as the hook takes the weight, then up and out of the water.
    el.animate(
      [
        { transform: `translate(${x}px,${y}px) scale(1)` },
        { transform: `translate(${x}px,${y + lift.size * 0.06}px) scale(1)`, offset: 0.18 },
        { transform: end },
      ],
      { duration: 1100, easing: 'cubic-bezier(.3,0,.2,1)' },
    );
  }, [lift, pace]);
  useEffect(() => {
    if (!lift || pace !== 'normal') return;
    const t = setTimeout(() => sfx('pop'), 1300);
    return () => clearTimeout(t);
  }, [lift, pace, sfx]);

  const choose = (duck: number) => {
    if (interactive && hook(duck)) steps.advance();
  };

  const prize =
    'tier' in plan.under ? tiers.find((t) => t.id === (plan.under as { tier: string }).tier) : undefined;
  const top = tiers.reduce((a, b) => (b.rank < a.rank ? b : a));
  const colourOf = (i: number) => skin.look[`d${plan.colors[i]}`]!;

  return (
    <div className="iw-duck-stall">
      <span className="iw-duck-awning" aria-hidden="true" />
      <div
        ref={root}
        className="iw-duck"
        data-iw-duck
        style={{ ['--water' as string]: skin.look.water, ['--deep' as string]: skin.look.deep }}
      >
        <style href="iw-duck" precedence="iw">
          {css}
        </style>
        <span className="iw-duck-rod" aria-hidden="true" />
        <div className="iw-duck-ring">
          {Array.from({ length: DUCKS }, (_, i) => {
            const a = (i / DUCKS) * Math.PI * 2;
            return (
              <button
                key={i}
                type="button"
                className="iw-duck-b"
                data-duck={i}
                data-gone={lift?.duck === i ? 1 : 0}
                disabled={!interactive || !!lift}
                style={{
                  left: `${50 + Math.cos(a) * 40}%`,
                  top: `${50 + Math.sin(a) * 40}%`,
                  ['--i' as string]: i,
                }}
                aria-label={`Duck ${i + 1}. Press to hook it`}
                onClick={() => choose(i)}
              >
                <Duck colour={colourOf(i)} />
              </button>
            );
          })}
        </div>
        {lift && (
          <div
            ref={up}
            className="iw-duck-up"
            style={{
              width: lift.size,
              height: lift.size * 0.9,
              ['--x1' as string]: `${lift.x1}px`,
              ['--y1' as string]: `${lift.y1}px`,
              ['--s' as string]: lift.s,
              ['--c' as string]: colourOf(lift.duck),
            }}
            aria-hidden="true"
          >
            <div className="iw-duck-flip">
              <div className="iw-duck-face">
                <Duck colour={colourOf(lift.duck)} />
              </div>
              <div className="iw-duck-face iw-duck-belly" data-prize={prize ? 1 : 0}>
                <span>
                  <span>
                    {prize ? (
                      <Sym
                        id={tierSymbolMap(tiers, skin, config).get(prize.id)!}
                        base={config.assetBase}
                        imageUrl={config.tierSymbols[prize.id]?.imageUrl}
                        hidden
                      />
                    ) : (
                      <span className="iw-duck-none">No prize</span>
                    )}
                  </span>
                </span>
              </div>
            </div>
          </div>
        )}
        {steps.done && (
          <span className="iw-sr">
            {prize ? `Under the duck is a prize: ${prize.name}.` : 'There is no prize under the duck.'}
          </span>
        )}
      </div>
      <span className="iw-duck-counter" aria-hidden="true">
        <small>Top prize</small>
        {top.valueLabel ?? top.name}
      </span>
    </div>
  );
}
