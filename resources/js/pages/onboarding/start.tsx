import AppLogoIcon from '@/components/app-logo-icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { Head, Link, useForm } from '@inertiajs/react';
import { Check, LoaderCircle } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';

interface Plan {
    key: string;
    name: string;
    description: string | null;
    monthly_price: string;
    per_order_fee: string;
    monthly_price_pence: number | null;
    features: string[];
}

interface Props {
    plans: Plan[];
    selectedPlan: string;
    rootDomain: string;
    signedIn: boolean;
}

const slugify = (v: string) =>
    v
        .toLowerCase()
        .replace(/&/g, 'and')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 40);

export default function Start({ plans, selectedPlan, rootDomain, signedIn }: Props) {
    const form = useForm({
        business_name: '',
        slug: '',
        plan: selectedPlan || plans[1]?.key || plans[0]?.key || '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        terms: false as boolean,
    });
    const [check, setCheck] = useState<{ available: boolean; message: string | null } | null>(null);
    const [checking, setChecking] = useState(false);
    const slugTouched = useRef(false);

    useEffect(() => {
        if (form.data.slug.length < 3) {
            setCheck(null);
            return;
        }
        setChecking(true);
        const t = setTimeout(async () => {
            const res = await fetch(`/get-started/address?slug=${encodeURIComponent(form.data.slug)}`, { headers: { Accept: 'application/json' } });
            if (res.ok) setCheck(await res.json());
            setChecking(false);
        }, 350);
        return () => clearTimeout(t);
    }, [form.data.slug]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/get-started');
    };

    return (
        <div className="bg-muted/40 min-h-svh">
            <Head title="Start your competition site" />
            <header className="mx-auto flex max-w-5xl items-center justify-between p-6">
                <span className="flex items-center gap-2 font-semibold">
                    <span className="bg-primary text-primary-foreground flex size-8 items-center justify-center rounded-md">
                        <AppLogoIcon className="size-5 fill-current" />
                    </span>
                    RaffleLabs
                </span>
                {!signedIn && (
                    <Link href="/login" className="text-sm underline-offset-4 hover:underline">
                        Already with us? Sign in
                    </Link>
                )}
            </header>
            <form onSubmit={submit} className="mx-auto grid max-w-5xl gap-6 px-6 pb-16">
                <div>
                    <h1 className="text-3xl font-semibold tracking-tight">Start your competition site</h1>
                    <p className="text-muted-foreground mt-1">
                        Your own site with verified draws, instant wins and card payments. Set up takes about 15 minutes.
                    </p>
                </div>

                <section className="panel grid gap-5 p-6 md:grid-cols-2">
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="business_name">Business name</Label>
                        <Input
                            id="business_name"
                            value={form.data.business_name}
                            placeholder="Northstar Prizes"
                            onChange={(e) => {
                                const v = e.target.value;
                                form.setData((d) => ({ ...d, business_name: v, slug: slugTouched.current ? d.slug : slugify(v) }));
                            }}
                        />
                        <InputError message={form.errors.business_name} />
                    </div>
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="slug">Your free web address</Label>
                        <div className="border-input flex h-9 items-center overflow-hidden rounded-md border">
                            <input
                                id="slug"
                                className="h-full min-w-0 flex-1 bg-transparent px-3 text-sm outline-none"
                                value={form.data.slug}
                                onChange={(e) => {
                                    slugTouched.current = true;
                                    form.setData('slug', slugify(e.target.value));
                                }}
                                aria-describedby="slug-status"
                            />
                            <span className="bg-muted text-muted-foreground flex h-full items-center px-3 text-sm">.{rootDomain}</span>
                        </div>
                        <p id="slug-status" className="flex items-center gap-1 text-xs" aria-live="polite">
                            {checking ? (
                                <LoaderCircle className="size-3 animate-spin" />
                            ) : check?.available ? (
                                <span className="flex items-center gap-1 text-emerald-600">
                                    <Check className="size-3" /> Available
                                </span>
                            ) : (
                                check?.message && <span className="text-destructive">{check.message}</span>
                            )}
                            {!check && <span className="text-muted-foreground">You can add your own domain later.</span>}
                        </p>
                        <InputError message={form.errors.slug} />
                    </div>
                </section>

                {plans.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="font-semibold">Choose a plan</h2>
                        <div className="grid gap-3 md:grid-cols-3">
                            {plans.map((p) => (
                                <label
                                    key={p.key}
                                    className={cn(
                                        'bg-card grid cursor-pointer content-start gap-2 rounded-xl border p-5',
                                        form.data.plan === p.key && 'border-foreground ring-foreground/10 ring-4',
                                    )}
                                >
                                    <span className="flex items-center justify-between">
                                        <span className="font-semibold">{p.name}</span>
                                        <input
                                            type="radio"
                                            name="plan"
                                            value={p.key}
                                            checked={form.data.plan === p.key}
                                            onChange={() => form.setData('plan', p.key)}
                                        />
                                    </span>
                                    <span className="text-2xl font-semibold">
                                        {p.monthly_price}
                                        {p.monthly_price_pence !== null && <span className="text-muted-foreground text-sm font-normal"> /month</span>}
                                    </span>
                                    {p.description && <span className="text-muted-foreground text-sm">{p.description}</span>}
                                    <ul className="grid gap-1 text-sm">
                                        {p.features.map((f) => (
                                            <li key={f} className="flex gap-2">
                                                <Check className="mt-0.5 size-4 shrink-0" />
                                                {f}
                                            </li>
                                        ))}
                                    </ul>
                                </label>
                            ))}
                        </div>
                        <p className="text-muted-foreground text-xs">No charge until your site goes live. You can change plan any time.</p>
                        <InputError message={form.errors.plan} />
                    </section>
                )}

                {!signedIn && (
                    <section className="panel grid gap-5 p-6 md:grid-cols-2">
                        <h2 className="font-semibold md:col-span-2">Your account</h2>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="name">Your name</Label>
                            <Input id="name" autoComplete="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="email">Email</Label>
                            <Input
                                id="email"
                                type="email"
                                autoComplete="email"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                            />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="password">Password</Label>
                            <Input
                                id="password"
                                type="password"
                                autoComplete="new-password"
                                value={form.data.password}
                                onChange={(e) => form.setData('password', e.target.value)}
                            />
                            <InputError message={form.errors.password} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="password_confirmation">Confirm password</Label>
                            <Input
                                id="password_confirmation"
                                type="password"
                                autoComplete="new-password"
                                value={form.data.password_confirmation}
                                onChange={(e) => form.setData('password_confirmation', e.target.value)}
                            />
                        </div>
                    </section>
                )}

                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-0.5 size-4"
                        checked={form.data.terms}
                        onChange={(e) => form.setData('terms', e.target.checked)}
                    />
                    <span>
                        I agree to the{' '}
                        <a href="https://rafflelabs.co.uk/terms" target="_blank" rel="noreferrer" className="underline">
                            RaffleLabs terms
                        </a>{' '}
                        and confirm my business runs prize competitions in line with UK law.
                    </span>
                </label>
                <InputError message={form.errors.terms} />
                <Button size="lg" className="justify-self-start" disabled={form.processing}>
                    {form.processing && <LoaderCircle className="animate-spin" />}
                    Create my site
                </Button>
            </form>
        </div>
    );
}
