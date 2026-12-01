import { EmptyState, Page, PageHeader } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { Wallet } from 'lucide-react';

type Status = 'due' | 'paid' | 'failed' | 'void';

interface Row {
    id: number;
    number: string;
    period: string;
    operator: { name: string; slug: string };
    has_card: boolean;
    card_last4: string | null;
    monthly_pence: number;
    orders_count: number;
    order_fees_pence: number;
    total_pence: number;
    status: Status;
    attempts: number;
    last_error: string | null;
    paid_at: string | null;
    paid_by: 'card' | 'manual' | null;
    next_attempt_at: string | null;
}

interface Props {
    invoices: Paginated<Row>;
    filter: string;
    filters: string[];
    totals: { outstanding_pence: number; failed: number; collected_this_month_pence: number };
    cardsReady: boolean;
}

const filterLabels: Record<string, string> = { outstanding: 'Outstanding', paid: 'Paid', void: 'Cancelled', all: 'All' };
const statusPill: Record<Status, [string, string]> = {
    paid: ['Paid', 'pill-green'],
    due: ['Due', 'pill-blue'],
    failed: ['Failed', 'pill-amber'],
    void: ['Cancelled', 'pill-grey'],
};

export default function AdminBilling({ invoices, filter, filters, totals, cardsReady }: Props) {
    const act = (row: Row, action: 'paid' | 'void' | 'retry') => {
        if (action === 'void' && !window.confirm(`Cancel ${row.number}? ${row.operator.name} won’t be charged for it.`)) return;
        router.put(`/admin/billing/${row.id}`, { action }, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Billing', href: '/admin/billing' }]}>
            <Head title="Billing" />
            <Page>
                <PageHeader
                    title="Billing"
                    sub="Every site’s monthly invoice: raised on the 1st, then taken from the site’s saved card (retried every three days if it fails)."
                />
                <Flash />
                {!cardsReady && (
                    <p className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
                        RaffleLabs’ own Cashflows account isn’t connected yet, so cards can’t be saved or charged. Add
                        RAFFLELABS_CASHFLOWS_CONFIGURATION_ID and RAFFLELABS_CASHFLOWS_API_KEY to the server’s environment. Invoices are still raised
                        and can be marked as paid by hand.
                    </p>
                )}
                <div className="grid gap-3 sm:grid-cols-3">
                    {[
                        ['Outstanding', formatPence(totals.outstanding_pence)],
                        ['Failed payments', formatNumber(totals.failed)],
                        ['Collected this month', formatPence(totals.collected_this_month_pence)],
                    ].map(([label, value]) => (
                        <div key={label} className="panel p-4">
                            <p className="text-subtle text-xs font-semibold tracking-wider uppercase">{label}</p>
                            <p className="font-display mt-1 text-2xl font-bold">{value}</p>
                        </div>
                    ))}
                </div>

                <div className="seg self-start" role="tablist" aria-label="Show invoices">
                    {filters.map((f) => (
                        <Link
                            key={f}
                            href={`/admin/billing?status=${f}`}
                            role="tab"
                            aria-selected={filter === f}
                            className={cn(filter === f && 'on')}
                            preserveScroll
                        >
                            {filterLabels[f]}
                        </Link>
                    ))}
                </div>

                <section className="panel overflow-hidden">
                    {invoices.data.length === 0 ? (
                        <EmptyState icon={<Wallet className="size-5" />} title="Nothing here" body="No invoices match this filter." />
                    ) : (
                        <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Invoices">
                            <table className="tbl">
                                <thead>
                                    <tr>
                                        <th>Invoice</th>
                                        <th>Site</th>
                                        <th className="text-right">Platform</th>
                                        <th className="text-right">Orders</th>
                                        <th className="text-right">Total</th>
                                        <th>Status</th>
                                        <th>
                                            <span className="sr-only">Actions</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {invoices.data.map((row) => (
                                        <tr key={row.id}>
                                            <td>
                                                <a
                                                    className="font-medium hover:underline"
                                                    href={`/sites/${row.operator.slug}/billing/invoices/${row.id}`}
                                                >
                                                    {row.number}
                                                </a>
                                                <div className="text-subtle text-xs">{row.period}</div>
                                            </td>
                                            <td>
                                                <Link className="hover:underline" href={`/admin/operators/${row.operator.slug}`}>
                                                    {row.operator.name}
                                                </Link>
                                                <div className="text-subtle text-xs">
                                                    {row.has_card ? `Card ${row.card_last4 ? `ending ${row.card_last4}` : 'saved'}` : 'No card saved'}
                                                </div>
                                            </td>
                                            <td className="text-right">{formatPence(row.monthly_pence)}</td>
                                            <td className="text-right">
                                                {formatPence(row.order_fees_pence)}
                                                <div className="text-subtle text-xs">{formatNumber(row.orders_count)} orders</div>
                                            </td>
                                            <td className="text-right font-semibold">{formatPence(row.total_pence)}</td>
                                            <td>
                                                <span className={cn('pill', statusPill[row.status][1])}>{statusPill[row.status][0]}</span>
                                                <div className="text-subtle mt-1 text-xs">
                                                    {row.status === 'paid' &&
                                                        row.paid_at &&
                                                        `${row.paid_by === 'manual' ? 'Recorded' : 'Card'} ${formatDate(row.paid_at)}`}
                                                    {(row.status === 'due' || row.status === 'failed') && (row.last_error ?? '')}
                                                    {(row.status === 'due' || row.status === 'failed') && row.next_attempt_at && row.has_card && (
                                                        <> Next try {formatDate(row.next_attempt_at)}</>
                                                    )}
                                                </div>
                                            </td>
                                            <td>
                                                <div className="flex justify-end gap-1.5">
                                                    {(row.status === 'due' || row.status === 'failed') && (
                                                        <>
                                                            {cardsReady && row.has_card && (
                                                                <Button size="sm" variant="outline" onClick={() => act(row, 'retry')}>
                                                                    Charge now
                                                                </Button>
                                                            )}
                                                            <Button size="sm" variant="outline" onClick={() => act(row, 'paid')}>
                                                                Mark paid
                                                            </Button>
                                                        </>
                                                    )}
                                                    {row.status !== 'void' && (
                                                        <Button size="sm" variant="ghost" onClick={() => act(row, 'void')}>
                                                            Cancel
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
                <Pagination links={invoices.links} />
            </Page>
        </AppLayout>
    );
}
