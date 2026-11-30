import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { useEffect, useId, useMemo, useRef, useState } from 'react';

/** Small trend line for a KPI card. Draws itself in on mount. */
export function Sparkline({ points, tone = 'up', className }: { points: number[]; tone?: 'up' | 'down' | 'flat'; className?: string }) {
    const d = useMemo(() => linePath(points, 72, 24, 2), [points]);
    const colour = tone === 'down' ? '#f87171' : tone === 'flat' ? '#71757e' : '#b4f03c';

    return (
        <svg viewBox="0 0 72 24" className={cn('h-6 w-[72px] overflow-visible', className)} aria-hidden="true">
            <path
                d={d}
                fill="none"
                stroke={colour}
                strokeWidth={1.75}
                strokeLinecap="round"
                strokeLinejoin="round"
                pathLength={1}
                className="spark-draw"
            />
        </svg>
    );
}

type Point = { label: string; pence: number };

/** Takings over time: an area chart with a hover readout. */
export function AreaChart({ data, height = 230 }: { data: Point[]; height?: number }) {
    const id = useId();
    const ref = useRef<SVGSVGElement>(null);
    const [hover, setHover] = useState<number | null>(null);
    const width = 720;
    const pad = { top: 16, bottom: 8 };
    const max = Math.max(1, ...data.map((p) => p.pence));
    const x = (i: number) => (data.length <= 1 ? width / 2 : (i / (data.length - 1)) * width);
    const y = (v: number) => pad.top + (1 - v / max) * (height - pad.top - pad.bottom);
    const line = data.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(p.pence).toFixed(1)}`).join(' ');
    const area = `${line} L${x(data.length - 1)},${height} L${x(0)},${height} Z`;
    const total = data.reduce((s, p) => s + p.pence, 0);

    const onMove = (e: React.PointerEvent) => {
        const box = ref.current?.getBoundingClientRect();
        if (!box || data.length === 0) {
            return;
        }
        const ratio = (e.clientX - box.left) / box.width;
        setHover(Math.max(0, Math.min(data.length - 1, Math.round(ratio * (data.length - 1)))));
    };

    if (total === 0) {
        return (
            <div className="grid place-items-center text-center" style={{ height }}>
                <div>
                    <p className="text-[13px] font-medium">No takings in this period yet</p>
                    <p className="text-subtle mt-1 text-xs">Sales appear here as soon as orders are paid.</p>
                </div>
            </div>
        );
    }

    return (
        <div className="relative">
            <svg
                ref={ref}
                viewBox={`0 0 ${width} ${height}`}
                preserveAspectRatio="none"
                className="block w-full touch-none"
                style={{ height }}
                onPointerMove={onMove}
                onPointerLeave={() => setHover(null)}
                role="img"
                aria-label={`Takings: ${formatPence(total)} in total`}
            >
                <defs>
                    <linearGradient id={`${id}-fill`} x1="0" x2="0" y1="0" y2="1">
                        <stop offset="0%" stopColor="#b4f03c" stopOpacity={0.28} />
                        <stop offset="100%" stopColor="#b4f03c" stopOpacity={0} />
                    </linearGradient>
                </defs>
                {[0.25, 0.5, 0.75].map((f) => (
                    <line
                        key={f}
                        x1={0}
                        x2={width}
                        y1={pad.top + f * (height - pad.top - pad.bottom)}
                        y2={pad.top + f * (height - pad.top - pad.bottom)}
                        stroke="rgba(255,255,255,.05)"
                        vectorEffect="non-scaling-stroke"
                    />
                ))}
                <path d={area} fill={`url(#${id}-fill)`} className="chart-fade" />
                <path
                    d={line}
                    fill="none"
                    stroke="#b4f03c"
                    strokeWidth={2}
                    strokeLinejoin="round"
                    vectorEffect="non-scaling-stroke"
                    pathLength={1}
                    className="chart-draw"
                />
                {hover !== null && (
                    <>
                        <line
                            x1={x(hover)}
                            x2={x(hover)}
                            y1={0}
                            y2={height}
                            stroke="rgba(255,255,255,.15)"
                            strokeDasharray="3 3"
                            vectorEffect="non-scaling-stroke"
                        />
                        <circle
                            cx={x(hover)}
                            cy={y(data[hover]!.pence)}
                            r={4}
                            fill="#0b0d10"
                            stroke="#b4f03c"
                            strokeWidth={2}
                            vectorEffect="non-scaling-stroke"
                        />
                    </>
                )}
            </svg>
            {hover !== null && (
                <div
                    className="border-foreground/10 bg-popover pointer-events-none absolute top-1 z-10 -translate-x-1/2 rounded-lg border px-2.5 py-1.5 text-xs shadow-[0_10px_30px_rgba(0,0,0,.5)]"
                    style={{ left: `${(x(hover) / width) * 100}%` }}
                >
                    <div className="text-subtle">{data[hover]!.label}</div>
                    <div className="font-semibold tabular-nums">{formatPence(data[hover]!.pence)}</div>
                </div>
            )}
            <div className="text-subtle mt-2 flex justify-between text-[11px]">
                <span>{data[0]?.label}</span>
                <span>{data[data.length - 1]?.label}</span>
            </div>
        </div>
    );
}

function linePath(points: number[], w: number, h: number, pad: number): string {
    if (points.length === 0) {
        return '';
    }
    const max = Math.max(...points);
    const min = Math.min(...points);
    const span = max - min || 1;
    const step = points.length > 1 ? w / (points.length - 1) : 0;

    return points
        .map((v, i) => {
            const px = i * step;
            const py = max === min ? h / 2 : pad + (1 - (v - min) / span) * (h - pad * 2);

            return `${i ? 'L' : 'M'}${px.toFixed(1)},${py.toFixed(1)}`;
        })
        .join(' ');
}

/** Counts up to a number when it first appears. */
export function CountUp({ value, format }: { value: number; format: (n: number) => string }) {
    const animate = typeof window !== 'undefined' && value > 0 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const [shown, setShown] = useState(animate ? 0 : value);

    useEffect(() => {
        if (!animate) {
            setShown(value);

            return;
        }
        let frame = 0;
        const start = performance.now();
        const tick = (t: number) => {
            const p = Math.min(1, (t - start) / 700);
            setShown(Math.round(value * (1 - Math.pow(1 - p, 3))));
            if (p < 1) {
                frame = requestAnimationFrame(tick);
            }
        };
        frame = requestAnimationFrame(tick);

        return () => cancelAnimationFrame(frame);
    }, [value, animate]);

    return <>{format(shown)}</>;
}
