import { formatPence } from '@/lib/money';
import { useState } from 'react';

const day = (d: string) => new Date(d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });

/** Daily bar chart: bars grow in one after another, and hovering a bar shows that day's sales and orders. */
export function BarChart({ data, label }: { data: { date: string; sales_pence: number; orders: number }[]; label: string }) {
    const max = Math.max(1, ...data.map((d) => d.sales_pence));
    const tickEvery = Math.ceil(data.length / 8);
    const [hover, setHover] = useState<number | null>(null);
    const h = hover === null ? null : data[hover];
    return (
        <figure className="grid gap-2">
            <div className="text-muted-foreground h-5 text-xs tabular-nums" aria-live="polite">
                {h ? (
                    <>
                        <span className="text-foreground font-semibold">{formatPence(h.sales_pence)}</span> · {h.orders} orders · {day(h.date)}
                    </>
                ) : (
                    'Hover a bar for the day’s figures'
                )}
            </div>
            <div className="flex h-48 items-end gap-[3px]" role="img" aria-label={label} onMouseLeave={() => setHover(null)}>
                {data.map((d, i) => (
                    <div
                        key={d.date}
                        onMouseEnter={() => setHover(i)}
                        className="bar-grow min-h-[2px] flex-1 rounded-t-[4px] transition-[background-color,opacity] duration-150"
                        style={{
                            height: `${(d.sales_pence / max) * 100}%`,
                            animationDelay: `${Math.min(i * 18, 600)}ms`,
                            background: hover === i ? 'var(--primary)' : 'color-mix(in oklab, var(--primary) 72%, transparent)',
                            opacity: hover !== null && hover !== i ? 0.45 : 1,
                        }}
                    />
                ))}
            </div>
            <div className="text-muted-foreground flex gap-[3px] text-[10px]">
                {data.map((d, i) => (
                    <span key={d.date} className="flex-1 text-center whitespace-nowrap">
                        {i % tickEvery === 0 ? day(d.date) : ''}
                    </span>
                ))}
            </div>
        </figure>
    );
}
