import { Component, lazy, Suspense, useEffect, useState } from 'react';
import type { ComponentType, CSSProperties, ReactNode } from 'react';
import type { GameId } from './kit/config';
import { tryParseConfig } from './kit/config';
import type { GameProps } from './kit/game';
import { kitCss } from './kit/styles';
import { buildTheme } from './kit/theme';
import { gameEntry } from './registry';

const cache = new Map<GameId, ComponentType<GameProps>>();
function lazyGame(id: GameId) {
  let C = cache.get(id);
  if (!C) {
    // If the chunk fails to load, forget it so remounting the game tries again.
    C = lazy(() =>
      gameEntry(id)
        .load()
        .catch((e: unknown) => {
          cache.delete(id);
          throw e;
        }),
    );
    cache.set(id, C);
  }
  return C;
}

function Shell({ props, problem, onRetry }: { props: GameProps; problem?: string; onRetry?: () => void }) {
  const config = tryParseConfig(props.config);
  const theme = props.theme ?? buildTheme(config?.brandColor ?? '#6d28d9', config?.colorMode ?? 'dark');
  return (
    <div
      className={`iw-root${props.className ? ' ' + props.className : ''}`}
      style={theme.cssVars as CSSProperties}
      data-iw-game={config?.game}
      data-iw-state={problem ? 'error' : 'loading'}
    >
      <style href="iw-kit" precedence="iw">
        {kitCss}
      </style>
      <div className="iw-layout">
        <div className="iw-bar" />
        <div className="iw-heading" />
        <div className="iw-stagewrap">
          {problem ? (
            <div className="iw-state" role="alert">
              <span>{problem}</span>
              {onRetry && (
                <button type="button" className="iw-btn" onClick={onRetry}>
                  Try again
                </button>
              )}
            </div>
          ) : (
            <div className="iw-state" role="status">
              <div className="iw-spinner" />
              Loading game…
            </div>
          )}
        </div>
        <div className="iw-foot" />
      </div>
    </div>
  );
}

/**
 * Browsers remember a failed `import()` for the life of the page, so asking for the chunk again
 * cannot succeed. "Try again" therefore reloads the page. That is safe: the engine returns the
 * same result for a ticket however many times it is asked.
 */
const reloadPage = () => window.location.reload();

/** Catches a game chunk that failed to download (or a game that threw) and offers a retry. */
class Boundary extends Component<
  { fallback: (retry: () => void) => ReactNode; children: ReactNode },
  { failed: boolean }
> {
  override state = { failed: false };
  static getDerivedStateFromError() {
    return { failed: true };
  }
  override render() {
    return this.state.failed ? this.props.fallback(reloadPage) : this.props.children;
  }
}

/**
 * The one component the platform needs: renders the game named in `config.game`.
 * On the server (and on the first client render) it draws a themed placeholder; the game's code
 * chunk is requested only in the browser, after mount. A config that is not valid, or a chunk that
 * will not load, shows a message inside the game's frame instead of breaking the page.
 */
export function InstantWinGame(props: GameProps) {
  const [mounted, setMounted] = useState(false);
  useEffect(() => setMounted(true), []);
  const config = tryParseConfig(props.config);
  if (!config) return <Shell props={props} problem="This game is not set up correctly." />;
  const shell = <Shell props={props} />;
  if (!mounted) return shell;
  const Game = lazyGame(config.game);
  return (
    <Boundary
      fallback={(retry) => (
        <Shell props={props} problem="We couldn’t load the game. Your tickets are safe." onRetry={retry} />
      )}
    >
      <Suspense fallback={shell}>
        <Game {...props} />
      </Suspense>
    </Boundary>
  );
}
