import { formatNumber } from '@/lib/format';

export function SoldProgress({ sold, max, compact = false }: { sold: number; max: number; compact?: boolean }) {
    const pct = max > 0 ? Math.min(100, Math.round((sold / max) * 100)) : 0;
    return (
        <div className="grid gap-1">
            <div className="bg-muted h-1.5 overflow-hidden rounded-full" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100}>
                <div className="bg-primary h-full rounded-full" style={{ width: `${pct}%` }} />
            </div>
            {!compact && (
                <div className="text-muted-foreground text-xs tabular-nums">
                    {formatNumber(sold)} / {formatNumber(max)} sold · {pct}%
                </div>
            )}
        </div>
    );
}
