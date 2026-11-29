import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Member {
    id: number;
    name: string;
    email: string;
    role: 'owner' | 'admin' | 'staff';
    you: boolean;
}

const roles = {
    owner: 'Owner: everything, including the team',
    admin: 'Admin: publish, draw, payments, design',
    staff: 'Staff: drafts, orders, customers, winners',
};

export default function Team({ members, canManage }: { members: Member[]; canManage: boolean }) {
    const { site, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const base = `/sites/${site!.slug}`;
    const form = useForm({ name: '', email: '', role: 'staff' });
    const invite = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/settings/team`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const select = 'field h-9 w-auto pr-8 text-[13px]';
    return (
        <AppLayout
            breadcrumbs={[
                { title: site!.name, href: base },
                { title: 'Team', href: `${base}/settings/team` },
            ]}
        >
            <Head title="Team" />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <h1 className="font-display text-[26px] leading-8 font-bold">Team</h1>
                <Flash />
                <InputError message={errors?.role} />
                <ul className="panel">
                    {members.map((m) => (
                        <li key={m.id} className="flex flex-wrap items-center gap-3 border-t p-4 first:border-t-0">
                            <span className="flex-1">
                                <span className="font-medium">
                                    {m.name}
                                    {m.you && <span className="text-muted-foreground font-normal"> (you)</span>}
                                </span>
                                <span className="text-muted-foreground block text-sm">{m.email}</span>
                            </span>
                            {canManage ? (
                                <>
                                    <select
                                        aria-label={`Role for ${m.name}`}
                                        className={select}
                                        value={m.role}
                                        onChange={(e) =>
                                            router.put(`${base}/settings/team/${m.id}`, { role: e.target.value }, { preserveScroll: true })
                                        }
                                    >
                                        <option value="owner">Owner</option>
                                        <option value="admin">Admin</option>
                                        <option value="staff">Staff</option>
                                    </select>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            if (confirm(`Remove ${m.name} from the team?`))
                                                router.delete(`${base}/settings/team/${m.id}`, { preserveScroll: true });
                                        }}
                                    >
                                        Remove
                                    </Button>
                                </>
                            ) : (
                                <span className="text-sm capitalize">{m.role}</span>
                            )}
                        </li>
                    ))}
                </ul>
                {canManage && (
                    <form onSubmit={invite} className="panel grid gap-4 p-5 sm:grid-cols-2">
                        <h2 className="font-semibold sm:col-span-2">Add someone</h2>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="name">Name</Label>
                            <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            <InputError message={form.errors.name} />
                        </div>
                        <SettingsTabs />
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="email">Email</Label>
                            <Input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="role">Role</Label>
                            <select id="role" className={select} value={form.data.role} onChange={(e) => form.setData('role', e.target.value)}>
                                {Object.entries(roles).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <Button className="justify-self-start" disabled={form.processing}>
                            Add to team
                        </Button>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
