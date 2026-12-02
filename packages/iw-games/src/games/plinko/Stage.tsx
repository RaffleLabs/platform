import { useEffect, useRef } from 'react';
import { symbolUrl } from '../../kit/config';
import type { StageProps } from '../../kit/game';
import { tierSymbolMap } from '../../kit/game';
import { clamp01, pixiCss, usePixiScene } from '../../kit/pixi';
import type { Scene } from '../../kit/pixi';
import { useSteps } from '../../kit/steps';
import type { Palette } from '../../kit/theme';
import { landingSlot } from './plan';
import type { PlinkoPlan } from './plan';

const labelCss = /* css */ `
.iw-plinko-labels{position:absolute;display:flex;pointer-events:none}
.iw-plinko-labels span{flex:1;min-width:0;text-align:center;font-weight:900;line-height:1;color:var(--iw-on-highlight);white-space:nowrap;overflow:hidden}
.iw-plinko-labels span[data-top="1"]{color:var(--iw-on-gold)}
`;

const W = 600;
const H = 760;
const PEG_TOP = 96;
const PEG_BOTTOM = 590;
const SLOT_Y = 655;

type PlinkoScene = Scene & {
  dropAt: number | null;
  instant: boolean;
  done: boolean;
  /** Where along the top the player is holding the ball (logical x). */
  aim: number;
};
/** The ball can be carried anywhere along the top; the chute then rolls it to the first peg. */
const AIM_MIN = 90;
const AIM_MAX = W - 90;

export function PlinkoStage({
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
}: StageProps<PlinkoPlan>) {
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
  const dropAt = useRef<number | null>(null);
  const aim = useRef(W / 2);
  const sfxRef = useRef(sfx);
  sfxRef.current = sfx;
  const landed = landingSlot(plan.path);

  const { scene, status, built } = usePixiScene<PlinkoScene>(
    host,
    W,
    H,
    (PIXI, app) => {
      const p = theme.pixi;
      const col = (k: string | undefined) => p[(k as keyof Palette) ?? 'glow'];
      const symbols = tierSymbolMap(tiers, skin, config);
      const rows = plan.path.length;
      const n = plan.slots.length;
      const dx = (W - 40) / n;
      const dy = (PEG_BOTTOM - PEG_TOP) / Math.max(1, rows - 1);
      const pegR = Math.min(12, dx * 0.2);
      const ballR = Math.min(19, dx * 0.32);
      const pegX = (row: number, k: number) => W / 2 + (k - row / 2) * dx;
      const slotX = (i: number) => W / 2 + (i - (n - 1) / 2) * dx;

      app.stage.addChild(
        new PIXI.Graphics()
          .roundRect(6, 6, W - 12, H - 12, 34)
          .fill(col(skin.look.board))
          .stroke({ width: 5, color: p.highlight }),
        // A pool of light behind the pegs, so the board has some depth.
        new PIXI.Graphics()
          .ellipse(W / 2, (PEG_TOP + PEG_BOTTOM) / 2 + 40, W * 0.42, 250)
          .fill({ color: p.highlight, alpha: 0.07 }),
        new PIXI.Graphics()
          .ellipse(W / 2, (PEG_TOP + PEG_BOTTOM) / 2 + 60, W * 0.28, 170)
          .fill({ color: p.highlight, alpha: 0.07 }),
      );
      // The chute: two rails that lead the ball to the first peg wherever it is let go.
      app.stage.addChild(
        new PIXI.Graphics()
          .moveTo(46, 44)
          .lineTo(W / 2 - 34, PEG_TOP - 26)
          .moveTo(W - 46, 44)
          .lineTo(W / 2 + 34, PEG_TOP - 26)
          .stroke({ width: 7, color: p.highlight, cap: 'round' }),
      );
      // Slots.
      const glowBin = new PIXI.Graphics()
        .roundRect(slotX(landed) - dx / 2 + 3, SLOT_Y - 26, dx - 6, 110, 12)
        .stroke({ width: 6, color: p.text });
      glowBin.alpha = 0;
      const bins: (import('pixi.js').Container | null)[] = [];
      plan.slots.forEach((s, i) => {
        const isTop = 'tier' in s && s.tier === tiers[0]!.id;
        const bin = new PIXI.Graphics()
          .roundRect(slotX(i) - dx / 2 + 3, SLOT_Y - 26, dx - 6, 110, 12)
          .fill('tier' in s ? (isTop ? p.gold : p.highlight) : p.base)
          .stroke({ width: 2, color: 'tier' in s ? p.base : p.line });
        app.stage.addChild(bin);
        bins.push(null);
        if ('tier' in s) {
          const id = symbols.get(s.tier)!;
          const icon = app.sprite(
            config.tierSymbols[s.tier]?.imageUrl ?? symbolUrl(config, id),
            Math.min(dx * 0.78, 50),
            id,
          );
          icon.position.set(slotX(i), SLOT_Y + 12);
          app.stage.addChild(icon);
          bins[i] = icon;
        }
      });
      app.stage.addChild(glowBin);
      // Pegs.
      const pegs: { g: import('pixi.js').Graphics; hitAt: number; scale: number }[][] = [];
      for (let r = 0; r < rows; r++) {
        pegs.push(
          Array.from({ length: r + 1 }, (_, k) => {
            const g = new PIXI.Graphics()
              .circle(0, 0, pegR * 1.7)
              .fill({ color: col(skin.look.peg), alpha: 0.16 })
              .circle(0, 0, pegR)
              .fill(col(skin.look.peg))
              .circle(-pegR * 0.3, -pegR * 0.3, pegR * 0.35)
              .fill(0xffffff);
            g.position.set(pegX(r, k), PEG_TOP + r * dy);
            app.stage.addChild(g);
            return { g, hitAt: -1, scale: 1 };
          }),
        );
      }
      // The scripted route: start, the peg struck on each row, then the slot.
      const points: { x: number; y: number }[] = [{ x: W / 2, y: 30 }];
      let k = 0;
      for (let r = 0; r < rows; r++) {
        points.push({ x: pegX(r, k), y: PEG_TOP + r * dy - pegR - ballR });
        k += plan.path[r]!;
      }
      points.push({ x: slotX(k), y: SLOT_Y - 2 });
      const ends: number[] = [];
      plan.hops.reduce((acc, h) => (ends.push(acc + h), acc + h), 0);

      const ball = skin.look.ballSymbol
        ? app.sprite(symbolUrl(config, skin.look.ballSymbol), ballR * 2.8, skin.look.ballSymbol)
        : new PIXI.Graphics()
            // A dark rim, so the ball still shows when it comes to rest on a slot of its own colour.
            .circle(0, 0, ballR + 3)
            .fill(0x14181c)
            .circle(0, 0, ballR)
            .fill(col(skin.look.ball))
            .circle(-ballR * 0.35, -ballR * 0.35, ballR * 0.3)
            .fill(0xffffff);
      const baseScale = ball.scale.x;
      ball.position.set(points[0]!.x, points[0]!.y);
      // A short tail behind the falling ball.
      const tail = [0.34, 0.24, 0.16, 0.09].map((alpha, i) => {
        const g = new PIXI.Graphics().circle(0, 0, ballR * (0.86 - i * 0.14)).fill(col(skin.look.ball));
        g.alpha = alpha;
        g.visible = false;
        app.stage.addChild(g);
        return g;
      });
      const trail: { x: number; y: number }[] = [];
      app.stage.addChild(ball);
      // What flies up out of the slot the ball lands in.
      const isWin = 'tier' in plan.slots[landed]!;
      const sparks = Array.from({ length: isWin ? 22 : 10 }, (_, i) => {
        const g = isWin
          ? new PIXI.Graphics().poly([0, -13, 7, 0, 0, 13, -7, 0]).fill(i % 3 ? p.gold : 0xffffff)
          : new PIXI.Graphics().circle(0, 0, 5).fill(p.muted);
        g.visible = false;
        app.stage.addChild(g);
        return {
          g,
          vx: (i - (isWin ? 10.5 : 4.5)) * (isWin ? 0.035 : 0.04),
          vy: -(isWin ? 0.5 + (i % 5) * 0.12 : 0.26 + (i % 4) * 0.07),
        };
      });
      let lastHop = -1;
      let landAt = 0;
      let from = W / 2;

      const s: PlinkoScene = {
        dropAt: null,
        instant: false,
        done: false,
        aim: W / 2,
        frame(now) {
          const total = ends[ends.length - 1]!;
          const elapsed = s.dropAt === null ? -1 : s.instant ? total : Math.min(total, now - s.dropAt);
          if (elapsed < 0) {
            // Waiting: the ball follows the player's finger along the top, with a little bob.
            from += (s.aim - from) * 0.3;
            ball.position.set(from, 30 + (s.instant ? 0 : Math.sin(now / 300) * 3));
          } else {
            let hop = ends.findIndex((e) => elapsed < e);
            if (hop === -1) hop = ends.length - 1;
            const start = hop === 0 ? 0 : ends[hop - 1]!;
            const t = clamp01((elapsed - start) / plan.hops[hop]!);
            const a = points[hop]!;
            const b = points[hop + 1]!;
            const lift = hop === 0 ? 0 : hop === ends.length - 1 ? dy * 0.25 : dy * 0.5;
            // First hop: from wherever it was let go, down the chute to the first peg.
            ball.x = hop === 0 ? from + (b.x - from) * t * t : a.x + (b.x - a.x) * t;
            ball.y = a.y + (b.y - a.y) * t * t - lift * 4 * t * (1 - t) * (1 - t);
            if (!skin.look.ballSymbol)
              ball.scale.set(
                baseScale * (1 + 0.12 * Math.max(0, 1 - t * 6)),
                baseScale * (1 - 0.12 * Math.max(0, 1 - t * 6)),
              );
            else ball.rotation = elapsed / 180;
            if (hop !== lastHop && !s.instant) {
              if (hop > 0) {
                let kk = 0;
                for (let r = 0; r < hop - 1; r++) kk += plan.path[r]!;
                const peg = pegs[hop - 1]?.[kk];
                if (peg) peg.hitAt = now;
                sfxRef.current('bounce');
              }
              lastHop = hop;
            }
          }
          for (const row of pegs)
            for (const peg of row) {
              const scale = peg.hitAt < 0 ? 1 : 1 + 0.6 * Math.max(0, 1 - (now - peg.hitAt) / 220);
              if (scale !== peg.scale) {
                peg.g.scale.set((peg.scale = scale));
                peg.g.tint = scale > 1.05 ? p.gold : 0xffffff;
              }
            }
          // Tail: where the ball was on the last few frames.
          const falling = elapsed >= 0 && elapsed < total && !s.instant;
          if (falling) {
            trail.unshift({ x: ball.x, y: ball.y });
            trail.length = Math.min(trail.length, 9);
          } else trail.length = 0;
          tail.forEach((g, i) => {
            const at = trail[(i + 1) * 2];
            g.visible = !!at;
            if (at) g.position.set(at.x, at.y);
          });
          // Landing: the slot's prize jumps, the board takes a knock and sparks (or dust) fly up.
          if (elapsed >= total && !landAt && !s.instant) landAt = now;
          const since = landAt ? now - landAt : 1e9;
          app.stage.y = since < 180 ? 5 * Math.sin((Math.PI * since) / 90) * (1 - since / 180) : 0;
          const prize = bins[landed];
          if (prize) prize.scale.set(since < 420 ? 1 + 0.5 * Math.sin((Math.PI * since) / 420) : 1);
          for (const sp of sparks) {
            sp.g.visible = since < 1100;
            if (!sp.g.visible) continue;
            sp.g.position.set(
              slotX(landed) + sp.vx * since,
              SLOT_Y - 20 + sp.vy * since + 0.0009 * since * since,
            );
            sp.g.alpha = 1 - since / 1100;
            sp.g.rotation = since / 140;
          }
          glowBin.alpha = s.done ? (s.instant ? 1 : 0.6 + 0.4 * Math.sin(now / 150)) : 0;
        },
      };
      return s;
    },
    [plan, skin, theme],
  );

  useEffect(() => {
    if (steps.step >= 1 && dropAt.current === null) {
      dropAt.current = performance.now();
      if (pace === 'normal') sfx('drop');
    }
    const s = scene.current;
    if (!s) return;
    s.dropAt = dropAt.current;
    s.aim = aim.current;
    s.instant = pace !== 'normal';
    s.done = steps.done;
  }, [steps.step, steps.done, pace, status, built, scene, sfx]);

  const carry = (e: { clientX: number; currentTarget: HTMLElement }) => {
    const r = e.currentTarget.getBoundingClientRect();
    const x = ((e.clientX - r.left) / Math.max(1, r.width)) * W;
    aim.current = Math.min(AIM_MAX, Math.max(AIM_MIN, x));
    if (scene.current) scene.current.aim = aim.current;
    steps.touch();
  };
  const slot = plan.slots[landed]!;
  // With many slots there is no room for words: the symbols carry it.
  const label = (tier: (typeof tiers)[number] | undefined) =>
    tier && plan.slots.length <= 11 ? (tier.valueLabel ?? (tier.name.length <= 6 ? tier.name : '')) : '';
  const landedText =
    'tier' in slot ? (tiers.find((t) => t.id === slot.tier)?.name ?? 'a prize') : 'an empty slot';
  return (
    <div className="iw-pixi" data-iw-plinko data-pixi={status}>
      <style href="iw-pixi" precedence="iw">
        {pixiCss}
      </style>
      <style href="iw-plinko" precedence="iw">
        {labelCss}
      </style>
      <div ref={host} className="iw-pixi-canvas" style={{ aspectRatio: `${W} / ${H}` }}>
        {status === 'failed' && (
          <div className="iw-pixi-fallback">
            {steps.done ? `The ball landed in ${landedText}` : 'Board ready'}
          </div>
        )}
        {/* Carry the ball along the top and let go to drop it. Where it is let go changes only the
            first roll down the chute: the route through the pegs was fixed by the plan. */}
        <button
          type="button"
          className="iw-pixi-tap"
          style={{ touchAction: 'none', cursor: steps.step >= 1 ? 'default' : 'grab' }}
          disabled={!interactive || steps.step >= 1}
          onPointerDown={(e) => carry(e)}
          onPointerMove={(e) => (e.buttons || e.pointerType === 'touch') && carry(e)}
          onClick={() => steps.advance() && sfx('tap')}
          tabIndex={-1}
          aria-hidden="true"
        />
        <div
          className="iw-plinko-labels"
          aria-hidden="true"
          style={{
            top: `${((SLOT_Y + 44) / H) * 100}%`,
            left: `${(20 / W) * 100}%`,
            right: `${(20 / W) * 100}%`,
          }}
        >
          {plan.slots.map((sl, i) => {
            const tier = 'tier' in sl ? tiers.find((t) => t.id === sl.tier) : undefined;
            return (
              <span
                key={i}
                data-top={tier && tier.id === tiers[0]!.id ? 1 : 0}
                // Sized so the longest label still fits its slot.
                style={{
                  fontSize: `min(15px,${(150 / plan.slots.length / Math.max(3, label(tier).length)).toFixed(2)}cqw)`,
                }}
              >
                {label(tier)}
              </span>
            );
          })}
        </div>
      </div>
      <div className="iw-pixi-actions" style={{ visibility: steps.done ? 'hidden' : undefined }}>
        <button
          type="button"
          className="iw-btn iw-btn-xl"
          disabled={!interactive || steps.step >= 1}
          onClick={() => steps.advance() && sfx('tap')}
          data-iw-action="drop"
        >
          DROP
        </button>
      </div>
      {steps.done && <span className="iw-sr">The ball landed in {landedText}</span>}
    </div>
  );
}
