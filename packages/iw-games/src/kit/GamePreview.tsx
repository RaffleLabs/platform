import { useMemo, useRef, useState } from 'react';
import type { GameConfigInput } from './config';
import { tryParseConfig } from './config';
import type { PrizeTier, TicketResult } from './contract';
import { normaliseTiers } from './contract';
import type { GameProps } from './game';
import type { ComponentType } from 'react';

export const SAMPLE_TIERS: PrizeTier[] = [
  { id: 'sample-top', name: 'Top prize', valueLabel: '£500', rank: 1, valuePence: 50000 },
  { id: 'sample-mid', name: 'Site credit', valueLabel: '£20', rank: 2, valuePence: 2000 },
  { id: 'sample-small', name: 'Free ticket', rank: 3 },
];

const DEVICES = {
  mobile: { w: 375, h: 667, label: 'Mobile' },
  desktop: { w: 880, h: 560, label: 'Desktop' },
} as const;
export type PreviewDevice = keyof typeof DEVICES;

const css = /* css */ `
.iw-preview{display:grid;gap:10px;justify-items:center;font-family:ui-rounded,system-ui,sans-serif}
.iw-preview-tabs{display:inline-flex;border:1px solid #8884;border-radius:999px;padding:3px;gap:3px}
.iw-preview-tabs button{appearance:none;border:0;background:transparent;color:inherit;font:inherit;font-weight:700;min-height:44px;padding:0 18px;border-radius:999px;cursor:pointer}
.iw-preview-tabs button[aria-pressed="true"]{background:#6d28d9;color:#fff}
.iw-preview-frame{border-radius:28px;border:8px solid #1b1b22;background:#1b1b22;box-shadow:0 20px 50px -20px rgba(0,0,0,.6);overflow:hidden;max-width:100%}
.iw-preview-frame[data-device="desktop"]{border-radius:14px;border-width:6px}
`;

export type GamePreviewProps = {
  /** The game component to preview (use `InstantWinGame` to follow `config.game`). */
  Game: ComponentType<GameProps>;
  /** The operator's current, unsaved settings. The preview restarts whenever they change. */
  config: GameConfigInput;
  /** The competition's prize tiers; sample tiers are used when none exist yet. */
  tiers?: readonly PrizeTier[];
  device?: PreviewDevice;
  onDeviceChange?: (d: PreviewDevice) => void;
};

/**
 * The live "customise" preview for the operator dashboard: a mobile/desktop toggle around the real
 * game in `preview` mode, playing a sample win and a sample loss on a loop. It never calls an
 * engine adapter, so previewing can never touch a real ticket.
 */
export function GamePreview({ Game, config, tiers, device, onDeviceChange }: GamePreviewProps) {
  const [own, setOwn] = useState<PreviewDevice>('mobile');
  const current = device ?? own;
  const d = DEVICES[current];
  // While the operator is mid-edit (an empty title, half a hex colour) keep showing the last valid settings.
  const lastValid = useRef<GameConfigInput | null>(null);
  if (tryParseConfig(config)) lastValid.current = config;
  const shown = lastValid.current;
  const useTiers = tiers && tiers.length ? tiers : SAMPLE_TIERS;
  const results = useMemo<TicketResult[]>(() => {
    const top = normaliseTiers(useTiers)[0]!;
    return [
      { ticketId: 'preview-win', ticketNumber: 1, outcome: { kind: 'win', prizeTierId: top.id } },
      { ticketId: 'preview-lose', ticketNumber: 2, outcome: { kind: 'lose' } },
    ];
  }, [useTiers]);
  return (
    <div className="iw-preview" data-iw-preview={current}>
      <style href="iw-preview" precedence="iw">
        {css}
      </style>
      <div className="iw-preview-tabs" role="group" aria-label="Preview size">
        {(Object.keys(DEVICES) as PreviewDevice[]).map((k) => (
          <button
            key={k}
            type="button"
            aria-pressed={k === current}
            onClick={() => {
              setOwn(k);
              onDeviceChange?.(k);
            }}
          >
            {DEVICES[k].label}
          </button>
        ))}
      </div>
      <div className="iw-preview-frame" data-device={current} style={{ width: d.w + 16, height: d.h + 16 }}>
        {shown && (
          <Game
            key={JSON.stringify(shown) + current}
            results={results}
            tiers={useTiers}
            config={shown}
            mode="preview"
          />
        )}
      </div>
    </div>
  );
}
