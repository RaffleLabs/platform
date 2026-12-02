import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import { symbolSvg } from '../art/symbols';

export type Pixi = typeof import('./pixi-lib');
/** What a scene is handed: a root container to add things to. */
export type PixiApp = {
  stage: import('pixi.js').Container;
  /**
   * A picture, centred on its own position and fitted inside `size` logical pixels. It is added to
   * the scene straight away and appears when its file arrives, so a slow connection never holds up
   * the game. If the file cannot be loaded, `fallbackSymbol` (a code-drawn symbol id) is drawn instead.
   */
  sprite: (url: string, size: number, fallbackSymbol?: string) => import('pixi.js').Container;
  /** A picture stretched over a rectangle (backgrounds). */
  image: (url: string, x: number, y: number, w: number, h: number) => import('pixi.js').Sprite;
};

/** A scene built by a game. `frame` is called every tick with wall-clock milliseconds. */
export type Scene = { frame: (now: number) => void; destroy?: () => void };

let pixiPromise: Promise<Pixi> | null = null;
/** PixiJS is only ever loaded here, on demand, in the browser. It becomes its own shared chunk. */
export function loadPixi(): Promise<Pixi> {
  // A failed download is not remembered, so the next game opened tries again.
  pixiPromise ??= import('./pixi-lib').catch((e: unknown) => {
    pixiPromise = null;
    throw e;
  });
  return pixiPromise;
}

/**
 * Mounts a Pixi canvas of a fixed logical size into `hostRef` and hands a stage to `build`.
 * The reveal never depends on this succeeding: step logic and the result card live outside Pixi,
 * so if WebGL is missing the player still gets their result (`failed` lets the stage say so).
 */
export function usePixiScene<S extends Scene>(
  hostRef: RefObject<HTMLElement | null>,
  width: number,
  height: number,
  build: (PIXI: Pixi, app: PixiApp) => S,
  deps: readonly unknown[],
) {
  const scene = useRef<S | null>(null);
  const [status, setStatus] = useState<'loading' | 'ready' | 'failed'>('loading');
  // Counts scene builds. Stages list it as an effect dependency so that a rebuilt scene (new theme,
  // new skin) is handed the current state again instead of starting from the resting picture.
  const [built, setBuilt] = useState(0);
  useEffect(() => {
    let cancelled = false;
    let raf = 0;
    let cleanup = () => {};
    void (async () => {
      try {
        const PIXI = await loadPixi();
        if (cancelled) return;
        const renderer = new PIXI.WebGLRenderer();
        await renderer.init({
          width,
          height,
          backgroundAlpha: 0,
          // Multisampling is costly on weak GPUs and adds little on a high-density screen.
          antialias: (window.devicePixelRatio || 1) < 2,
          resolution: Math.min(window.devicePixelRatio || 1, 2),
          autoDensity: false,
          // Only the pieces imported in pixi-lib.ts are used; do not fetch Pixi's optional extension bundles.
          skipExtensionImports: true,
        });
        const stage = new PIXI.Container();
        cleanup = () => {
          cancelAnimationFrame(raf);
          scene.current?.destroy?.();
          scene.current = null;
          renderer.canvas.remove();
          stage.destroy({ children: true });
          renderer.destroy();
        };
        if (cancelled || !hostRef.current) return cleanup();
        const canvas = renderer.canvas as HTMLCanvasElement;
        canvas.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;display:block';
        canvas.setAttribute('aria-hidden', 'true');
        hostRef.current.prepend(canvas);
        const textures = new Map<string, Promise<import('pixi.js').Texture>>();
        const texture = (url: string) => {
          let t = textures.get(url);
          if (!t) {
            t = new Promise((resolve, reject) => {
              const img = new Image();
              img.crossOrigin = 'anonymous';
              img.onload = () => resolve(PIXI.Texture.from(img));
              img.onerror = () => reject(new Error(`Could not load ${url}`));
              img.src = url;
            });
            textures.set(url, t);
          }
          return t;
        };
        const fallback = symbolFactory(PIXI);
        const made = build(PIXI, {
          stage,
          sprite(url, size, fallbackSymbol) {
            const box = new PIXI.Container();
            const sp = new PIXI.Sprite();
            sp.anchor.set(0.5);
            box.addChild(sp);
            texture(url).then(
              (tex) => {
                if (cancelled || box.destroyed) return;
                sp.texture = tex;
                sp.scale.set(size / Math.max(tex.width, tex.height));
              },
              () => {
                if (cancelled || box.destroyed || !fallbackSymbol) return;
                const g = fallback(fallbackSymbol, size);
                g.position.set(0, 0);
                box.addChild(g);
              },
            );
            return box;
          },
          image(url, x, y, w, h) {
            const sp = new PIXI.Sprite();
            sp.position.set(x, y);
            texture(url).then(
              (tex) => {
                if (cancelled || sp.destroyed) return;
                sp.texture = tex;
                sp.width = w;
                sp.height = h;
              },
              () => undefined,
            );
            return sp;
          },
        });
        scene.current = made;
        // Adaptive quality: while frames run slower than about 45fps, step the internal resolution
        // down (the canvas is stretched by CSS, so layout never changes). If it reaches the floor
        // and frames are no faster than at the start, the slowness was not ours to fix (a 30fps cap
        // in a phone's low-power mode, a busy page), so the sharp picture is restored.
        let last = 0;
        const quality = createQuality(renderer.resolution);
        const tick = (now: number) => {
          made.frame(now);
          renderer.render(stage);
          const level = quality.frame(now - last);
          last = now;
          if (level !== renderer.resolution) {
            renderer.resolution = level;
            renderer.resize(width, height);
            // Resizing clears the canvas. Draw again now, in the same frame, or the player would see
            // one blank frame every time the quality changes.
            renderer.render(stage);
            canvas.setAttribute('data-pixi-res', String(level));
          }
          raf = requestAnimationFrame(tick);
        };
        tick(performance.now());
        setStatus('ready');
        setBuilt((n) => n + 1);
      } catch (e) {
        // The game still gives its result without the canvas; say why it is missing.
        console.warn('[iw-games] canvas unavailable', e);
        if (!cancelled) setStatus('failed');
      }
    })();
    return () => {
      cancelled = true;
      cleanup();
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);
  return { scene, status, built };
}

/**
 * The adaptive-quality rule, as a pure state machine so it can be tested without a GPU.
 * Feed it each frame's duration in milliseconds; it returns the resolution to render at.
 */
export function createQuality(start: number, floor = 0.5) {
  let level = start;
  let slow = 0;
  let locked = false;
  const recent: number[] = [];
  /** Typical frame time when the first step down was triggered. */
  let origin: number | null = null;
  /** Frames seen since reaching the floor, for the one-off "did any of this help?" check. */
  let verdict: number[] | null = null;
  const median = (a: number[]) => a.slice().sort((x, y) => x - y)[Math.floor(a.length / 2)]!;
  return {
    get level() {
      return level;
    },
    frame(dt: number): number {
      if (locked || dt <= 0 || dt > 1000) return level;
      if (verdict) {
        verdict.push(dt);
        // The first frames after a resize pay for the resize itself; judge the ones after.
        if (verdict.length >= 4 + 10) {
          const after = median(verdict.slice(4));
          // All the way down and frames are neither fast nor clearly faster than at the start:
          // resolution was never the problem. Put the sharp picture back.
          if (after > 22 && origin !== null && after > origin * 0.88) level = start;
          locked = true;
          verdict = null;
        }
        return level;
      }
      recent.push(dt);
      if (recent.length > 6) recent.shift();
      slow = dt > 22 ? slow + 1 : Math.max(0, slow - 1);
      if (slow >= 6 && level > floor) {
        origin ??= median(recent);
        level = Math.max(floor, level > 1 ? 1 : level - 0.25);
        slow = 0;
        if (level === floor) verdict = [];
      }
      return level;
    },
  };
}

/** Symbol art as shared Pixi geometry: one parsed context per symbol per Pixi instance. */
export function symbolFactory(PIXI: Pixi) {
  const cache = new Map<string, import('pixi.js').GraphicsContext>();
  return (id: string, size: number) => {
    let ctx = cache.get(id);
    if (!ctx) {
      ctx = new PIXI.GraphicsContext().svg(symbolSvg(id));
      cache.set(id, ctx);
    }
    const g = new PIXI.Graphics(ctx);
    g.scale.set(size / 100);
    g.pivot.set(50, 50);
    return g;
  };
}

/* ---- tiny easing kit (pure functions of progress 0..1) ---- */
export const clamp01 = (t: number) => Math.min(1, Math.max(0, t));
export const easeOutCubic = (t: number) => 1 - (1 - t) ** 3;
export const easeOutBack = (t: number) => 1 + 2.2 * (t - 1) ** 3 + 1.2 * (t - 1) ** 2;
export const easeInQuad = (t: number) => t * t;

/** Layout shared by the Pixi stages: a canvas box, an action row, a fallback and a tap layer. */
export const pixiCss = /* css */ `
.iw-pixi{position:absolute;inset:0;display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1fr) auto;gap:3%}
.iw-pixi-canvas{position:relative;justify-self:center;height:100%;max-width:100%;container-type:inline-size}
.iw-pixi-actions{display:flex;justify-content:center;min-height:48px}
.iw-plaque{justify-self:center;max-width:100%;min-width:0;overflow:hidden;display:flex;align-items:baseline;gap:.5em;padding:.5em 1.1em;border-radius:14px;background:#14181c;color:var(--iw-gold);font:italic 900 22px/1 "Arial Black",Impact,sans-serif;text-transform:uppercase;white-space:nowrap;text-shadow:0 0 16px var(--iw-gold);box-shadow:inset 0 0 0 2px var(--iw-gold),0 8px 18px rgba(0,0,0,.5)}
.iw-plaque small{font:800 10px system-ui,sans-serif;letter-spacing:.2em;color:#fff;text-shadow:none}
.iw-pixi-actions .iw-btn{min-width:150px;font-size:18px}
.iw-pixi-fallback{position:absolute;inset:0;display:grid;place-items:center;text-align:center;color:var(--iw-muted);font-weight:700;padding:16px}
.iw-pixi-tap{position:absolute;inset:0;width:100%;height:100%;appearance:none;border:0;background:transparent;cursor:pointer;border-radius:16px;padding:0}
`;
