import { Page, PageHeader, Panel } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

interface Row {
    id: number;
    amount_pence: number;
    status: 'requested' | 'paid' | 'rejected';
    note: string | null;
    created_at: string;
    handled_at: string | null;
    customer: { id: number; name: string; email: string } | null;
    bank: { name: string; sort_code: string; account_number: string } | null;
}

export default function Withdrawals({ enabled, withdrawals }: { enabled: boolean; withdrawals: Row[] }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const waiting = withdrawals.filter((w) => w.status === 'requested');
    const sortCode = (s: string) => s.replace(/(\d{2})(\d{2})(\d{2})/, '$1-$2-$3');

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Withdrawals', href: `${base}/withdrawals` },
            ]}
        >
            <Head title="Withdrawals" />
            <Page width="narrow">
                <PageHeader
                    title="Withdrawals"
                    sub="Customers’ cash balances, withdrawn to their bank. Pay each one from your business bank account, then mark it paid."
                />
                <Flash />
                <Panel title="Cash wallet" sub={enabled ? 'On' : 'Off'}>
                    <div className="flex flex-wrap items-center justify-between gap-3 text-[13px]">
                        <p className="text-muted-foreground max-w-xl">
                            When it’s on, instant wins set up as cash prizes are paid straight into the winner’s cash balance, which they can withdraw
                            or move to site credit. When it’s off, you pay cash prizes out yourself from the Winners page.
                        </p>
                        <button
                            type="button"
                            className="btn"
                            onClick={() => router.put(`${base}/withdrawals/settings`, { enabled: !enabled }, { preserveScroll: true })}
                        >
                            Turn {enabled ? 'off' : 'on'}
                        </button>
                    </div>
                </Panel>
                <Panel
                    title="Waiting to be paid"
                    sub={`${waiting.length} · ${formatPence(
                        waiting.reduce((s, w) => s + w.amount_pence, 0),
                        '£0',
                    )}`}
                >
                    {waiting.length === 0 ? (
                        <p className="text-muted-foreground text-[13px]">Nothing waiting.</p>
                    ) : (
                        <ul className="grid gap-3">
                            {waiting.map((w) => (
                                <li key={w.id} className="grid gap-2 rounded-lg border p-3 text-[13px] sm:grid-cols-[1fr_auto] sm:items-center">
                                    <div>
                                        <div className="font-display text-lg font-bold tabular-nums">{formatPence(w.amount_pence)}</div>
                                        {w.customer && (
                                            <Link href={`${base}/customers/${w.customer.id}`} className="hover:underline">
                                                {w.customer.name} <span className="text-muted-foreground">{w.customer.email}</span>
                                            </Link>
                                        )}
                                        {w.bank && (
                                            <div className="mt-1 font-mono text-xs">
                                                {w.bank.name} · {sortCode(w.bank.sort_code)} · {w.bank.account_number}
                                            </div>
                                        )}
                                        <div className="text-subtle text-xs">Asked {formatDateTime(w.created_at)}</div>
                                    </div>
                                    <div className="flex gap-2">
                                        <button
                                            type="button"
                                            className="btn btn-primary"
                                            onClick={() =>
                                                confirm(`Have you paid ${formatPence(w.amount_pence)} to ${w.bank?.name ?? 'them'}?`) &&
                                                router.post(`${base}/withdrawals/${w.id}/paid`, {}, { preserveScroll: true })
                                            }
                                        >
                                            Mark paid
                                        </button>
                                        <button
                                            type="button"
                                            className="btn btn-ghost"
                                            onClick={() => {
                                                const note = prompt('Why can’t it be paid? This goes in the email to the customer.');
                                                if (note) {
                                                    router.post(`${base}/withdrawals/${w.id}/reject`, { note }, { preserveScroll: true });
                                                }
                                            }}
                                        >
                                            Reject
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
                {withdrawals.some((w) => w.status !== 'requested') && (
                    <Panel title="Done" flush>
                        <table className="tbl w-full text-sm">
                            <tbody>
                                {withdrawals
                                    .filter((w) => w.status !== 'requested')
                                    .map((w) => (
                                        <tr key={w.id}>
                                            <td>{w.customer?.name}</td>
                                            <td className="tabular-nums">{formatPence(w.amount_pence)}</td>
                                            <td>{w.status === 'paid' ? 'Paid' : `Rejected: ${w.note}`}</td>
                                            <td className="text-subtle text-right">{w.handled_at ? formatDateTime(w.handled_at) : ''}</td>
                                        </tr>
                                    ))}
                            </tbody>
                        </table>
                    </Panel>
                )}
            </Page>
        </AppLayout>
    );
}
