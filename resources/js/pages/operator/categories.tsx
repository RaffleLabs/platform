import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { type FormEvent } from 'react';

interface Category {
    id: number;
    name: string;
    slug: string;
    sort_order: number;
    competitions_count: number;
}

function Row({ c, base }: { c: Category; base: string }) {
    const form = useForm({ name: c.name, sort_order: c.sort_order });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/categories/${c.id}`, { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="grid grid-cols-[1fr_6rem_auto_auto] items-center gap-2 border-t p-3 first:border-t-0">
            <Input aria-label="Name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            <Input
                aria-label="Order"
                type="number"
                min={0}
                value={form.data.sort_order}
                onChange={(e) => form.setData('sort_order', Number(e.target.value))}
            />
            <Button size="sm" variant="outline" disabled={!form.isDirty || form.processing}>
                Save
            </Button>
            <Button
                type="button"
                size="icon"
                variant="ghost"
                aria-label={`Remove ${c.name}`}
                onClick={() => {
                    if (confirm(`Remove “${c.name}”? Its ${c.competitions_count} competitions stay on sale, uncategorised.`))
                        router.delete(`${base}/categories/${c.id}`, { preserveScroll: true });
                }}
            >
                <Trash2 />
            </Button>
        </form>
    );
}

export default function Categories({ categories }: { categories: Category[] }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm({ name: '' });
    const add = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/categories`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Categories', href: `${base}/categories` },
            ]}
        >
            <Head title="Categories" />
            <div className="mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">Categories</h1>
                    <p className="text-muted-foreground text-sm">
                        Filters on your competitions page, such as Cars, Cash or Tech. Lower numbers show first.
                    </p>
                </div>
                <SettingsTabs />
                <Flash />
                <div className="panel">
                    {categories.length === 0 && <p className="text-muted-foreground p-4 text-sm">No categories yet.</p>}
                    {categories.map((c) => (
                        <Row key={c.id} c={c} base={base} />
                    ))}
                </div>
                <form onSubmit={add} className="flex gap-2">
                    <Input
                        aria-label="New category"
                        placeholder="New category"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                    <Button disabled={form.processing}>Add</Button>
                </form>
                <InputError message={form.errors.name} />
            </div>
        </AppLayout>
    );
}
