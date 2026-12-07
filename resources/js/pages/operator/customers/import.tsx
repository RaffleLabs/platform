import { Field } from '@/components/dash/fields';
import { Page, PageHeader, Panel } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect } from 'react';

interface ImportRow {
    id: number;
    source: string;
    file_name: string;
    status: 'uploaded' | 'importing' | 'done' | 'failed';
    total_rows: number;
    created_count: number;
    skipped_count: number;
    credit_pence: number;
    send_invites: boolean;
    created_at: string;
}

interface Current extends ImportRow {
    fields: Record<string, string>;
    headers: string[];
    sample: string[][];
    mapping: Record<string, number | null>;
    problems: string[];
}

interface Props {
    sources: Record<string, string>;
    imports: ImportRow[];
    current: Current | null;
}

const statusLabel: Record<ImportRow['status'], string> = {
    uploaded: 'Waiting for you to check',
    importing: 'Importing…',
    done: 'Done',
    failed: 'Stopped',
};

export default function CustomerImport({ sources, imports, current }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;

    useEffect(() => {
        if (current?.status !== 'importing') {
            return;
        }
        const t = window.setInterval(() => router.reload({ only: ['current', 'imports'] }), 3000);

        return () => window.clearInterval(t);
    }, [current?.status]);

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Customers', href: `${base}/customers` },
                { title: 'Import', href: `${base}/customers/import` },
            ]}
        >
            <Head title="Import customers" />
            <Page width="narrow">
                <PageHeader
                    title="Import customers"
                    sub="Bring your customers and their balances across from RaffleX, CompEngine, WooCommerce or any spreadsheet."
                />
                <Flash />
                {current?.status === 'uploaded' ? <Mapping current={current} action={`${base}/customers/import/${current.id}/run`} /> : null}
                {current && current.status !== 'uploaded' ? <Progress current={current} /> : null}
                {!current && <UploadForm sources={sources} action={`${base}/customers/import`} />}
                {imports.length > 0 && (
                    <Panel title="Earlier imports" flush>
                        <table className="tbl w-full">
                            <thead>
                                <tr>
                                    <th>File</th>
                                    <th>From</th>
                                    <th>Status</th>
                                    <th className="text-right">Imported</th>
                                    <th className="text-right">Balances</th>
                                </tr>
                            </thead>
                            <tbody>
                                {imports.map((i) => (
                                    <tr key={i.id}>
                                        <td>
                                            <Link href={`${base}/customers/import/${i.id}`} className="font-medium hover:underline">
                                                {i.file_name}
                                            </Link>
                                            <div className="text-subtle text-xs">{formatDateTime(i.created_at)}</div>
                                        </td>
                                        <td>{i.source}</td>
                                        <td>{statusLabel[i.status]}</td>
                                        <td className="text-right tabular-nums">{i.created_count.toLocaleString('en-GB')}</td>
                                        <td className="text-right tabular-nums">{formatPence(i.credit_pence, '£0')}</td>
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

function UploadForm({ sources, action }: { sources: Record<string, string>; action: string }) {
    const form = useForm({ file: null as File | null, source: 'rafflex' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(action, { forceFormData: true });
    };

    return (
        <Panel title="1. Upload your customer export">
            <form onSubmit={submit} className="grid gap-4 text-[13px]">
                <Field label="Moving from" htmlFor="source">
                    <select id="source" className="field" value={form.data.source} onChange={(e) => form.setData('source', e.target.value)}>
                        {Object.entries(sources).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </Field>
                <p className="text-muted-foreground">
                    {
                        {
                            rafflex: 'In RaffleX, export your customers (users) as a CSV, including wallet balances.',
                            compengine: 'In CompEngine, use the full data export and pick the customers / users file.',
                            woocommerce:
                                'In WordPress, export users with a plugin such as “Export Users to CSV”, including wallet balances if you use a wallet plugin.',
                            other: 'Any CSV works, as long as it has an email column. You’ll match the columns in the next step.',
                        }[form.data.source]
                    }
                </p>
                <Field label="CSV file" htmlFor="file" error={form.errors.file}>
                    <input id="file" type="file" accept=".csv,text/csv" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                </Field>
                <div>
                    <button className="btn btn-primary" disabled={!form.data.file || form.processing}>
                        Upload and check
                    </button>
                </div>
            </form>
        </Panel>
    );
}

function Mapping({ current, action }: { current: Current; action: string }) {
    const form = useForm({ mapping: current.mapping, send_invites: true as boolean });
    const errors = form.errors as Record<string, string>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(action);
    };

    return (
        <Panel title="2. Check the columns" sub={`${current.file_name} · ${current.total_rows.toLocaleString('en-GB')} rows`}>
            <form onSubmit={submit} className="grid gap-5 text-[13px]">
                <p className="text-muted-foreground">
                    We’ve matched the columns we recognised. Check each one, then import. Customers already on your site (same email) are left as they
                    are, so nothing is imported twice.
                </p>
                <div className="grid gap-3 sm:grid-cols-2">
                    {Object.entries(current.fields).map(([field, label]) => (
                        <Field key={field} label={label} htmlFor={`map-${field}`}>
                            <select
                                id={`map-${field}`}
                                className="field"
                                value={form.data.mapping[field] ?? ''}
                                onChange={(e) =>
                                    form.setData('mapping', { ...form.data.mapping, [field]: e.target.value === '' ? null : Number(e.target.value) })
                                }
                            >
                                <option value="">Not in this file</option>
                                {current.headers.map((h, i) => (
                                    <option key={i} value={i}>
                                        {h || `Column ${i + 1}`}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    ))}
                </div>
                {current.sample.length > 0 && (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="tbl w-full text-xs">
                            <thead>
                                <tr>
                                    {current.headers.map((h, i) => (
                                        <th key={i}>{h}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {current.sample.map((row, r) => (
                                    <tr key={r}>
                                        {current.headers.map((_, i) => (
                                            <td key={i} className="max-w-[180px] truncate">
                                                {row[i] ?? ''}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <ul className="text-muted-foreground list-disc space-y-1 pl-5">
                    <li>Balances become site credit, shown in each customer’s wallet as “Moved from your old site”.</li>
                    <li>Only customers the file marks as opted in get marketing emails.</li>
                    <li>Nobody under 18 is imported. Anyone without a date of birth is asked for it before their first entry.</li>
                    <li>Passwords can’t be moved, so customers set a new one.</li>
                </ul>
                <label className="flex items-start gap-2">
                    <input type="checkbox" checked={form.data.send_invites} onChange={(e) => form.setData('send_invites', e.target.checked)} />
                    <span>Email each imported customer a link to set their password (it works for 14 days).</span>
                </label>
                {errors.mapping && <p className="text-[#f87171]">{errors.mapping}</p>}
                <div>
                    <button className="btn btn-primary" disabled={form.processing}>
                        Import {current.total_rows.toLocaleString('en-GB')} customers
                    </button>
                </div>
            </form>
        </Panel>
    );
}

function Progress({ current }: { current: Current }) {
    return (
        <Panel title={statusLabel[current.status]} sub={`${current.file_name} · from ${current.source}`}>
            <div className="grid gap-3 text-[13px]">
                <div className="grid grid-cols-3 gap-3">
                    <Stat label="Imported" value={current.created_count.toLocaleString('en-GB')} />
                    <Stat label="Skipped" value={current.skipped_count.toLocaleString('en-GB')} />
                    <Stat label="Balances moved" value={formatPence(current.credit_pence, '£0')} />
                </div>
                {current.status === 'done' && (
                    <p className="text-muted-foreground">
                        Skipped rows are customers already on your site, rows without a valid email, or under-18s.
                        {current.send_invites ? ' Everyone imported has been emailed a link to set their password.' : ''}
                    </p>
                )}
                {current.problems.length > 0 && (
                    <details>
                        <summary className="cursor-pointer font-medium">
                            {current.problems.length} {current.problems.length === 1 ? 'note' : 'notes'}
                        </summary>
                        <ul className="text-muted-foreground mt-2 list-disc space-y-1 pl-5">
                            {current.problems.map((p, i) => (
                                <li key={i}>{p}</li>
                            ))}
                        </ul>
                    </details>
                )}
            </div>
        </Panel>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border p-3">
            <div className="text-subtle text-xs">{label}</div>
            <div className="font-display mt-1 text-xl font-bold tabular-nums">{value}</div>
        </div>
    );
}
