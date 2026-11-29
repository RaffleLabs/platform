import { cn } from '@/lib/utils';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

export function Field({
    label,
    htmlFor,
    hint,
    error,
    children,
    className,
}: {
    label: ReactNode;
    htmlFor?: string;
    hint?: ReactNode;
    error?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('min-w-0', className)}>
            <label htmlFor={htmlFor} className="field-label">
                {label}
            </label>
            {children}
            {error ? <p className="mt-1.5 text-xs font-medium text-[#f87171]">{error}</p> : hint ? <p className="field-hint">{hint}</p> : null}
        </div>
    );
}

/** An input with a fixed prefix, like "£". */
export function Affix({ prefix, suffix, children }: { prefix?: string; suffix?: string; children: ReactNode }) {
    return (
        <div className="relative">
            {prefix && (
                <span className="text-subtle pointer-events-none absolute top-1/2 left-0 grid h-full w-8 -translate-y-1/2 place-items-center border-r border-white/[.08] text-[13px]">
                    {prefix}
                </span>
            )}
            <div className={cn(prefix && '[&_.field]:pl-10', suffix && '[&_.field]:pr-12')}>{children}</div>
            {suffix && <span className="text-subtle pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs">{suffix}</span>}
        </div>
    );
}

export function Toggle({
    checked,
    onChange,
    label,
    sub,
    disabled,
}: {
    checked: boolean;
    onChange?: (v: boolean) => void;
    label: ReactNode;
    sub?: ReactNode;
    disabled?: boolean;
}) {
    return (
        <div className="flex items-center justify-between gap-4 py-1">
            <div>
                <div className="text-[13px] font-semibold">{label}</div>
                {sub && <div className="text-subtle text-xs">{sub}</div>}
            </div>
            <button
                type="button"
                role="switch"
                aria-checked={checked}
                aria-label={typeof label === 'string' ? label : undefined}
                disabled={disabled}
                onClick={() => onChange?.(!checked)}
                className={cn('toggle', disabled && 'cursor-not-allowed opacity-60')}
            />
        </div>
    );
}

/** A row of selectable tiles that behave as radio buttons. */
export function Choices<T extends string>({
    value,
    onChange,
    options,
    disabled,
    label,
}: {
    value: T;
    onChange: (v: T) => void;
    options: { value: T; title: string; body: string; icon: LucideIcon; soon?: boolean; disabled?: boolean }[];
    disabled?: boolean;
    label: string;
}) {
    return (
        <div role="radiogroup" aria-label={label} className="grid gap-3 sm:grid-cols-3">
            {options.map((o) => {
                const on = value === o.value;
                const off = disabled || o.soon || o.disabled;
                const Icon = o.icon;

                return (
                    <button
                        key={o.value}
                        type="button"
                        role="radio"
                        aria-checked={on}
                        aria-disabled={off && !on ? true : undefined}
                        onClick={() => !off && onChange(o.value)}
                        className="choice"
                    >
                        <div className="flex items-start justify-between">
                            <Icon className={cn('size-[17px]', on ? 'text-primary' : 'text-muted-foreground')} />
                            {o.soon ? (
                                <span className="pill pill-grey pill-plain text-[11px]">Soon</span>
                            ) : (
                                <span
                                    className={cn(
                                        'grid size-4 place-items-center rounded-full border-2 transition-colors',
                                        on ? 'border-primary' : 'border-[#3a3c42] bg-white',
                                    )}
                                >
                                    {on && <span className="bg-primary size-2 rounded-full" />}
                                </span>
                            )}
                        </div>
                        <div className="mt-5 text-[13px] font-semibold">{o.title}</div>
                        <div className="text-subtle mt-0.5 text-xs leading-4">{o.body}</div>
                    </button>
                );
            })}
        </div>
    );
}

/** A numbered section card of a long form (CreateCompetition). */
export function FormSection({
    id,
    n,
    title,
    sub,
    done,
    children,
    aside,
}: {
    id: string;
    n: number;
    title: string;
    sub?: string;
    done?: boolean;
    children: ReactNode;
    aside?: ReactNode;
}) {
    return (
        <section id={id} className="panel scroll-mt-20" aria-labelledby={`${id}-title`}>
            <div className="panel-head">
                <div className="flex items-start gap-3">
                    <span
                        className={cn(
                            'mt-px grid size-6 flex-none place-items-center rounded-full text-[11px] font-bold transition-colors',
                            done ? 'bg-primary text-primary-foreground' : 'bg-[rgba(180,240,60,.12)] text-[#b4f03c]',
                        )}
                    >
                        {n}
                    </span>
                    <div>
                        <h2 id={`${id}-title`} className="panel-title">
                            {title}
                        </h2>
                        {sub && <p className="panel-sub">{sub}</p>}
                    </div>
                </div>
                {aside}
            </div>
            <div className="flex flex-col gap-5 p-[18px]">{children}</div>
        </section>
    );
}
