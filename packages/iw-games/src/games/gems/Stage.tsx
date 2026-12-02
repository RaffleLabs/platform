import { useCallback, useEffect, useRef, useState } from 'react';
import type { StageProps } from '../../kit/game';
import { cellSymbol } from '../../kit/game';
import { useSteps } from '../../kit/steps';
import { Sym } from '../../kit/Sym';
import { symbolArt } from '../../art/symbols';
import { matchedGem, PICKS, TILES } from './plan';
import type { GemsPlan } from './plan';

const css = /* css */ `
.iw-gems{position:absolute;inset:0;display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:auto minmax(0,1fr);gap:3%;align-content:center}
.iw-gems-tray{justify-self:center;max-width:100%;display:flex;align-items:center;gap:clamp(4px,1.8cqw,10px);padding:8px 12px;border-radius:999px;border:3px solid var(--iw-highlight);background:color-mix(in oklab,var(--iw-surface) 80%,transparent);box-shadow:0 0 14px -4px var(--iw-glow)}
.iw-gems-tray small{font-weight:900;font-style:italic;font-size:11px;letter-spacing:.08em;text-transform:uppercase;padding:0 4px;white-space:nowrap}
.iw-gems-tray small b{color:var(--iw-accent-text);font-size:14px;margin-left:3px}
.iw-gems-slot{position:relative;flex:1 1 40px;min-width:0;max-width:clamp(40px,12cqw,60px);width:clamp(40px,12cqw,60px);aspect-ratio:1;border-radius:30%;background:var(--iw-base);box-shadow:inset 0 2px 5px rgba(0,0,0,.55)}
.iw-gems-slot[data-next="1"]{box-shadow:inset 0 2px 5px rgba(0,0,0,.55),0 0 0 2px var(--iw-highlight);animation:iw-pulse 1.1s ease-in-out infinite}
.iw-gems-slot .iw-sym{position:absolute;inset:8%;width:84%;height:84%;animation:iw-pop .4s var(--land,0s) cubic-bezier(.3,1.5,.5,1) both}
.iw-gems-slot[data-won="1"]{background:color-mix(in oklab,var(--iw-gold) 35%,var(--iw-base));box-shadow:0 0 0 2px var(--iw-gold),0 0 16px -2px var(--iw-gold);animation:iw-gems-hop .5s calc(var(--k)*90ms) cubic-bezier(.3,1.5,.5,1) both}
.iw-gems-slot[data-won="0"]{opacity:.45}
@keyframes iw-gems-hop{40%{transform:translateY(-28%) scale(1.15)}}
.iw-gems-grid{display:grid;grid-template-columns:repeat(4,1fr);grid-template-rows:repeat(4,1fr);gap:3%;padding:4%;aspect-ratio:1;height:100%;max-width:100%;justify-self:center}
.iw-gem{position:relative;appearance:none;border:0;padding:0;margin:0;background:none;cursor:pointer;min-width:44px;min-height:44px;font:inherit;color:inherit;border-radius:var(--shape);-webkit-tap-highlight-color:transparent}
.iw-gem-in{position:absolute;inset:0;transition:transform .16s cubic-bezier(.3,1.5,.5,1)}
.iw-gem-face{position:absolute;inset:0;border-radius:var(--shape);display:grid;place-items:center}
.iw-gem-back{overflow:hidden;background:radial-gradient(120% 90% at 30% 12%,rgba(255,255,255,.55),transparent 42%),linear-gradient(160deg,var(--tile-a),var(--tile-b));box-shadow:inset 0 2px 0 rgba(255,255,255,.45),inset 0 -5px 0 rgba(0,0,0,.22),0 6px 12px -6px rgba(0,0,0,.7),0 0 14px -6px var(--iw-glow);text-shadow:0 1px 0 rgba(255,255,255,.35);color:var(--tile-ink);font-weight:900;font-size:clamp(14px,5cqmin,26px)}
.iw-gem-back::after{content:"";position:absolute;inset:-20%;background:linear-gradient(115deg,transparent 42%,rgba(255,255,255,.55) 50%,transparent 58%);transform:translateX(-120%);animation:iw-gems-sheen 3.2s calc(var(--i)*110ms) ease-in-out infinite}
@keyframes iw-gems-sheen{0%,62%{transform:translateX(-120%)}80%,100%{transform:translateX(120%)}}
.iw-gem-front{opacity:0;transform:scale(.4);padding:8%;background:radial-gradient(circle at 50% 40%,color-mix(in oklab,var(--iw-highlight) 20%,var(--iw-base)),var(--iw-base) 75%);box-shadow:inset 0 3px 10px rgba(0,0,0,.55),inset 0 0 0 2px color-mix(in oklab,var(--iw-highlight) 45%,transparent)}
.iw-gem[data-open="1"] .iw-gem-back{animation:iw-gems-burst .28s ease-out both}
.iw-gem[data-open="1"] .iw-gem-front{animation:iw-gems-land .42s .06s cubic-bezier(.3,1.6,.5,1) both}
@keyframes iw-gems-burst{to{transform:scale(1.35);opacity:0}}
@keyframes iw-gems-land{from{opacity:0;transform:scale(.4) rotate(-14deg)}to{opacity:1;transform:none}}
@media (hover:hover){.iw-gem:not([data-open="1"]):not(:disabled):hover .iw-gem-in{transform:translateY(-4%) rotate(-2deg) scale(1.04)}}
.iw-gem:not([data-open="1"]):not(:disabled):active .iw-gem-in{transform:scale(.9)}
.iw-gem[data-locked="1"] .iw-gem-back{opacity:.3;box-shadow:none;transition:opacity .4s;transform:scale(.92)}
.iw-gem[data-locked="1"] .iw-gem-back::after{display:none}
.iw-gem[data-match="1"] .iw-gem-front{box-shadow:inset 0 0 0 4px var(--iw-gold),0 0 22px var(--iw-glow)}
.iw-gem[data-match="1"] .iw-sym{animation:iw-pulse .7s ease-in-out infinite}
.iw-gem[data-match="0"] .iw-gem-front{opacity:.5!important}
.iw-gem-tick{position:absolute;right:-4%;top:-4%;width:32%;height:32%;border-radius:50%;background:var(--iw-gold);color:var(--iw-on-gold);display:grid;place-items:center;font-size:clamp(10px,3cqmin,15px);font-weight:900;animation:iw-pop .35s both}
.iw-shard{position:absolute;left:50%;top:50%;width:22%;height:22%;margin:-11%;background:linear-gradient(160deg,var(--tile-a),var(--tile-b));clip-path:polygon(50% 0,100% 70%,20% 100%);pointer-events:none;animation:iw-gems-shard .55s ease-out both}
@keyframes iw-gems-shard{from{transform:translate(0,0) rotate(0) scale(1);opacity:1}to{transform:translate(var(--dx),var(--dy)) rotate(260deg) scale(.3);opacity:0}}
.iw-gems-twinkle{position:absolute;width:26%;height:26%;pointer-events:none;background:#fff;clip-path:polygon(50% 0,60% 40%,100% 50%,60% 60%,50% 100%,40% 60%,0 50%,40% 40%);animation:iw-gems-twinkle .7s .15s ease-out both}
@keyframes iw-gems-twinkle{0%{transform:scale(0) rotate(0);opacity:0}40%{transform:scale(1) rotate(40deg);opacity:1}100%{transform:scale(0) rotate(90deg);opacity:0}}
.iw-gems-fly{position:absolute;left:0;top:0;z-index:3;pointer-events:none;animation:iw-gems-fly .46s .2s cubic-bezier(.5,0,.3,1) both;filter:drop-shadow(0 6px 8px rgba(0,0,0,.5))}
@keyframes iw-gems-fly{from{transform:translate(var(--x0),var(--y0)) scale(1)}60%{opacity:1}to{transform:translate(var(--x1),var(--y1)) scale(var(--s));opacity:.2}}
`;

type Flight = { k: number; x0: number; y0: number; x1: number; y1: number; size: number; s: number };

export function GemsStage({
  plan,
  tiers,
  config,
  skin,
  interactive,
  pace,
  sfx,
  onStart,
  onDone,
}: StageProps<GemsPlan>) {
  const steps = useSteps({
    total: PICKS,
    interactive,
    pace,
    autoGap: (i) => plan.gaps[i] ?? 500,
    settle: plan.settle,
    onStart,
    onDone,
  });
  /** opened[k] = the tile the k-th pick landed on. */
  const [opened, setOpened] = useState<number[]>([]);
  const ref = useRef<number[]>([]);
  const root = useRef<HTMLDivElement>(null);
  // Each gem found flies from its tile up to the next place in the tray.
  const [flights, setFlights] = useState<Flight[]>([]);
  const lively = pace === 'normal';

  const open = useCallback(
    (tile: number) => {
      if (ref.current.includes(tile) || ref.current.length >= PICKS) return false;
      const k = ref.current.length;
      ref.current = [...ref.current, tile];
      setOpened(ref.current);
      sfx(k === PICKS - 1 ? 'pop' : 'tap');
      const box = root.current;
      const from = box?.querySelector(`[data-tile="${tile}"]`)?.getBoundingClientRect();
      const to = box?.querySelector(`[data-slot="${k}"]`)?.getBoundingClientRect();
      if (lively && box && from && to && from.width > 0) {
        const o = box.getBoundingClientRect();
        const size = from.width * 0.8;
        const flight = {
          k,
          size,
          s: (to.width * 0.84) / size,
          x0: from.left - o.left + (from.width - size) / 2,
          y0: from.top - o.top + (from.height - size) / 2,
          x1: to.left - o.left + (to.width - size) / 2,
          y1: to.top - o.top + (to.height - size) / 2,
        };
        setFlights((f) => [...f, flight]);
      }
      return true;
    },
    [sfx, lively],
  );

  useEffect(() => {
    while (ref.current.length < steps.step) {
      const tile =
        plan.autoTiles.find((t) => !ref.current.includes(t)) ??
        Array.from({ length: TILES }, (_, i) => i).find((t) => !ref.current.includes(t));
      if (tile === undefined || !open(tile)) break;
    }
  }, [steps.step, plan.autoTiles, open]);

  const pick = (tile: number) => {
    if (interactive && open(tile)) steps.advance();
  };

  const full = opened.length >= PICKS;
  const matched = full ? matchedGem(plan.picks) : null;

  return (
    <div
      ref={root}
      className="iw-gems"
      data-iw-gems
      style={{
        ['--tile-a' as string]: skin.look.tileA,
        ['--tile-b' as string]: skin.look.tileB,
        ['--tile-ink' as string]: skin.look.tileInk,
        ['--shape' as string]: skin.look.shape,
      }}
    >
      <style href="iw-gems" precedence="iw">
        {css}
      </style>
      <div className="iw-gems-tray" data-iw-picks-left={PICKS - opened.length}>
        <small>
          Picks <b>{PICKS - opened.length}</b>
        </small>
        {plan.picks.map((cell, k) => {
          const found = k < opened.length;
          const sym = found ? cellSymbol(cell, tiers, skin, config) : null;
          const image = found && 'tier' in cell ? config.tierSymbols[cell.tier]?.imageUrl : undefined;
          const isMatch = matched !== null && 'tier' in cell && cell.tier === matched;
          return (
            <span
              key={k}
              className="iw-gems-slot"
              data-slot={k}
              data-next={!full && k === opened.length ? 1 : 0}
              data-won={found && matched !== null ? (isMatch ? 1 : 0) : undefined}
              style={{ ['--k' as string]: k, ['--land' as string]: lively ? '.6s' : '0s' }}
              aria-hidden="true"
            >
              {sym && <Sym id={sym} base={config.assetBase} imageUrl={image} hidden />}
            </span>
          );
        })}
      </div>
      <div className="iw-gems-grid iw-panel">
        {Array.from({ length: TILES }, (_, tile) => {
          const k = opened.indexOf(tile);
          const cell = k >= 0 ? plan.picks[k]! : null;
          const sym = cell ? cellSymbol(cell, tiers, skin, config) : null;
          const image = cell && 'tier' in cell ? config.tierSymbols[cell.tier]?.imageUrl : undefined;
          const isMatch = matched !== null && cell !== null && 'tier' in cell && cell.tier === matched;
          return (
            <button
              key={tile}
              type="button"
              className="iw-gem"
              data-tile={tile}
              data-open={cell ? 1 : 0}
              data-locked={!cell && full ? 1 : 0}
              data-match={cell && matched !== null ? (isMatch ? 1 : 0) : undefined}
              disabled={!cell && (full || !interactive)}
              aria-label={
                cell && sym
                  ? `Tile ${tile + 1}: ${(image && 'tier' in cell! && tiers.find((t) => t.id === (cell as { tier: string }).tier)?.name) || symbolArt(sym).label}${isMatch ? ', match' : ''}`
                  : `Tile ${tile + 1}: hidden`
              }
              style={{ ['--i' as string]: (tile % 4) + Math.floor(tile / 4) }}
              onClick={() => pick(tile)}
            >
              <span className="iw-gem-in">
                <span className="iw-gem-face iw-gem-back" aria-hidden="true">
                  ?
                </span>
                <span className="iw-gem-face iw-gem-front">
                  {sym && <Sym id={sym} base={config.assetBase} imageUrl={image} hidden />}
                </span>
              </span>
              {cell &&
                lively &&
                !full &&
                [0, 1, 2, 3, 4, 5, 6, 7].map((n) => (
                  <span
                    key={n}
                    className="iw-shard"
                    style={{
                      ['--dx' as string]: `${Math.cos(n * 0.8 + tile) * 420}%`,
                      ['--dy' as string]: `${Math.sin(n * 0.8 + tile) * 420}%`,
                    }}
                  />
                ))}
              {cell && lively && <span className="iw-gems-twinkle" style={{ left: '8%', top: '6%' }} />}
              {isMatch && (
                <span className="iw-gem-tick" aria-hidden="true">
                  ✓
                </span>
              )}
            </button>
          );
        })}
      </div>
      {flights.map((f) => {
        const cell = plan.picks[f.k]!;
        return (
          <span
            key={f.k}
            className="iw-gems-fly"
            style={{
              width: f.size,
              height: f.size,
              ['--x0' as string]: `${f.x0}px`,
              ['--y0' as string]: `${f.y0}px`,
              ['--x1' as string]: `${f.x1}px`,
              ['--y1' as string]: `${f.y1}px`,
              ['--s' as string]: f.s,
            }}
            onAnimationEnd={() => setFlights((list) => list.filter((x) => x.k !== f.k))}
          >
            <Sym
              id={cellSymbol(cell, tiers, skin, config)}
              base={config.assetBase}
              imageUrl={'tier' in cell ? config.tierSymbols[cell.tier]?.imageUrl : undefined}
              hidden
            />
          </span>
        );
      })}
    </div>
  );
}
