import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Check, LayoutTemplate, LoaderCircle, ShieldCheck, Wallet, Zap } from 'lucide-react';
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

    const name = form.data.business_name.trim() || 'Your Brand';
    const address = `${form.data.slug || 'yourcomps'}.${rootDomain}`;

    return (
        <div className="bg-background min-h-svh">
            <Head title="Start your competition site" />
            <header className="flex h-16 items-center justify-between border-b border-white/[.06] px-6 lg:px-8">
                <Link href="/login">
                    <img src="/images/rafflelabs-logo-white.svg" alt="RaffleLabs" className="h-[20px] w-auto" />
                </Link>
                {!signedIn && (
                    <Link href="/login" className="text-muted-foreground hover:text-foreground text-sm transition-colors">
                        Already with us? <span className="text-foreground font-semibold">Sign in</span>
                    </Link>
                )}
            </header>
            <div className="grid lg:grid-cols-[minmax(0,600px)_1fr]">
                <form onSubmit={submit} className="rise grid content-start gap-7 px-6 py-10 lg:px-12">
                    <div>
                        <span className="pill pill-lime">Takes about 15 minutes</span>
                        <h1 className="font-display mt-4 text-[34px] leading-[1.1] font-bold tracking-[-0.02em]">Tell us about your business</h1>
                        <p className="text-muted-foreground mt-2 text-[15px]">This sets up your dashboard and your free web address.</p>
                    </div>

                    <section className="grid gap-5 sm:grid-cols-2">
                        <div className="grid content-start gap-1.5 sm:col-span-2">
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
                        <div className="grid content-start gap-1.5 sm:col-span-2">
                            <Label htmlFor="slug">Your free web address</Label>
                            <div className="border-input bg-sunken focus-within:border-primary/60 flex h-9 items-center overflow-hidden rounded-[9px] border transition-colors">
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
                                <span className="text-muted-foreground flex h-full items-center border-l border-white/[.06] px-3 text-sm">
                                    .{rootDomain}
                                </span>
                            </div>
                            <p id="slug-status" className="flex items-center gap-1 text-xs" aria-live="polite">
                                {checking ? (
                                    <LoaderCircle className="size-3 animate-spin" />
                                ) : check?.available ? (
                                    <span className="flex items-center gap-1 text-[#4ade80]">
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
                            <h2 className="text-subtle text-xs font-semibold tracking-wider uppercase">Choose a plan</h2>
                            <div className="grid gap-3 sm:grid-cols-3">
                                {plans.map((p) => (
                                    <label key={p.key} className="choice grid content-start gap-2" aria-checked={form.data.plan === p.key}>
                                        <span className="flex items-center justify-between">
                                            <span className="font-semibold">{p.name}</span>
                                            <input
                                                type="radio"
                                                name="plan"
                                                value={p.key}
                                                className="sr-only"
                                                checked={form.data.plan === p.key}
                                                onChange={() => form.setData('plan', p.key)}
                                            />
                                            <span
                                                className={cn(
                                                    'grid size-4 place-items-center rounded-full border transition-colors',
                                                    form.data.plan === p.key ? 'border-primary bg-primary' : 'border-white/25',
                                                )}
                                            >
                                                {form.data.plan === p.key && <span className="size-1.5 rounded-full bg-black" />}
                                            </span>
                                        </span>
                                        <span className="font-display text-[19px] leading-6 font-bold">
                                            {p.monthly_price}
                                            {p.monthly_price_pence !== null && (
                                                <span className="text-muted-foreground text-sm font-normal"> /month</span>
                                            )}
                                        </span>
                                        {p.description && <span className="text-muted-foreground text-sm">{p.description}</span>}
                                        <ul className="text-muted-foreground grid gap-1 text-[12.5px]">
                                            {p.features.map((f) => (
                                                <li key={f} className="flex gap-2">
                                                    <Check className="text-primary mt-0.5 size-3.5 shrink-0" />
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
                        <section className="grid gap-5 sm:grid-cols-2">
                            <h2 className="text-subtle border-t border-white/[.06] pt-6 text-xs font-semibold tracking-wider uppercase sm:col-span-2">
                                Your account
                            </h2>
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

                    <label className="text-muted-foreground flex items-start gap-2.5 text-[13px]">
                        <input
                            type="checkbox"
                            className="accent-primary mt-0.5 size-4"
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
                    <Button size="lg" className="h-11 justify-self-end px-6 text-[15px]" disabled={form.processing}>
                        {form.processing && <LoaderCircle className="animate-spin" />}
                        Create my site <ArrowRight className="size-4" />
                    </Button>
                </form>

                <aside aria-hidden="true" className="relative hidden overflow-hidden border-l border-white/[.06] bg-[#0b0c0e] lg:block">
                    <div className="auth-glow absolute -top-40 left-1/4 size-[560px] rounded-full bg-[radial-gradient(circle,rgba(124,92,255,.12),transparent_65%)]" />
                    <div className="sticky top-0 grid gap-8 p-12">
                        <div className="panel stagger grid gap-5 p-6">
                            <span className="pill pill-lime w-fit">What you get</span>
                            {PERKS.map(({ icon: Icon, title, body: b }) => (
                                <div key={title} className="flex gap-3">
                                    <Icon className="text-primary mt-0.5 size-[18px] flex-none" />
                                    <div>
                                        <div className="text-[15px] font-semibold">{title}</div>
                                        <div className="text-muted-foreground text-[13px]">{b}</div>
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div>
                            <div className="text-subtle mb-3 text-xs font-semibold tracking-wider uppercase">Live preview</div>
                            <div className="auth-float overflow-hidden rounded-2xl border border-white/[.08] bg-[#111214] shadow-[0_40px_80px_-30px_rgba(0,0,0,.8)]">
                                <div className="flex items-center gap-1.5 border-b border-white/[.06] px-4 py-3">
                                    <span className="size-2.5 rounded-full bg-white/10" />
                                    <span className="size-2.5 rounded-full bg-white/10" />
                                    <span className="size-2.5 rounded-full bg-white/10" />
                                    <span className="mx-auto max-w-[70%] truncate rounded-md bg-white/[.04] px-3 py-0.5 font-mono text-[11px] text-white/50">
                                        {address}
                                    </span>
                                </div>
                                <div className="bg-[#7c5cff] px-4 py-1.5 text-center text-[10px] font-semibold text-white/90">
                                    Free postal entry on every competition · 18+ · Play responsibly
                                </div>
                                <div className="flex items-center justify-between border-b border-white/[.05] px-5 py-3">
                                    <span className="flex items-center gap-2 text-[13px] font-bold text-white">
                                        <span className="grid size-6 place-items-center rounded-md bg-[#7c5cff] text-[11px]">
                                            {name.charAt(0).toUpperCase()}
                                        </span>
                                        <span key={name} className="fade-in max-w-[180px] truncate">
                                            {name}
                                        </span>
                                    </span>
                                    <span className="flex gap-4 text-[11px] text-white/50">
                                        <span className="text-white">Home</span>
                                        <span>Competitions</span>
                                        <span>Winners</span>
                                    </span>
                                    <span className="rounded-md bg-[#7c5cff] px-2.5 py-1 text-[10px] font-semibold text-white">Join free</span>
                                </div>
                                <div className="grid grid-cols-3 gap-3 p-4">
                                    {PREVIEW.map((c, i) => (
                                        <div
                                            key={c.title}
                                            className="auth-card overflow-hidden rounded-xl border border-white/[.06] bg-[#16171a]"
                                            style={{ animationDelay: `${0.2 + i * 0.12}s` }}
                                        >
                                            <div
                                                className="relative grid aspect-[4/3.2] place-items-center overflow-hidden"
                                                style={{ background: `radial-gradient(circle at 50% 40%, ${c.from}, ${c.to} 75%)` }}
                                            >
                                                <span className="auth-shine absolute inset-0" />
                                                <span className="font-display text-[14px] font-extrabold text-white italic drop-shadow">{c.big}</span>
                                            </div>
                                            <div className="p-2.5">
                                                <div className="text-[11px] font-semibold text-white">{c.title}</div>
                                                <div className="mt-2 h-1 overflow-hidden rounded-full bg-white/[.06]">
                                                    <div className="auth-bar h-full rounded-full bg-[#7c5cff]" style={{ width: `${c.sold}%` }} />
                                                </div>
                                                <div className="mt-2 flex items-center justify-between">
                                                    <span className="text-[12px] font-bold text-[#b9a8ff]">{c.price}</span>
                                                    <span className="rounded bg-[#7c5cff] px-2 py-0.5 text-[9px] font-semibold text-white">
                                                        Enter
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    );
}

const PERKS = [
    { icon: LayoutTemplate, title: 'Your own competition website', body: 'Our storefront design in your brand colours' },
    { icon: Zap, title: 'Instant wins and live draws', body: 'Every draw verified, with a public certificate' },
    { icon: Wallet, title: 'Payments and site credit', body: 'Card payments, wallets and refunds as credit' },
    { icon: ShieldCheck, title: 'Compliance built in', body: 'Free postal entry and 18+ checks on every site' },
];

const PREVIEW = [
    { title: 'The Cash Vault', big: 'WIN £750', price: '£1', sold: 64, from: '#ff2e93', to: '#5b0f4b' },
    { title: 'Console Bundle', big: '£89.99', price: '2p', sold: 30, from: '#a855f7', to: '#3b0764' },
    { title: 'Frosty Fortune', big: 'WIN £500', price: '49p', sold: 82, from: '#38bdf8', to: '#0c2a4d' },
];
