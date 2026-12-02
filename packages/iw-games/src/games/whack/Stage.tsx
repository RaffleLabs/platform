import { useEffect, useRef, useState } from 'react';
import { asset, symbolUrl } from '../../kit/config';
import type { StageProps } from '../../kit/game';
import { tierSymbolMap } from '../../kit/game';
import { clamp01, easeOutBack, pixiCss, usePixiScene } from '../../kit/pixi';
import type { Scene } from '../../kit/pixi';
import { useSteps } from '../../kit/steps';
import { HOLES } from './plan';
import type { WhackPlan } from './plan';

const css = /* css */ `
.iw-whack-holes{position:absolute;inset:11% 2.5% 4%;display:grid;grid-template-columns:repeat(3,1fr);grid-template-rows:repeat(3,1fr)}
.iw-whack-holes button{position:relative;appearance:none;border:0;background:transparent;padding:0;cursor:pointer;border-radius:24px;min-width:44px;min-height:44px;touch-action:manipulation;-webkit-tap-highlight-color:transparent}
.iw-whack-hammer{position:absolute;inset:0;pointer-events:none;animation:iw-whack-gone .42s both}
@keyframes iw-whack-gone{0%,70%{opacity:1}100%{opacity:0}}
.iw-whack-hammer i{position:absolute;left:58%;top:-8%;width:13%;height:74%;border-radius:999px;background:linear-gradient(90deg,#8a5a2b,#c98a4b 45%,#8a5a2b);transform-origin:50% 100%;animation:iw-whack-swing .3s cubic-bezier(.3,0,.2,1) both;box-shadow:0 3px 5px rgba(0,0,0,.4)}
.iw-whack-hammer i::before{content:"";position:absolute;left:-190%;top:-6%;width:480%;height:44%;border-radius:18%;background:repeating-linear-gradient(90deg,transparent 0 22%,rgba(0,0,0,.18) 22% 25%),linear-gradient(180deg,#e2a868,#b9783f 55%,#8a5a2b);box-shadow:inset 0 3px 0 rgba(255,255,255,.35),inset 0 -4px 0 rgba(0,0,0,.25),0 4px 6px rgba(0,0,0,.45)}
@keyframes iw-whack-swing{0%{transform:rotate(38deg)}30%{transform:rotate(-58deg)}45%{transform:rotate(-50deg)}100%{transform:rotate(10deg)}}
.iw-whack-hammer b{position:absolute;left:50%;top:-4%;transform:translateX(-50%);font:italic 900 clamp(15px,6cqw,26px) "Arial Black",Impact,sans-serif;color:#fff;text-shadow:0 2px 0 #c2410c,0 0 12px #f59e0b;-webkit-text-stroke:1.5px #c2410c;white-space:nowrap;animation:iw-whack-bonk .42s cubic-bezier(.3,1.6,.5,1) both}
@keyframes iw-whack-bonk{0%{transform:translateX(-50%) scale(.3) rotate(-10deg)}45%{transform:translateX(-50%) scale(1.15) rotate(-6deg)}100%{transform:translateX(-50%) translateY(-40%) scale(1) rotate(-6deg)}}
`;

const W = 600;
const H = 600;
const hex = (c: string | undefined) => parseInt((c ?? '#ffffff').slice(1), 16);
const holeX = (i: number) => 110 + (i % 3) * 190;
const holeY = (i: number) => 228 + Math.floor(i / 3) * 160;
/** Drawn size of a character picture (they are square, standing on their bottom edge). */
const SIZE = 200;
/** How much larger the sign holder is drawn. */
const FINALE = 1.6;

/** The corners of a star burst, for `Graphics.poly`. */
const starShape = (outer: number, inner: number, spikes = 10) =>
  Array.from({ length: spikes * 2 }, (_, i) => {
    const r = i % 2 ? inner : outer;
    const a = (i * Math.PI) / spikes;
    return [Math.cos(a) * r, Math.sin(a) * r];
  }).flat();

/** A tap on a hole: when, and whether one of them was up to be bonked. */
type Whack = { hole: number; at: number; hit: boolean; peek?: boolean };

/** Before the round one of them peeks out of a hole at a time, so there is always something to bonk. */
const peek = (now: number) => {
  const k = Math.floor(now / 1100);
  const local = now - k * 1100;
  return { hole: (k * 4) % HOLES, up: Math.min(clamp01(local / 140), clamp01((950 - local) / 140)) };
};
type WhackScene = Scene & { startAt: number | null; whacks: Whack[]; instant: boolean };

export function WhackStage({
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
}: StageProps<WhackPlan>) {
  const steps = useSteps({
    total: 1,
    interactive,
    pace,
    autoGap: () => 700,
    settle: plan.settle,
    onStart,
    onDone,
  });
  const host = useRef<HTMLDivElement>(null);
  const startAt = useRef<number | null>(null);
  const whacks = useRef<Whack[]>([]);

  const { scene, status, built } = usePixiScene<WhackScene>(
    host,
    W,
    H,
    (PIXI, app) => {
      const look = skin.look;
      const art = (name: string) => asset(config, `characters/${look.critter}-${name}.webp`);
      // Flat colour first, so there is ground to stand on before (or without) the picture.
      app.stage.addChild(
        new PIXI.Graphics().rect(0, 0, W, H).fill(hex(look.ground)),
        app.image(asset(config, look.texture!), 0, 0, W, H),
      );
      /** A picture standing on a point: it grows and squashes from its feet. */
      const standing = (name: string) => {
        const g = app.sprite(art(name), SIZE);
        g.pivot.set(0, SIZE / 2);
        g.visible = false;
        return g;
      };
      const critters = Array.from({ length: HOLES }, (_, i) => {
        const x = holeX(i);
        const y = holeY(i);
        // The empty hole. The pictures bring their own mound, which covers it while they are up.
        app.stage.addChild(
          new PIXI.Graphics()
            .ellipse(x, y - 14, 70, 24)
            .fill(hex(look.rim))
            .ellipse(x, y - 16, 58, 17)
            .fill(hex(look.hole)),
        );
        const up = standing('up');
        const bonked = standing('bonked');
        up.position.set(x, y);
        bonked.position.set(x, y);
        app.stage.addChild(up, bonked);
        return { up, bonked, x, y };
      });
      // The last one, holding the sign. Drawn larger and on top of everything, kept inside the picture.
      const fx = Math.min(W - 136, Math.max(104, holeX(plan.finale.hole)));
      const finale = new PIXI.Container();
      finale.position.set(fx, holeY(plan.finale.hole));
      finale.visible = false;
      const holder = app.sprite(art('sign'), SIZE);
      holder.position.set(0, -SIZE / 2);
      finale.addChild(holder);
      if ('tier' in plan.holds) {
        const id = tierSymbolMap(tiers, skin, config).get(plan.holds.tier)!;
        const icon = app.sprite(
          config.tierSymbols[plan.holds.tier]?.imageUrl ?? symbolUrl(config, id),
          SIZE * Number(look.signSize),
          id,
        );
        icon.position.set((Number(look.signX) - 0.5) * SIZE, (Number(look.signY) - 1) * SIZE);
        finale.addChild(icon);
      } else {
        // No prize: a plain cross on the sign, so a blank board is never mistaken for a slow picture.
        const r = SIZE * Number(look.signSize) * 0.26;
        const cross = new PIXI.Graphics()
          .moveTo(-r, -r)
          .lineTo(r, r)
          .moveTo(r, -r)
          .lineTo(-r, r)
          .stroke({ width: r * 0.55, color: 0xb23a4a, cap: 'round' });
        cross.position.set((Number(look.signX) - 0.5) * SIZE, (Number(look.signY) - 1) * SIZE);
        finale.addChild(cross);
      }
      app.stage.addChild(finale);
      // The flash under the hammer. (The hammer itself is drawn in the page, so it answers the finger at once.)
      const pow = new PIXI.Graphics()
        .poly(starShape(70, 34))
        .fill(0xffffff)
        .poly(starShape(46, 22))
        .fill(theme.pixi.gold);
      const puff = new PIXI.Graphics().circle(0, 0, 40).stroke({ width: 6, color: 0xffffff, alpha: 0.7 });
      pow.visible = puff.visible = false;
      app.stage.addChild(pow, puff);
      const s: WhackScene = {
        startAt: null,
        whacks: [],
        instant: false,
        frame(now) {
          const t = s.startAt === null ? -1 : s.instant ? plan.finale.at + 5000 : now - s.startAt;
          critters.forEach((cr, hole) => {
            let up = 0;
            let bonk = 0;
            let dizzy = false;
            if (t < 0 && !s.instant) {
              const idle = peek(now);
              if (idle.hole === hole) up = idle.up;
            }
            // The one that was peeking when the round began, if the first tap bonked it.
            const first = s.whacks[0];
            if (first?.peek && first.hole === hole && t >= 0 && t < 480) {
              dizzy = true;
              bonk = Math.max(0, 1 - t / 260);
              up = clamp01(1 - (t - 320) / 160);
            }
            for (const pop of plan.pops) {
              if (pop.hole !== hole || t < pop.at || t > pop.at + pop.up) continue;
              const local = t - pop.at;
              up = Math.min(clamp01(local / 140), clamp01((pop.up - local) / 140));
              const hit = s.whacks.find((w) => w.hole === hole && w.at >= pop.at && w.at <= pop.at + pop.up);
              if (hit) {
                const since = t - hit.at;
                dizzy = true;
                bonk = Math.max(0, 1 - since / 260);
                up = Math.min(up, clamp01(1 - (since - 320) / 160));
              }
            }
            // The one in the last hole steps aside for the sign holder.
            if (hole === plan.finale.hole && t >= plan.finale.at) up = 0;
            cr.up.visible = up > 0 && !dizzy;
            cr.bonked.visible = up > 0 && dizzy;
            const shown = dizzy ? cr.bonked : cr.up;
            shown.scale.set(up * (1 + bonk * 0.16), up * (1 - bonk * 0.24));
          });
          const lw = s.whacks[s.whacks.length - 1];
          const mt = lw && !s.instant ? t - lw.at : 1e9;
          const flash = lw?.hit ? pow : puff;
          pow.visible = puff.visible = false;
          flash.visible = mt > 60 && mt < 280;
          if (lw && flash.visible) {
            const k = (mt - 60) / 220;
            flash.position.set(holeX(lw.hole), holeY(lw.hole) - (lw.hit ? 96 : 16));
            flash.scale.set(lw.hit ? 0.5 + k : 0.4 + k * 1.2, lw.hit ? 0.5 + k : 0.2 + k * 0.5);
            flash.alpha = 1 - k;
            flash.rotation = lw.hit ? k : 0;
          }
          app.stage.y =
            mt > 60 && mt < 200 ? 6 * Math.sin(((mt - 60) / 140) * Math.PI * 2) * (1 - (mt - 60) / 140) : 0;
          const rise = t >= plan.finale.at ? easeOutBack(clamp01((t - plan.finale.at) / 420)) : 0;
          finale.visible = rise > 0;
          finale.scale.set(FINALE * rise);
        },
      };
      return s;
    },
    [plan, skin, theme],
  );

  useEffect(() => {
    if (steps.step >= 1 && startAt.current === null) startAt.current = performance.now();
    const s = scene.current;
    if (!s) return;
    s.startAt = startAt.current;
    s.whacks = whacks.current;
    s.instant = pace !== 'normal';
  }, [steps.step, pace, status, built, scene]);

  // The hammer: one swing per tap, drawn over the hole that was tapped.
  const [swings, setSwings] = useState<{ id: number; hole: number; hit: boolean }[]>([]);
  const swingId = useRef(0);
  const tap = (hole: number) => {
    if (!interactive) return;
    // The round starts with the first tap, so that tap lands at time zero. It can bonk the one that
    // was peeking out while the game waited.
    const waiting = steps.step === 0 && startAt.current === null;
    const idle = peek(performance.now());
    if (steps.step === 0) steps.advance();
    else steps.touch();
    const at = startAt.current === null ? 0 : performance.now() - startAt.current;
    // Generous on purpose: one that is on its way up or down still counts as bonked.
    const hit = waiting
      ? pace === 'normal' && idle.hole === hole && idle.up > 0.15
      : at < plan.finale.at &&
        plan.pops.some((pop) => pop.hole === hole && at >= pop.at - 60 && at <= pop.at + pop.up + 60);
    sfx(hit ? 'whack' : 'tap');
    setSwings((list) => [...list.slice(-3), { id: ++swingId.current, hole, hit }]);
    {
      whacks.current.push({ hole, at, hit, peek: waiting && hit });
      if (whacks.current.length > 40) whacks.current.splice(0, whacks.current.length - 40);
    }
  };

  const sign =
    'tier' in plan.holds
      ? `The last one holds up a prize: ${tiers.find((t) => t.id === (plan.holds as { tier: string }).tier)?.name}`
      : 'The last one holds up a sign with a cross: no prize';
  const top = tiers.reduce((a, b) => (b.rank < a.rank ? b : a));
  return (
    <div
      className="iw-pixi"
      data-iw-whack
      data-pixi={status}
      style={{ gridTemplateRows: 'auto minmax(0,1fr)' }}
    >
      <style href="iw-pixi" precedence="iw">
        {pixiCss}
      </style>
      <style href="iw-whack" precedence="iw">
        {css}
      </style>
      <div className="iw-plaque" aria-hidden="true">
        <small>Top prize</small>
        {top.valueLabel ?? top.name}
      </div>
      <div
        ref={host}
        className="iw-pixi-canvas"
        style={{ aspectRatio: `${W} / ${H}`, borderRadius: '7%', overflow: 'hidden' }}
      >
        {status === 'failed' && <div className="iw-pixi-fallback">{steps.done ? sign : 'Round ready'}</div>}
        <div className="iw-whack-holes">
          {Array.from({ length: HOLES }, (_, i) => (
            <button
              key={i}
              type="button"
              disabled={!interactive}
              onPointerDown={() => tap(i)}
              onClick={(e) => e.detail === 0 && tap(i)}
              data-hole={i}
              aria-label={`Hole ${i + 1}`}
            >
              {swings
                .filter((w) => w.hole === i)
                .map((w) => (
                  <span
                    key={w.id}
                    className="iw-whack-hammer"
                    data-hit={w.hit ? 1 : 0}
                    aria-hidden="true"
                    onAnimationEnd={(e) =>
                      e.target === e.currentTarget && setSwings((list) => list.filter((x) => x.id !== w.id))
                    }
                  >
                    <i />
                    {w.hit && <b>BONK!</b>}
                  </span>
                ))}
            </button>
          ))}
        </div>
      </div>
      {steps.done && <span className="iw-sr">{sign}</span>}
    </div>
  );
}
