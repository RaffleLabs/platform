import { formatPence } from '@/lib/money';

/** A small daily bar chart: one bar per day, height by value, labelled for screen readers. */
export function BarChart({ data, label }: { data: { date: string; sales_pence: number; orders: number }[]; label: string }) {
    const max = Math.max(1, ...data.map((d) => d.sales_pence));
    const tickEvery = Math.ceil(data.length / 8);
    return (
        <figure className="grid gap-2">
            <div className="flex h-48 items-end gap-[2px]" role="img" aria-label={label}>
                {data.map((d) => (
                    <div
                        key={d.date}
                        className="bg-primary/80 hover:bg-primary min-h-[2px] flex-1 rounded-t-sm transition-colors"
                        style={{ height: `${(d.sales_pence / max) * 100}%` }}
                        title={`${new Date(d.date).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}: ${formatPence(d.sales_pence)} from ${d.orders} orders`}
                    />
                ))}
            </div>
            <div className="text-muted-foreground flex gap-[2px] text-[10px]">
                {data.map((d, i) => (
                    <span key={d.date} className="flex-1 text-center">
                        {i % tickEvery === 0 ? new Date(d.date).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : ''}
                    </span>
                ))}
            </div>
        </figure>
    );
}
