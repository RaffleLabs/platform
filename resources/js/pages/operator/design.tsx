import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { ImageUp, Monitor, RotateCcw, Smartphone } from 'lucide-react';
import { type FormEvent, useCallback, useEffect, useMemo, useRef, useState } from 'react';

type Theme = {
    brand: string;
    background: string;
    cards: string;
    text: string;
    muted: string;
    heading_style: string;
    body_font: string;
    corners: string;
    pill_buttons: boolean;
    glow: boolean;
};

interface Props {
    theme: Theme;
    defaults: Theme;
    logoUrl: string | null;
    previewUrl: string;
    options: { heading_style: string[]; body_font: string[]; corners: string[] };
}

const brandPresets = ['#7c5cff', '#19d3e0', '#ff3fa4', '#b6f23c', '#ffc83d', '#ff6a2b', '#22c55e', '#3b82f6'];
const palettes: { name: string; values: Pick<Theme, 'background' | 'cards' | 'text' | 'muted'> }[] = [
    { name: 'Midnight', values: { background: '#07080c', cards: '#0f1117', text: '#ffffff', muted: '#9aa0ae' } },
    { name: 'Deep sea', values: { background: '#03080a', cards: '#081114', text: '#e9f6f7', muted: '#8fa9ad' } },
    { name: 'Plum', values: { background: '#0b0612', cards: '#140c1d', text: '#ffffff', muted: '#a596b5' } },
    { name: 'Light', values: { background: '#f4f5f8', cards: '#ffffff', text: '#14161c', muted: '#646a78' } },
];
const labels: Record<'heading_style' | 'body_font' | 'corners', Record<string, string>> = {
    heading_style: { wide: 'Wide (Unbounded)', italic: 'Bold italic (Kanit)', rounded: 'Rounded (Lilita One)', condensed: 'Condensed (Bebas Neue)' },
    body_font: { inter: 'Inter', manrope: 'Manrope', outfit: 'Outfit' },
    corners: { sharp: 'Sharp', rounded: 'Rounded', extra: 'Extra round' },
};

function Colour({ id, label, value, onChange }: { id: string; label: string; value: string; onChange: (v: string) => void }) {
    return (
        <div className="flex items-center justify-between gap-3">
            <Label htmlFor={id}>{label}</Label>
            <span className="flex items-center gap-2">
                <input
                    id={id}
                    type="color"
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    className="size-8 cursor-pointer rounded border"
                />
                <input
                    aria-label={`${label} hex`}
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    className="border-input w-24 rounded-md border px-2 py-1 font-mono text-xs"
                />
            </span>
        </div>
    );
}

export default function Design({ theme, defaults, logoUrl, previewUrl, options }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm({ ...theme, logo: null as File | null, remove_logo: false as boolean });
    const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
    const [dragging, setDragging] = useState(false);
    const [localLogo, setLocalLogo] = useState<string | null>(null);
    const [frameKey, setFrameKey] = useState(0);
    const frame = useRef<HTMLIFrameElement>(null);
    const shownLogo = form.data.remove_logo ? null : (localLogo ?? logoUrl);
    const pickLogo = (file: File) => {
        form.setData((d) => ({ ...d, logo: file, remove_logo: false }));
        const reader = new FileReader();
        reader.onload = () => setLocalLogo(typeof reader.result === 'string' ? reader.result : null);
        reader.readAsDataURL(file);
    };
    // Show a picked (not yet saved) logo in the preview straight away.
    const sendLogo = useCallback(() => {
        if (localLogo) frame.current?.contentWindow?.postMessage({ type: 'rl-preview-logo', src: localLogo }, '*');
    }, [localLogo]);
    useEffect(() => {
        sendLogo();
        const onMessage = (e: MessageEvent) => {
            if ((e.data as { type?: string })?.type === 'rl-preview-ready') sendLogo();
        };
        window.addEventListener('message', onMessage);

        return () => window.removeEventListener('message', onMessage);
    }, [sendLogo]);
    const visual = useMemo(() => {
        // eslint-disable-next-line @typescript-eslint/no-unused-vars
        const { logo, remove_logo, ...rest } = form.data;
        return rest;
    }, [form.data]);
    const [previewSrc, setPreviewSrc] = useState(previewUrl);
    useEffect(() => {
        const t = setTimeout(() => {
            const encoded = btoa(JSON.stringify(visual)).replace(/\+/g, '-').replace(/\//g, '_');
            setPreviewSrc(`${previewUrl}?preview_theme=${encoded}`);
        }, 400);
        return () => clearTimeout(t);
    }, [visual, previewUrl]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/design`, {
            forceFormData: true,
            preserveScroll: true,
            // What was just saved is the new starting point, so "not saved yet" and the Save button reset.
            onSuccess: () => {
                const saved = { ...form.data, logo: null, remove_logo: false };
                form.setDefaults(saved);
                form.setData(saved);
                setLocalLogo(null);
                // Reload the preview so it shows what is now saved (a new logo included).
                setFrameKey((k) => k + 1);
            },
        });
    };
    const select = 'border-input bg-background h-9 w-full rounded-md border px-2 text-sm';

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Website builder', href: `${base}/design` },
            ]}
        >
            <Head title="Website builder" />
            <div className="grid gap-6 px-4 pt-7 pb-16 md:px-7 xl:grid-cols-[22rem_1fr]">
                <form onSubmit={submit} className="grid content-start gap-5">
                    <div className="flex items-center justify-between">
                        <h1 className="font-display text-[26px] leading-8 font-bold">Website builder</h1>
                        <Button disabled={form.processing || !form.isDirty}>Save</Button>
                    </div>
                    <Flash />
                    <section className="panel grid gap-4 p-4">
                        <div>
                            <h2 className="font-semibold">Logo</h2>
                            <p className="text-muted-foreground mt-1 text-xs">Shown in your site’s header and footer, and as the browser tab icon.</p>
                        </div>
                        <label
                            className={cn(
                                'group relative grid cursor-pointer place-items-center gap-2 rounded-xl border border-dashed p-5 text-center transition-colors',
                                dragging ? 'border-primary bg-primary/5' : 'hover:border-primary/60 border-white/15 hover:bg-white/[.02]',
                            )}
                            onDragOver={(e) => {
                                e.preventDefault();
                                setDragging(true);
                            }}
                            onDragLeave={() => setDragging(false)}
                            onDrop={(e) => {
                                e.preventDefault();
                                setDragging(false);
                                const file = e.dataTransfer.files?.[0];
                                if (file) pickLogo(file);
                            }}
                        >
                            {shownLogo ? (
                                <span className="grid h-24 w-full place-items-center rounded-lg bg-[repeating-conic-gradient(#ffffff0d_0%_25%,transparent_0%_50%)] bg-[length:16px_16px] p-3">
                                    <img src={shownLogo} alt="Your logo" className="h-[72px] w-auto max-w-full object-contain" />
                                </span>
                            ) : (
                                <span className="bg-primary/10 text-primary grid size-12 place-items-center rounded-xl transition-transform group-hover:scale-105">
                                    <ImageUp className="size-5" />
                                </span>
                            )}
                            <span className="text-sm font-semibold">{shownLogo ? 'Drop a new file or click to replace' : 'Upload your logo'}</span>
                            <span className="text-muted-foreground text-xs">
                                PNG, SVG, WebP or JPG, up to 2 MB. A wide logo on a transparent background looks best.
                            </span>
                            <input
                                type="file"
                                className="sr-only"
                                accept="image/png,image/jpeg,image/webp,image/svg+xml"
                                aria-label="Upload a logo"
                                onChange={(e) => {
                                    const file = e.target.files?.[0];
                                    if (file) pickLogo(file);
                                    e.target.value = '';
                                }}
                            />
                        </label>
                        {form.data.logo && <p className="text-xs text-[#fbbf24]">New logo picked: save to put it on your site.</p>}
                        {(logoUrl || form.data.logo) && !form.data.remove_logo && (
                            <button
                                type="button"
                                className="btn btn-sm w-fit"
                                onClick={() => {
                                    form.setData((d) => ({ ...d, logo: null, remove_logo: !!logoUrl }));
                                    setLocalLogo(null);
                                }}
                            >
                                Remove logo
                            </button>
                        )}
                        {form.data.remove_logo && (
                            <p className="text-muted-foreground text-xs">
                                Your logo will be removed when you save.{' '}
                                <button type="button" className="text-primary hover:underline" onClick={() => form.setData('remove_logo', false)}>
                                    Undo
                                </button>
                            </p>
                        )}
                        <InputError message={form.errors.logo} />
                    </section>
                    <section className="panel grid gap-3 p-4">
                        <h2 className="font-semibold">Brand colour</h2>
                        <p className="text-muted-foreground text-xs">Buttons, prices, frames and glow all use this one colour.</p>
                        <div className="flex flex-wrap gap-2">
                            {brandPresets.map((c) => (
                                <button
                                    key={c}
                                    type="button"
                                    aria-label={`Use ${c}`}
                                    onClick={() => form.setData('brand', c)}
                                    className={cn('size-8 rounded-full border-2', form.data.brand === c ? 'border-foreground' : 'border-transparent')}
                                    style={{ background: c }}
                                />
                            ))}
                        </div>
                        <Colour id="brand" label="Custom" value={form.data.brand} onChange={(v) => form.setData('brand', v)} />
                        <InputError message={form.errors.brand} />
                    </section>
                    <section className="panel grid gap-3 p-4">
                        <h2 className="font-semibold">Page colours</h2>
                        <div className="grid grid-cols-2 gap-2">
                            {palettes.map((p) => (
                                <button
                                    key={p.name}
                                    type="button"
                                    onClick={() => form.setData((d) => ({ ...d, ...p.values }))}
                                    className="flex items-center gap-2 rounded-lg border p-2 text-left text-sm"
                                >
                                    <span
                                        className="size-6 rounded"
                                        style={{ background: p.values.background, boxShadow: `inset 0 0 0 6px ${p.values.cards}` }}
                                    />
                                    {p.name}
                                </button>
                            ))}
                        </div>
                        <Colour id="background" label="Background" value={form.data.background} onChange={(v) => form.setData('background', v)} />
                        <Colour id="cards" label="Cards and panels" value={form.data.cards} onChange={(v) => form.setData('cards', v)} />
                        <Colour id="text" label="Text" value={form.data.text} onChange={(v) => form.setData('text', v)} />
                        <Colour id="muted" label="Secondary text" value={form.data.muted} onChange={(v) => form.setData('muted', v)} />
                    </section>
                    <section className="panel grid gap-3 p-4">
                        <h2 className="font-semibold">Type and shape</h2>
                        {(['heading_style', 'body_font', 'corners'] as const).map((k) => (
                            <div key={k} className="grid content-start gap-1.5">
                                <Label htmlFor={k}>{{ heading_style: 'Headings', body_font: 'Body text', corners: 'Corners' }[k]}</Label>
                                <select id={k} className={select} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)}>
                                    {options[k].map((o) => (
                                        <option key={o} value={o}>
                                            {labels[k][o] ?? o.charAt(0).toUpperCase() + o.slice(1)}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        ))}
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.pill_buttons}
                                onChange={(e) => form.setData('pill_buttons', e.target.checked)}
                            />
                            Pill-shaped buttons
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.glow}
                                onChange={(e) => form.setData('glow', e.target.checked)}
                            />
                            Glow on buttons and featured cards
                        </label>
                    </section>

                    <button
                        type="button"
                        className="text-muted-foreground flex items-center gap-1 justify-self-start text-sm hover:underline"
                        onClick={() => form.setData((d) => ({ ...d, ...defaults }))}
                    >
                        <RotateCcw className="size-3.5" /> Back to the default look
                    </button>
                </form>

                <section className="grid content-start gap-3">
                    <div className="flex items-center justify-between">
                        <span className="text-muted-foreground text-sm">Live preview{form.isDirty ? ' (not saved yet)' : ''}</span>
                        <div className="flex gap-1">
                            <Button
                                type="button"
                                size="icon"
                                variant={device === 'desktop' ? 'secondary' : 'ghost'}
                                aria-label="Desktop preview"
                                onClick={() => setDevice('desktop')}
                            >
                                <Monitor />
                            </Button>
                            <Button
                                type="button"
                                size="icon"
                                variant={device === 'mobile' ? 'secondary' : 'ghost'}
                                aria-label="Mobile preview"
                                onClick={() => setDevice('mobile')}
                            >
                                <Smartphone />
                            </Button>
                        </div>
                    </div>
                    <div className="bg-muted flex justify-center overflow-hidden rounded-xl border p-3">
                        <iframe
                            key={frameKey}
                            ref={frame}
                            title="Site preview"
                            src={previewSrc}
                            className={cn('h-[78vh] rounded-lg border bg-white transition-all', device === 'desktop' ? 'w-full' : 'w-[390px]')}
                        />
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
