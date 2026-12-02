import { useCallback, useEffect, useRef, useState } from 'react';
import type { StageProps } from '../../kit/game';
import { tierSymbolMap } from '../../kit/game';
import { useSteps } from '../../kit/steps';
import { Sym } from '../../kit/Sym';
import { BALLOONS, POPS } from './plan';
import type { BalloonPlan } from './plan';

const css = /* css */ `
.iw-balloon{position:absolute;inset:0;display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:auto minmax(0,1fr);gap:2%}
.iw-balloon-left{justify-self:center;display:flex;align-items:center;gap:8px;padding:8px 18px;border-radius:999px;border:3px solid var(--iw-highlight);background:color-mix(in oklab,var(--iw-surface) 80%,transparent);box-shadow:0 0 14px -4px var(--iw-glow);font-weight:900;font-style:italic;font-size:13px;letter-spacing:.08em;text-transform:uppercase}
.iw-balloon-left i{width:14px;height:14px;border-radius:50%;background:var(--iw-highlight);box-shadow:0 0 8px var(--iw-glow)}
.iw-balloon-left i[data-used="1"]{background:var(--iw-surface2);box-shadow:none}
.iw-balloon-grid{display:grid;grid-template-columns:repeat(3,1fr);grid-template-rows:repeat(4,1fr);gap:0 3%;aspect-ratio:1/1.26;height:100%;max-width:100%;justify-self:center}
.iw-balloon-b{position:relative;appearance:none;border:0;background:none;padding:0;margin:0;cursor:pointer;min-width:44px;min-height:44px;font:inherit;color:inherit;-webkit-tap-highlight-color:transparent}
.iw-balloon-b:disabled{cursor:default}
.iw-balloon-b{transition:transform .45s cubic-bezier(.3,1.4,.5,1)}.iw-balloon[data-done] .iw-balloon-b:has([data-prize="1"]){transform:scale(1.7);z-index:2}
.iw-balloon-b svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible;transform-origin:50% 40%;animation:iw-balloon-bob 2.8s calc(var(--i)*-330ms) ease-in-out infinite;will-change:transform}
@keyframes iw-balloon-bob{0%,100%{transform:translateY(-3%) rotate(-3deg)}50%{transform:translateY(3%) rotate(3deg)}}
.iw-balloon-b:not(:disabled):active svg{transform:scale(.92);animation:none}
.iw-balloon-b[data-popped="1"] svg{animation:iw-balloon-burst .2s ease-out both}
@keyframes iw-balloon-burst{to{transform:scale(1.5);opacity:0}}
.iw-balloon-b[data-away="1"] svg{animation:iw-balloon-away .9s calc(var(--i)*45ms) ease-in both}
@keyframes iw-balloon-away{to{transform:translateY(-360%) rotate(8deg);opacity:0}}
.iw-balloon-in{position:absolute;inset:8% 12% 28%;display:grid;place-items:center;animation:iw-pop .45s .08s cubic-bezier(.3,1.5,.5,1) both}
.iw-balloon-in[data-prize="1"]{filter:drop-shadow(0 0 14px var(--iw-gold));animation:iw-pop .45s .08s cubic-bezier(.3,1.5,.5,1) both,iw-pulse .8s .6s ease-in-out infinite}
.iw-balloon-none{font-weight:900;font-style:italic;font-size:clamp(11px,3.6cqmin,16px);letter-spacing:.06em;text-transform:uppercase;color:var(--iw-muted);border:2px dashed var(--iw-line);border-radius:999px;padding:.3em .7em}
.iw-balloon-bit{position:absolute;left:50%;top:38%;width:12%;height:9%;margin:-5%;border-radius:40% 60% 50% 50%;background:var(--c);pointer-events:none;animation:iw-balloon-bit .5s ease-out both}
@keyframes iw-balloon-bit{from{transform:translate(0,0) rotate(0) scale(1);opacity:1}to{transform:translate(var(--dx),var(--dy)) rotate(220deg) scale(.4);opacity:0}}
`;

export function BalloonStage({
  plan,
  tiers,
  config,
  skin,
  interactive,
  pace,
  sfx,
  onStart,
  onDone,
}: StageProps<BalloonPlan>) {
  // One step per pop. Which balloon is popped never matters: each pop shows the next planned find.
  const total = plan.finds.length;
  const steps = useSteps({
    total,
    interactive,
    pace,
    autoGap: (i) => plan.gaps[i] ?? 650,
    settle: plan.settle,
    onStart,
    onDone,
  });
  const [popped, setPopped] = useState<number[]>([]);
  const ref = useRef<number[]>([]);

  const pop = useCallback(
    (b: number) => {
      if (ref.current.includes(b) || ref.current.length >= total) return false;
      ref.current = [...ref.current, b];
      setPopped(ref.current);
      sfx('pop');
      return true;
    },
    [sfx, total],
  );

  // The step counter is the truth. If it is ahead of the balloons popped (auto-play, idle), pop
  // more in the plan's own order until they agree.
  useEffect(() => {
    while (ref.current.length < steps.step) {
      const b = plan.autoOrder.find((x) => !ref.current.includes(x));
      if (b === undefined || !pop(b)) break;
    }
  }, [steps.step, plan.autoOrder, pop]);

  const choose = (b: number) => {
    if (interactive && pop(b)) steps.advance();
  };

  const over = popped.length >= total;
  const symbols = tierSymbolMap(tiers, skin, config);
  const last = plan.finds[total - 1]!;
  const prize = 'tier' in last ? tiers.find((t) => t.id === last.tier) : undefined;

  return (
    <div
      className="iw-balloon"
      data-done={steps.done ? 1 : undefined}
      data-iw-balloon
      data-iw-pops-left={Math.max(0, total - popped.length)}
    >
      <style href="iw-balloon" precedence="iw">
        {css}
      </style>
      <div className="iw-balloon-left" aria-hidden="true">
        Pops
        {Array.from({ length: POPS }, (_, k) => (
          <i key={k} data-used={k < popped.length ? 1 : 0} />
        ))}
      </div>
      <div className="iw-balloon-grid">
        {Array.from({ length: BALLOONS }, (_, b) => {
          const k = popped.indexOf(b);
          const find = k >= 0 ? plan.finds[k]! : null;
          const tier = find && 'tier' in find ? tiers.find((t) => t.id === find.tier) : undefined;
          const colour = skin.look[`c${plan.colors[b]}`]!;
          return (
            <button
              key={b}
              type="button"
              className="iw-balloon-b"
              data-balloon={b}
              data-popped={find ? 1 : 0}
              data-away={over && !find && pace === 'normal' ? 1 : 0}
              disabled={!interactive || over || !!find}
              style={{ ['--i' as string]: b, ['--c' as string]: colour }}
              aria-label={
                find ? `Balloon ${b + 1}: ${tier ? tier.name : 'empty'}` : `Balloon ${b + 1}. Press to pop`
              }
              onClick={() => choose(b)}
            >
              <svg viewBox="0 0 100 120" aria-hidden="true">
                <path d="M50 96 q-7 10 0 22" fill="none" stroke="rgba(255,255,255,.55)" strokeWidth="2" />
                <ellipse cx="50" cy="46" rx="36" ry="43" fill={colour} />
                <path d="M44 88 h12 l-6 9z" fill={colour} />
                <ellipse
                  cx="36"
                  cy="30"
                  rx="8"
                  ry="14"
                  fill="rgba(255,255,255,.45)"
                  transform="rotate(-22 36 30)"
                />
              </svg>
              {find &&
                pace === 'normal' &&
                !over &&
                [0, 1, 2, 3, 4, 5, 6].map((n) => (
                  <span
                    key={n}
                    className="iw-balloon-bit"
                    style={{
                      ['--dx' as string]: `${Math.cos(n * 0.9 + b) * 520}%`,
                      ['--dy' as string]: `${Math.sin(n * 0.9 + b) * 520}%`,
                    }}
                  />
                ))}
              {find && (
                <span className="iw-balloon-in" data-prize={tier ? 1 : 0}>
                  {tier ? (
                    <Sym
                      id={symbols.get(tier.id)!}
                      base={config.assetBase}
                      imageUrl={config.tierSymbols[tier.id]?.imageUrl}
                      hidden
                    />
                  ) : (
                    <span className="iw-balloon-none">Empty</span>
                  )}
                </span>
              )}
            </button>
          );
        })}
      </div>
      {steps.done && (
        <span className="iw-sr">
          {prize ? `A balloon held a prize: ${prize.name}.` : 'The balloons were empty.'}
        </span>
      )}
    </div>
  );
}
