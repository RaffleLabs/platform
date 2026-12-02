import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent as ReactKeyboardEvent, PointerEvent as ReactPointerEvent } from 'react';
import type { StageProps } from '../../kit/game';
import { tierSymbolMap } from '../../kit/game';
import { useSteps } from '../../kit/steps';
import { Sym } from '../../kit/Sym';
import type { ClawPlan } from './plan';

const css = /* css */ `
.iw-claw{position:absolute;inset:0;display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1fr) auto;gap:3%}
.iw-claw-box{position:relative;justify-self:center;height:100%;aspect-ratio:1/1.2;max-width:100%;display:grid;grid-template-rows:auto minmax(0,1fr);container-type:inline-size;border-radius:24px;padding:3.2%;background:linear-gradient(180deg,var(--iw-highlight),var(--iw-highlight-deep));box-shadow:inset 0 3px 0 rgba(255,255,255,.4),inset 0 -6px 0 rgba(0,0,0,.25),0 0 26px -6px var(--iw-glow)}
.iw-claw-sign{display:flex;align-items:baseline;justify-content:center;gap:.5em;margin-bottom:3.2%;padding:3.4% 2%;border-radius:14px;background:#14181c;color:var(--iw-gold);font:italic 900 clamp(15px,7.4cqw,36px)/1 "Arial Black",Impact,sans-serif;text-transform:uppercase;white-space:nowrap;text-shadow:0 0 16px var(--iw-gold);box-shadow:inset 0 0 0 2px rgba(255,255,255,.14)}
.iw-claw-sign small{font:800 clamp(8px,2.7cqw,13px) system-ui,sans-serif;letter-spacing:.2em;color:#fff;text-shadow:none}
.iw-claw-glass{position:relative;width:100%;height:100%;border-radius:5%;overflow:hidden;touch-action:none;background:radial-gradient(circle at 50% 24%,#2a3350,#10141f 75%);box-shadow:inset 0 0 0 3px #0d1016,inset 0 0 40px rgba(0,0,0,.6)}
.iw-claw-glass[data-live="1"]{cursor:ew-resize}
.iw-claw-glass:focus-visible{outline:3px solid var(--iw-gold);outline-offset:3px}
.iw-claw-glass::after{content:"";position:absolute;inset:0;pointer-events:none;background:linear-gradient(115deg,transparent 30%,rgba(255,255,255,.1) 38%,transparent 46%,transparent 58%,rgba(255,255,255,.06) 62%,transparent 68%);z-index:4}
.iw-claw-rail{position:absolute;left:0;right:0;top:4%;height:3%;background:linear-gradient(180deg,#e9edf2,#8892a0);box-shadow:0 2px 4px rgba(0,0,0,.5)}
.iw-claw-arm{position:absolute;top:0;height:100%;width:24%;margin-left:-12%;left:calc(var(--x)*100%);transition:left var(--mx,.12s) ease-in-out;z-index:2;pointer-events:none}
.iw-claw-car{position:absolute;left:25%;top:2.4%;width:50%;height:6.4%;border-radius:22%;background:linear-gradient(180deg,#f4f6f8,#9aa3b2);box-shadow:0 2px 4px rgba(0,0,0,.5)}
.iw-claw-cable{position:absolute;left:50%;top:8%;width:4%;margin-left:-2%;height:calc(var(--d)*1%);background:#cfd6de;transition:height .65s ease-in-out}
.iw-claw-head{position:absolute;left:0;width:100%;top:calc(7.5% + var(--d)*1%);transition:top .65s ease-in-out}
.iw-claw-head svg{display:block;width:100%;overflow:visible}
.iw-claw-prong{transition:transform .22s ease-in-out;transform-box:view-box}
.iw-claw-head[data-closed="0"] .iw-claw-l{transform:rotate(15deg)}
.iw-claw-head[data-closed="0"] .iw-claw-r{transform:rotate(-15deg)}
.iw-claw-l{transform-origin:42px 20px}
.iw-claw-r{transform-origin:58px 20px}
.iw-claw-cap{position:absolute;width:17%;aspect-ratio:1;margin:-8.5% 0 0 -8.5%;border-radius:50%;background:radial-gradient(circle at 34% 24%,rgba(255,255,255,.75),transparent 26%),linear-gradient(180deg,var(--c) 0 47%,#14181c 47% 53%,#eef1f5 53%);box-shadow:inset 0 -5px 0 rgba(0,0,0,.16),0 4px 6px rgba(0,0,0,.45)}
.iw-claw-cap[data-taken="1"]{visibility:hidden}
.iw-claw-held{position:absolute;left:50%;top:62%;width:70.8%;margin:0 0 0 -35.4%}
.iw-claw-held[data-fall="1"]{animation:iw-claw-fall .45s ease-in both}
@keyframes iw-claw-fall{to{transform:translateY(260%);opacity:0}}
.iw-claw-chute{position:absolute;left:3%;bottom:0;width:25%;height:27%;border-radius:14% 14% 0 0;background:#0a0d12;box-shadow:inset 0 0 0 3px var(--iw-highlight),inset 0 10px 18px rgba(0,0,0,.8);display:grid;place-items:start center;padding-top:8%;color:var(--iw-accent-text);font:italic 900 clamp(8px,2.6cqmin,13px) "Arial Black",Impact,sans-serif;letter-spacing:.06em;text-transform:uppercase}
.iw-claw-floor{position:absolute;left:0;right:0;bottom:0;height:9%;background:linear-gradient(180deg,#1a2030,#0c0f16)}
.iw-claw-open{position:absolute;inset:0;z-index:5;display:grid;place-items:center;background:rgba(8,10,14,.62);animation:iw-fade .25s both}
.iw-claw-big{position:relative;width:52%;aspect-ratio:1}
.iw-claw-half{position:absolute;left:0;width:100%;height:50%}
.iw-claw-top{top:0;border-radius:999px 999px 0 0;background:radial-gradient(circle at 32% 34%,rgba(255,255,255,.7),transparent 30%),var(--c);box-shadow:inset 0 -6px 0 rgba(0,0,0,.18);transform-origin:8% 100%;animation:iw-claw-lid .5s .15s cubic-bezier(.3,1.4,.5,1) both}
@keyframes iw-claw-lid{to{transform:translateY(-34%) rotate(-38deg)}}
.iw-claw-bottom{bottom:0;border-radius:0 0 999px 999px;background:#eef1f5;box-shadow:inset 0 -8px 0 rgba(0,0,0,.14),0 10px 20px rgba(0,0,0,.5)}
.iw-claw-prize{position:absolute;inset:10% 18% 24%;display:grid;place-items:center;animation:iw-pop .5s .35s cubic-bezier(.3,1.5,.5,1) both}
.iw-claw-prize[data-prize="1"]{filter:drop-shadow(0 0 16px var(--iw-gold))}
.iw-claw-none{font:italic 900 clamp(13px,5cqmin,24px) "Arial Black",Impact,sans-serif;text-transform:uppercase;color:#ffd7dd;background:#3a1620;border:3px solid #c2485d;border-radius:999px;padding:.25em .8em;transform:rotate(-6deg)}
.iw-claw-actions{display:flex;justify-content:center;align-items:center;gap:10px;min-width:0}
.iw-claw-actions .iw-btn{flex:0 1 220px;min-width:0}
.iw-claw-move{flex:none;width:52px;height:52px;border-radius:50%;appearance:none;border:2px solid var(--iw-highlight);background:var(--iw-surface);color:var(--iw-text);font-size:20px;font-weight:900;cursor:pointer;box-shadow:0 0 14px -4px var(--iw-glow)}
.iw-claw-move:disabled{opacity:.4;cursor:default}
`;

type Phase = 'idle' | 'down' | 'grip' | 'up' | 'carry' | 'drop' | 'open';
/** Where the prize chute is, across the glass. */
const CHUTE = 0.155;
const LEFT = 0.36;
const RIGHT = 0.92;

export function ClawStage({
  plan,
  tiers,
  config,
  skin,
  interactive,
  pace,
  sfx,
  onStart,
  onDone,
}: StageProps<ClawPlan>) {
  // One step: the claw goes down, comes back with a capsule and drops it in the chute. Where the
  // player sends the claw only chooses which capsule it picks up; they all open the same way.
  const steps = useSteps({
    total: 1,
    interactive,
    pace,
    autoGap: () => 900,
    settle: plan.settle,
    onStart,
    onDone,
  });
  const [x, setX] = useState(plan.start);
  const [phase, setPhase] = useState<Phase>('idle');
  const [taken, setTaken] = useState<number | null>(null);
  const at = useRef(plan.start);
  at.current = x;
  const sfxRef = useRef(sfx);
  sfxRef.current = sfx;
  const started = steps.step >= 1;

  useEffect(() => {
    if (!started) return;
    // The capsule on top of the pile nearest to the claw. The claw lines itself up with it.
    const top = plan.capsules.flatMap((c, i) => (c.row === 0 ? [{ i, x: c.x }] : []));
    const pick = top.reduce((a, b) => (Math.abs(b.x - at.current) < Math.abs(a.x - at.current) ? b : a));
    setTaken(pick.i);
    if (pace !== 'normal') {
      setPhase('open');
      return;
    }
    setX(pick.x);
    const run: [Phase, number, (() => void)?][] = [
      ['down', 150],
      ['grip', 800, () => sfxRef.current('pop')],
      ['up', 1050],
      ['carry', 1700, () => setX(CHUTE)],
      ['drop', 2450, () => sfxRef.current('drop')],
      ['open', 2900, () => sfxRef.current('pop')],
    ];
    const timers = run.map(([p, ms, also]) =>
      setTimeout(() => {
        setPhase(p);
        also?.();
      }, ms),
    );
    return () => timers.forEach(clearTimeout);
  }, [started, pace, plan.capsules]);

  const live = interactive && !started;
  const move = (to: number) => {
    setX(Math.min(RIGHT, Math.max(LEFT, to)));
    steps.touch();
  };
  const drag = (e: ReactPointerEvent<HTMLDivElement>) => {
    if (!live || (e.pointerType !== 'touch' && e.buttons === 0)) return;
    const r = e.currentTarget.getBoundingClientRect();
    move((e.clientX - r.left) / Math.max(1, r.width));
  };
  const grab = () => steps.advance() && sfx('tap');
  // With a keyboard the glass is one stop: the arrow keys slide the claw, Enter or Space grabs.
  const keys = (e: ReactKeyboardEvent<HTMLDivElement>) => {
    if (!live) return;
    if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') move(x + (e.key === 'ArrowLeft' ? -0.07 : 0.07));
    else if (e.key === 'Enter' || e.key === ' ') grab();
    else return;
    e.preventDefault();
  };

  const prize =
    'tier' in plan.inside ? tiers.find((t) => t.id === (plan.inside as { tier: string }).tier) : undefined;
  const top = tiers.reduce((a, b) => (b.rank < a.rank ? b : a));
  const colour = (c: number) => skin.look[`c${c}`]!;
  const holding = phase === 'grip' || phase === 'up' || phase === 'carry' || phase === 'drop';
  const lowered = phase === 'down' || phase === 'grip';
  const heldColour = taken === null ? colour(0) : colour(plan.capsules[taken]!.c);

  return (
    <div className="iw-claw" data-iw-claw data-phase={phase}>
      <style href="iw-claw" precedence="iw">
        {css}
      </style>
      <div className="iw-claw-box">
        <div className="iw-claw-sign" aria-hidden="true">
          <small>Top prize</small>
          {top.valueLabel ?? top.name}
        </div>
        <div
          className="iw-claw-glass"
          data-live={live ? 1 : 0}
          onPointerDown={drag}
          onPointerMove={drag}
          onKeyDown={keys}
          {...(live && {
            tabIndex: 0,
            role: 'slider',
            'aria-label': 'Claw position. Arrow keys move it, Enter grabs',
            'aria-valuemin': 0,
            'aria-valuemax': 100,
            'aria-valuenow': Math.round(((x - LEFT) / (RIGHT - LEFT)) * 100),
          })}
        >
          <span className="iw-claw-floor" />
          <span className="iw-claw-chute">Prizes</span>
          {plan.capsules.map((c, i) => (
            <span
              key={i}
              className="iw-claw-cap"
              data-taken={taken === i && phase !== 'idle' && phase !== 'down' ? 1 : 0}
              style={{
                left: `${c.x * 100}%`,
                top: c.row === 0 ? '71%' : '85%',
                ['--c' as string]: colour(c.c),
              }}
            />
          ))}
          <span className="iw-claw-rail" />
          <div
            className="iw-claw-arm"
            style={{
              ['--x' as string]: x,
              ['--d' as string]: lowered ? 45 : 5,
              ['--mx' as string]: phase === 'carry' ? '.7s' : phase === 'idle' ? '.12s' : '.14s',
            }}
            aria-hidden="true"
          >
            <span className="iw-claw-car" />
            <span className="iw-claw-cable" />
            <div
              className="iw-claw-head"
              data-closed={phase === 'grip' || phase === 'up' || phase === 'carry' ? 1 : 0}
            >
              <svg viewBox="0 0 100 100">
                <rect x="38" y="0" width="24" height="22" rx="5" fill="#cfd6de" />
                <g className="iw-claw-prong iw-claw-l">
                  <path
                    d="M42 20 L20 50 L30 88"
                    fill="none"
                    stroke="#e9edf2"
                    strokeWidth="9"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                  />
                </g>
                <g className="iw-claw-prong iw-claw-r">
                  <path
                    d="M58 20 L80 50 L70 88"
                    fill="none"
                    stroke="#e9edf2"
                    strokeWidth="9"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                  />
                </g>
              </svg>
              {holding && (
                <span
                  className="iw-claw-cap iw-claw-held"
                  data-fall={phase === 'drop' ? 1 : 0}
                  style={{ ['--c' as string]: heldColour }}
                />
              )}
            </div>
          </div>
          {phase === 'open' && (
            <div className="iw-claw-open" aria-hidden="true">
              <div className="iw-claw-big" style={{ ['--c' as string]: heldColour }}>
                <span className="iw-claw-half iw-claw-bottom" />
                <span className="iw-claw-prize" data-prize={prize ? 1 : 0}>
                  {prize ? (
                    <Sym
                      id={tierSymbolMap(tiers, skin, config).get(prize.id)!}
                      base={config.assetBase}
                      imageUrl={config.tierSymbols[prize.id]?.imageUrl}
                      hidden
                    />
                  ) : (
                    <span className="iw-claw-none">Empty</span>
                  )}
                </span>
                <span className="iw-claw-half iw-claw-top" />
              </div>
            </div>
          )}
        </div>
      </div>
      <div className="iw-claw-actions" style={{ visibility: started ? 'hidden' : undefined }}>
        <button
          type="button"
          className="iw-claw-move"
          tabIndex={-1}
          disabled={!live}
          onClick={() => move(x - 0.14)}
          aria-label="Move the claw left"
        >
          ◀
        </button>
        <button
          type="button"
          className="iw-btn iw-btn-xl"
          disabled={!live}
          onClick={grab}
          data-iw-action="grab"
        >
          GRAB
        </button>
        <button
          type="button"
          className="iw-claw-move"
          tabIndex={-1}
          disabled={!live}
          onClick={() => move(x + 0.14)}
          aria-label="Move the claw right"
        >
          ▶
        </button>
      </div>
      {steps.done && (
        <span className="iw-sr">
          {prize ? `The capsule held a prize: ${prize.name}.` : 'The capsule was empty.'}
        </span>
      )}
    </div>
  );
}
