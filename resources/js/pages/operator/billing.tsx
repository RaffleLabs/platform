import { EmptyState, Page, PageHeader, Panel } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatNumber } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { CreditCard, FileText } from 'lucide-react';

interface InvoiceRow {
    id: number;
    number: string;
    period: string;
    total_pence: number;
    orders_count: number;
    status: 'due' | 'paid' | 'failed' | 'void';
    paid_at: string | null;
    last_error: string | null;
}

interface Props {
    terms: { plan: string | null; monthly_pence: number | null; per_order_pence: number };
    live: boolean;
    month: {
        label: string;
        next_bill: string;
        monthly_pence: number;
        orders_count: number;
        per_order_pence: number;
        order_fees_pence: number;
        total_pence: number;
    };
    card: { last4: string | null; added_at: string | null } | null;
    cardsReady: boolean;
    invoices: InvoiceRow[];
}

const statusLabel: Record<InvoiceRow['status'], [string, string]> = {
    paid: ['Paid', 'pill pill-green'],
    due: ['Due', 'pill pill-blue'],
    failed: ['Payment failed', 'pill pill-amber'],
    void: ['Cancelled', 'pill pill-grey'],
};

export default function Billing({ terms, live, month, card, cardsReady, invoices }: Props) {
    const page = usePage<SharedData & { errors: Record<string, string> }>();
    const site = page.props.site!;
    const base = `/sites/${site.slug}`;
    const addCard = () => router.post(`${base}/billing/card`);
    const owed = invoices.filter((i) => i.status === 'due' || i.status === 'failed');

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Billing', href: `${base}/billing` },
            ]}
        >
            <Head title="Billing" />
            <Page>
                <PageHeader
                    title="Billing"
                    sub={
                        terms.monthly_pence !== null
                            ? `${formatPence(terms.monthly_pence)} a month plus ${formatPence(terms.per_order_pence)} per paid order. Billed on the 1st of each month for the month before.`
                            : 'Your RaffleLabs bill.'
                    }
                />
                <Flash />

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                    <Panel title={`${month.label} so far`} sub={`Billed on ${month.next_bill}`}>
                        <div className="grid gap-2 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Platform{!live && ' (starts when your site goes live)'}</span>
                                <span>{formatPence(month.monthly_pence)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">
                                    {formatNumber(month.orders_count)} paid {month.orders_count === 1 ? 'order' : 'orders'} at{' '}
                                    {formatPence(month.per_order_pence)}
                                </span>
                                <span>{formatPence(month.order_fees_pence)}</span>
                            </div>
                            <div className="border-border flex justify-between border-t pt-2 text-base font-semibold">
                                <span>Total so far</span>
                                <span>{formatPence(month.total_pence)}</span>
                            </div>
                        </div>
                    </Panel>

                    <Panel title="Payment card">
                        {card ? (
                            <div className="grid gap-3 text-sm">
                                <p className="flex items-center gap-2">
                                    <CreditCard className="size-4" />
                                    {card.last4 ? `Card ending ${card.last4}` : 'Card saved'}
                                    {card.added_at && <span className="text-subtle">· added {formatDate(card.added_at)}</span>}
                                </p>
                                <p className="text-muted-foreground">We take your bill from this card on the 1st of each month.</p>
                                {cardsReady && (
                                    <Button variant="outline" className="self-start" onClick={addCard}>
                                        Use a different card
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <div className="grid gap-3 text-sm">
                                <p className="text-muted-foreground">
                                    Save a card and we’ll take your bill from it each month. You’ll enter it on our payment provider’s secure page,
                                    and we never see the number.
                                </p>
                                {cardsReady ? (
                                    <Button className="self-start" onClick={addCard}>
                                        Add a card
                                    </Button>
                                ) : (
                                    <p className="text-subtle">
                                        Card payments for billing are being set up. We’ll invoice you by email in the meantime.
                                    </p>
                                )}
                            </div>
                        )}
                        <InputError message={page.props.errors?.card} className="mt-2" />
                    </Panel>
                </div>

                {owed.length > 0 && (
                    <p className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
                        {owed.length === 1 ? 'One invoice is' : `${owed.length} invoices are`} waiting to be paid
                        {owed[0].last_error && owed[0].last_error !== 'No card saved yet.' ? `: ${owed[0].last_error}` : '.'}{' '}
                        {!card && (cardsReady ? 'Add a card to pay.' : 'We’ll email you how to pay.')}
                    </p>
                )}

                <Panel title="Invoices" flush>
                    {invoices.length === 0 ? (
                        <EmptyState
                            icon={<FileText className="size-5" />}
                            title="No invoices yet"
                            body="Your first invoice arrives on the 1st after your site goes live."
                        />
                    ) : (
                        <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Invoices">
                            <table className="tbl">
                                <thead>
                                    <tr>
                                        <th>Invoice</th>
                                        <th>Month</th>
                                        <th className="text-right">Orders</th>
                                        <th className="text-right">Total</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {invoices.map((i) => (
                                        <tr key={i.id}>
                                            <td>
                                                <a className="font-medium hover:underline" href={`${base}/billing/invoices/${i.id}`}>
                                                    {i.number}
                                                </a>
                                            </td>
                                            <td>{i.period}</td>
                                            <td className="text-right">{formatNumber(i.orders_count)}</td>
                                            <td className="text-right">{formatPence(i.total_pence)}</td>
                                            <td>
                                                <span className={statusLabel[i.status][1]}>{statusLabel[i.status][0]}</span>
                                                {i.paid_at && <span className="text-subtle ml-2 text-xs">{formatDate(i.paid_at)}</span>}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
            </Page>
        </AppLayout>
    );
}
