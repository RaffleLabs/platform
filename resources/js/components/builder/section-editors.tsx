import { Field, Toggle } from '@/components/dash/fields';
import { cn } from '@/lib/utils';
import { ImageUp, Loader2, Plus, Trash2 } from 'lucide-react';
import { type ReactNode, useId, useState } from 'react';

export type Settings = Record<string, unknown>;
export type Section = { id: string; type: string; enabled: boolean; settings: Settings };
export type CatalogueItem = { type: string; name: string; description: string; multiple: boolean; defaults: Settings };

const str = (v: unknown) => (typeof v === 'string' ? v : '');
const num = (v: unknown, d: number) => (typeof v === 'number' ? v : Number(v) || d);

export function Seg<T extends string | number>({
    value,
    options,
    onChange,
    className,
}: {
    value: T;
    options: { value: T; label: ReactNode }[];
    onChange: (v: T) => void;
    className?: string;
}) {
    return (
        <div className={cn('seg w-full', className)}>
            {options.map((o) => (
                <button
                    key={String(o.value)}
                    type="button"
                    className={cn('flex-1 justify-center', o.value === value && 'on')}
                    onClick={() => onChange(o.value)}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}

function Text({
    label,
    value,
    onChange,
    max,
    placeholder,
    hint,
    area,
}: {
    label: string;
    value: unknown;
    onChange: (v: string) => void;
    max: number;
    placeholder?: string;
    hint?: string;
    area?: boolean;
}) {
    const v = str(value);
    const id = useId();
    return (
        <Field label={label} htmlFor={id} hint={hint ?? (v.length > max * 0.8 ? `${v.length}/${max}` : undefined)}>
            {area ? (
                <textarea
                    id={id}
                    className="field min-h-24"
                    maxLength={max}
                    value={v}
                    placeholder={placeholder}
                    onChange={(e) => onChange(e.target.value)}
                />
            ) : (
                <input id={id} className="field" maxLength={max} value={v} placeholder={placeholder} onChange={(e) => onChange(e.target.value)} />
            )}
        </Field>
    );
}

function Number_({ label, value, onChange, min, max }: { label: string; value: unknown; onChange: (v: number) => void; min: number; max: number }) {
    return (
        <Field label={label}>
            <div className="flex items-center gap-3">
                <input
                    type="range"
                    min={min}
                    max={max}
                    value={num(value, min)}
                    onChange={(e) => onChange(Number(e.target.value))}
                    className="accent-primary flex-1"
                />
                <span className="w-8 text-right font-mono text-sm tabular-nums">{num(value, min)}</span>
            </div>
        </Field>
    );
}

function Items({
    items,
    fields,
    min,
    max,
    onChange,
    addLabel,
}: {
    items: Record<string, string>[];
    fields: { key: string; label: string; max: number; area?: boolean }[];
    min: number;
    max: number;
    onChange: (items: Record<string, string>[]) => void;
    addLabel: string;
}) {
    return (
        <div className="grid gap-2.5">
            {items.map((item, i) => (
                <div key={i} className="border-border bg-foreground/[.02] grid gap-2 rounded-[10px] border p-3">
                    <div className="flex items-center justify-between">
                        <span className="text-subtle text-[11px] font-semibold tracking-wider uppercase">#{i + 1}</span>
                        <button
                            type="button"
                            className="text-subtle hover:text-[#f87171] disabled:opacity-30"
                            disabled={items.length <= min}
                            onClick={() => onChange(items.filter((_, j) => j !== i))}
                            aria-label="Remove"
                        >
                            <Trash2 className="size-3.5" />
                        </button>
                    </div>
                    {fields.map((f) =>
                        f.area ? (
                            <textarea
                                key={f.key}
                                className="field min-h-20"
                                placeholder={f.label}
                                maxLength={f.max}
                                value={item[f.key] ?? ''}
                                onChange={(e) => onChange(items.map((it, j) => (j === i ? { ...it, [f.key]: e.target.value } : it)))}
                            />
                        ) : (
                            <input
                                key={f.key}
                                className="field"
                                placeholder={f.label}
                                maxLength={f.max}
                                value={item[f.key] ?? ''}
                                onChange={(e) => onChange(items.map((it, j) => (j === i ? { ...it, [f.key]: e.target.value } : it)))}
                            />
                        ),
                    )}
                </div>
            ))}
            {items.length < max && (
                <button
                    type="button"
                    className="btn btn-sm w-fit"
                    onClick={() => onChange([...items, Object.fromEntries(fields.map((f) => [f.key, '']))])}
                >
                    <Plus className="size-3.5" /> {addLabel}
                </button>
            )}
        </div>
    );
}

function LinkField({ label, value, onChange }: { label: string; value: unknown; onChange: (v: string) => void }) {
    const v = str(value);
    const ok = v === '' || /^\/(?!\/)/.test(v) || /^https:\/\//i.test(v);
    return (
        <Field
            label={label}
            hint={ok ? 'A page on your site like /competitions, or a full https:// link.' : undefined}
            error={ok ? undefined : 'Use a page on your site (starting with /) or a full https:// link.'}
        >
            <input className="field" value={v} placeholder="/competitions" onChange={(e) => onChange(e.target.value.trim())} />
        </Field>
    );
}

function ImageField({
    path,
    mediaBase,
    upload,
    onChange,
}: {
    path: unknown;
    mediaBase: string;
    upload: (f: File) => Promise<string | null>;
    onChange: (path: string | null) => void;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const p = str(path);
    return (
        <Field label="Image" hint="A wide image works best, around 1600 × 500. Up to 4 MB." error={error ?? undefined}>
            <label className="hover:border-primary/60 group border-foreground/15 relative grid cursor-pointer place-items-center gap-2 overflow-hidden rounded-xl border border-dashed p-4 text-center transition-colors">
                {p ? (
                    <img src={mediaBase + p} alt="" className="max-h-32 w-full rounded-lg object-cover" />
                ) : (
                    <span className="bg-primary/10 text-primary grid size-11 place-items-center rounded-xl">
                        {busy ? <Loader2 className="size-5 animate-spin" /> : <ImageUp className="size-5" />}
                    </span>
                )}
                <span className="text-sm font-semibold">{busy ? 'Uploading…' : p ? 'Click to replace' : 'Upload an image'}</span>
                <input
                    type="file"
                    className="sr-only"
                    accept="image/png,image/jpeg,image/webp,image/gif"
                    onChange={async (e) => {
                        const f = e.target.files?.[0];
                        e.target.value = '';
                        if (!f) return;
                        setBusy(true);
                        setError(null);
                        const uploaded = await upload(f);
                        setBusy(false);
                        if (uploaded) onChange(uploaded);
                        else setError('That image couldn’t be uploaded. Use a PNG, JPG, WebP or GIF under 4 MB.');
                    }}
                />
            </label>
            {p && (
                <button type="button" className="text-subtle mt-1 text-xs hover:text-[#f87171]" onClick={() => onChange(null)}>
                    Remove image
                </button>
            )}
        </Field>
    );
}

/** The settings form for one section. */
export function SectionEditor({
    section,
    onChange,
    categories,
    mediaBase,
    upload,
}: {
    section: Section;
    onChange: (settings: Settings) => void;
    categories: { name: string; slug: string }[];
    mediaBase: string;
    upload: (f: File) => Promise<string | null>;
}) {
    const s = section.settings;
    const set = (k: string) => (v: unknown) => onChange({ ...s, [k]: v });
    const heads = (
        <>
            <Text label="Small label above" value={s.eyebrow} onChange={set('eyebrow')} max={40} placeholder="Pick a prize" />
            <Text label="Heading" value={s.heading} onChange={set('heading')} max={80} hint="The last word is shown in your brand colour." />
        </>
    );

    switch (section.type) {
        case 'hero':
            return (
                <>
                    <Field label="Which competitions">
                        <Seg
                            value={str(s.source) || 'featured'}
                            onChange={set('source')}
                            options={[
                                { value: 'featured', label: 'Featured' },
                                { value: 'ending', label: 'Ending soon' },
                                { value: 'newest', label: 'Newest' },
                            ]}
                        />
                    </Field>
                    <p className="text-subtle -mt-1 text-xs">Mark competitions as featured in their settings to choose exactly what shows here.</p>
                    <Number_ label="Number of slides" value={s.limit} onChange={set('limit')} min={1} max={8} />
                    <Toggle
                        checked={!!s.autoplay}
                        onChange={set('autoplay')}
                        label="Move slides automatically"
                        sub="Stops as soon as someone swipes."
                    />
                    <Field label="Layout">
                        <Seg
                            value={str(s.style) || 'full'}
                            onChange={set('style')}
                            options={[
                                { value: 'full', label: 'Full screen' },
                                { value: 'split', label: 'Boxed' },
                            ]}
                        />
                    </Field>
                    {str(s.style) !== 'split' && (
                        <>
                            <Toggle
                                checked={s.countdown !== false}
                                onChange={set('countdown')}
                                label="Big countdown"
                                sub="Days, hours, minutes and seconds to the draw."
                            />
                            <Text
                                label="Background video (optional)"
                                value={s.video}
                                onChange={set('video')}
                                max={500}
                                placeholder="https://…/promo.mp4"
                                hint="A link to an .mp4 or .webm file. It plays silently behind the slides."
                            />
                        </>
                    )}
                </>
            );
        case 'live_stats':
            return (
                <>
                    <p className="text-muted-foreground text-[13px]">
                        Shows today’s instant wins (or money paid out when there are none yet). Hidden until there is something to show.
                    </p>
                    <Text
                        label="Button"
                        value={s.button_label}
                        onChange={set('button_label')}
                        max={30}
                        placeholder="Win one now"
                        hint="Leave empty for no button."
                    />
                </>
            );
        case 'competitions':
            return (
                <>
                    {heads}
                    <Field label="Show">
                        <select className="field" value={str(s.filter) || 'all'} onChange={(e) => set('filter')(e.target.value)}>
                            <option value="all">All live competitions</option>
                            <option value="instant">Instant wins only</option>
                            <option value="ending">Ending in the next 24 hours</option>
                            <option value="end_only">End draws only (no instant wins)</option>
                            <option value="penny">Penny plays (25p or less)</option>
                            <option value="featured">Featured only</option>
                            {categories.length > 0 && (
                                <optgroup label="Category">
                                    {categories.map((c) => (
                                        <option key={c.slug} value={`category:${c.slug}`}>
                                            {c.name}
                                        </option>
                                    ))}
                                </optgroup>
                            )}
                        </select>
                    </Field>
                    <Number_ label="Most to show" value={s.limit} onChange={set('limit')} min={1} max={60} />
                    <Toggle
                        checked={!!s.show_filters}
                        onChange={set('show_filters')}
                        label="Quick filter tiles"
                        sub="All, Ending soon, Penny plays, Instant wins… with a bar that sticks to the top as people scroll."
                    />
                </>
            );
        case 'ending_soon':
            return (
                <>
                    {heads}
                    <Number_ label="Most to show" value={s.limit} onChange={set('limit')} min={1} max={12} />
                </>
            );
        case 'steps':
            return (
                <>
                    {heads}
                    <Items
                        items={(s.items as Record<string, string>[]) ?? []}
                        onChange={set('items')}
                        min={2}
                        max={4}
                        addLabel="Add a step"
                        fields={[
                            { key: 'title', label: 'Step title', max: 50 },
                            { key: 'body', label: 'A sentence or two', max: 220, area: true },
                        ]}
                    />
                </>
            );
        case 'winners':
            return (
                <>
                    {heads}
                    <Field label="Layout">
                        <Seg
                            value={str(s.style) || 'carousel'}
                            onChange={set('style')}
                            options={[
                                { value: 'carousel', label: 'Moving carousel' },
                                { value: 'wall', label: 'Wall' },
                            ]}
                        />
                    </Field>
                    <Number_ label="Winners to show" value={s.limit} onChange={set('limit')} min={3} max={12} />
                    <Toggle checked={!!s.show_total} onChange={set('show_total')} label="Show total paid out" />
                </>
            );
        case 'live_feed':
            return (
                <>
                    {heads}
                    <p className="text-subtle text-xs">
                        Real entries and instant wins from the last three days, as first name and surname initial (“Jo B.”). Hidden until there’s some
                        activity.
                    </p>
                </>
            );
        case 'trustpilot':
            return (
                <>
                    {heads}
                    <Text
                        label="Trustpilot business unit ID"
                        value={s.business_unit_id}
                        onChange={set('business_unit_id')}
                        max={24}
                        placeholder="5f1a2b3c4d5e6f7a8b9c0d1e"
                        hint="In Trustpilot Business: Integrations → TrustBox. Shows Trustpilot’s own widget with your real reviews."
                    />
                    <Text
                        label="Your Trustpilot page"
                        value={s.profile_url}
                        onChange={set('profile_url')}
                        max={200}
                        placeholder="https://uk.trustpilot.com/review/yoursite.co.uk"
                    />
                </>
            );
        case 'daily_spin':
            return (
                <>
                    <Text label="Heading" value={s.heading} onChange={set('heading')} max={80} />
                    <Text label="Text" value={s.body} onChange={set('body')} max={200} area />
                    <Text label="Button" value={s.button_label} onChange={set('button_label')} max={30} />
                    <p className="text-subtle text-xs">Only shows when the daily free spin is switched on (Engage tab).</p>
                </>
            );
        case 'verified':
            return heads;
        case 'trust':
            return (
                <p className="text-muted-foreground text-[13px]">
                    Four badges: verified draws, free postal entry, secure payments and 18+. Nothing to set.
                </p>
            );
        case 'faq':
            return (
                <>
                    {heads}
                    <Items
                        items={(s.items as Record<string, string>[]) ?? []}
                        onChange={set('items')}
                        min={1}
                        max={15}
                        addLabel="Add a question"
                        fields={[
                            { key: 'q', label: 'Question', max: 160 },
                            { key: 'a', label: 'Answer', max: 1200, area: true },
                        ]}
                    />
                </>
            );
        case 'text':
            return (
                <>
                    <Text label="Small label above" value={s.eyebrow} onChange={set('eyebrow')} max={40} />
                    <Text label="Heading" value={s.heading} onChange={set('heading')} max={100} />
                    <Text label="Text" value={s.body} onChange={set('body')} max={3000} area />
                    <div className="grid grid-cols-2 gap-3">
                        <Text label="Button" value={s.button_label} onChange={set('button_label')} max={30} placeholder="Optional" hint=" " />
                        <LinkField label="Button link" value={s.button_link} onChange={set('button_link')} />
                    </div>
                    <Field label="Alignment">
                        <Seg
                            value={str(s.align) || 'left'}
                            onChange={set('align')}
                            options={[
                                { value: 'left', label: 'Left' },
                                { value: 'center', label: 'Centred' },
                            ]}
                        />
                    </Field>
                </>
            );
        case 'banner':
            return (
                <>
                    <ImageField path={s.image} mediaBase={mediaBase} upload={upload} onChange={set('image')} />
                    <Text label="Describe the image" value={s.alt} onChange={set('alt')} max={140} hint="For people using screen readers." />
                    <LinkField label="Link (optional)" value={s.link} onChange={set('link')} />
                </>
            );
        case 'cta':
            return (
                <>
                    <Text label="Heading" value={s.heading} onChange={set('heading')} max={80} />
                    <Text label="Text" value={s.body} onChange={set('body')} max={300} area />
                    <div className="grid grid-cols-2 gap-3">
                        <Text label="Button" value={s.button_label} onChange={set('button_label')} max={30} hint=" " />
                        <LinkField label="Button link" value={s.button_link} onChange={set('button_link')} />
                    </div>
                    <p className="text-subtle text-xs">When the button goes to /register, signed-in customers don’t see this banner.</p>
                </>
            );
        default:
            return null;
    }
}
