import { Link, usePage } from '@inertiajs/react';
import { BadgeCheck, Sparkles, Zap } from 'lucide-react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

const CARDS = [
    { title: 'The Cash Vault', big: 'WIN £750', price: '£1', sold: 64, from: '#ff2e93', to: '#5b0f4b', tag: 'Instant wins' },
    { title: 'Console Bundle', big: '£89.99', price: '2p', sold: 30, from: '#a855f7', to: '#3b0764', tag: 'Live draw' },
    { title: 'Frosty Fortune', big: 'WIN £500', price: '49p', sold: 82, from: '#38bdf8', to: '#0c2a4d', tag: 'Instant wins' },
];

const POINTS = [
    { icon: BadgeCheck, title: 'Every draw verified', body: 'Public proof anyone can check' },
    { icon: Zap, title: 'Instant wins built in', body: 'Reveal games your players love' },
    { icon: Sparkles, title: 'Your brand, your site', body: 'Colours, domain and pages' },
];

/**
 * Split sign-in screen (BLogin design): the form on the left, a moving preview of a competition site on the right.
 * The preview is decoration only, so it is hidden from screen readers and from small screens.
 */
export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    const expired = (usePage().props as { errors?: Record<string, string> }).errors?.session;
    return (
        <main className="bg-background grid min-h-svh lg:grid-cols-2">
            <div className="flex flex-col justify-center px-6 py-12 sm:px-12 lg:px-[110px]">
                <div className="rise mx-auto w-full max-w-[500px] lg:mx-0">
                    <Link href={route('home')} className="inline-block">
                        <img src="/images/rafflelabs-logo-white.svg" alt="RaffleLabs" className="h-[22px] w-auto" />
                    </Link>
                    <h1 className="font-display mt-12 text-[34px] leading-[1.1] font-bold tracking-[-0.02em] sm:text-[38px]">{title}</h1>
                    {description && <p className="text-muted-foreground mt-3 text-[15px]">{description}</p>}
                    {expired && (
                        <div role="alert" className="mt-6 rounded-[10px] border border-red-500/30 bg-red-500/10 px-4 py-2.5 text-sm text-red-200">
                            {expired}
                        </div>
                    )}
                    <div className="mt-8">{children}</div>
                </div>
            </div>

            <div aria-hidden="true" className="border-border bg-sunken relative hidden overflow-hidden border-l lg:block">
                <div className="auth-glow absolute -top-40 left-1/3 size-[620px] rounded-full bg-[radial-gradient(circle,rgba(180,240,60,.10),transparent_65%)]" />
                <div className="auth-glow-2 absolute right-[-10%] bottom-[-20%] size-[520px] rounded-full bg-[radial-gradient(circle,rgba(124,92,255,.14),transparent_65%)]" />

                <div className="relative flex h-full flex-col justify-center px-14 py-12">
                    <div className="auth-float border-border bg-card overflow-hidden rounded-2xl border shadow-[0_40px_80px_-30px_rgba(0,0,0,.8)]">
                        <div className="border-border flex items-center gap-1.5 border-b px-4 py-3">
                            <span className="size-2.5 rounded-full bg-white/10" />
                            <span className="size-2.5 rounded-full bg-white/10" />
                            <span className="size-2.5 rounded-full bg-white/10" />
                            <span className="bg-foreground/[.04] mx-auto rounded-md px-3 py-0.5 font-mono text-[11px] text-white/60">
                                yourcomps.co.uk
                            </span>
                        </div>
                        <div className="bg-[#7c5cff] px-4 py-1.5 text-center text-[10px] font-semibold text-white/90">
                            Free postal entry on every competition · 18+ · Play responsibly
                        </div>
                        <div className="border-border flex items-center justify-between border-b px-5 py-3">
                            <span className="text-[13px] font-bold text-white">Your Brand</span>
                            <span className="flex gap-4 text-[11px] text-white/50">
                                <span className="text-white">Home</span>
                                <span>Competitions</span>
                                <span>Winners</span>
                            </span>
                            <span className="rounded-md bg-[#7c5cff] px-2.5 py-1 text-[10px] font-semibold text-white">Join free</span>
                        </div>
                        <div className="grid grid-cols-3 gap-3 p-4">
                            {CARDS.map((c, i) => (
                                <div
                                    key={c.title}
                                    className="auth-card border-border overflow-hidden rounded-xl border bg-[#16171a]"
                                    style={{ animationDelay: `${0.2 + i * 0.12}s` }}
                                >
                                    <div
                                        className="relative grid aspect-[4/3.4] place-items-center overflow-hidden"
                                        style={{ background: `radial-gradient(circle at 50% 40%, ${c.from}, ${c.to} 75%)` }}
                                    >
                                        <span className="auth-shine absolute inset-0" />
                                        <span className="font-display text-center text-[15px] leading-tight font-extrabold text-white italic drop-shadow">
                                            {c.big}
                                        </span>
                                    </div>
                                    <div className="p-2.5">
                                        <span className="rounded bg-[#7c5cff]/15 px-1.5 py-0.5 text-[9px] font-semibold text-[#b9a8ff]">{c.tag}</span>
                                        <div className="mt-1.5 text-[11px] font-semibold text-white">{c.title}</div>
                                        <div className="bg-foreground/[.06] mt-2 h-1 overflow-hidden rounded-full">
                                            <div
                                                className="auth-bar h-full rounded-full bg-[#7c5cff]"
                                                style={{ width: `${c.sold}%`, animationDelay: `${0.6 + i * 0.15}s` }}
                                            />
                                        </div>
                                        <div className="mt-2 flex items-center justify-between">
                                            <span className="text-[12px] font-bold text-[#b9a8ff]">
                                                {c.price}
                                                <span className="text-[9px] font-normal text-white/60"> / entry</span>
                                            </span>
                                            <span className="rounded bg-[#7c5cff] px-2 py-0.5 text-[9px] font-semibold text-white">Enter</span>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="stagger mt-10 grid grid-cols-3 gap-6">
                        {POINTS.map(({ icon: Icon, title: t, body }) => (
                            <div key={t}>
                                <Icon className="text-primary size-5" />
                                <div className="mt-3 text-[15px] font-semibold">{t}</div>
                                <div className="text-muted-foreground mt-1 text-[13px]">{body}</div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </main>
    );
}
