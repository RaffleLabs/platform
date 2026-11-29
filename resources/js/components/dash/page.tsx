import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

/** The padded content area of an admin page (28px gutters, as in the designs). */
export function Page({ children, className, width = 'full' }: { children: ReactNode; className?: string; width?: 'full' | 'narrow' | 'form' }) {
    return (
        <div
            className={cn(
                'mx-auto flex w-full flex-col gap-6 px-4 pt-7 pb-16 md:px-7',
                width === 'narrow' && 'max-w-[880px]',
                width === 'form' && 'max-w-[1280px]',
                className,
            )}
        >
            {children}
        </div>
    );
}

/** Page title, a line under it, and the page's main actions on the right. */
export function PageHeader({ title, sub, actions, eyebrow }: { title: ReactNode; sub?: ReactNode; actions?: ReactNode; eyebrow?: ReactNode }) {
    return (
        <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="min-w-0">
                {eyebrow && <div className="text-accent-ink mb-1.5 text-xs font-semibold tracking-wide uppercase">{eyebrow}</div>}
                <h1 className="font-display text-[26px] leading-8 font-bold">{title}</h1>
                {sub && <div className="text-muted-foreground mt-1 text-sm">{sub}</div>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}

export function Panel({
    title,
    sub,
    actions,
    children,
    className,
    flush = false,
}: {
    title?: ReactNode;
    sub?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
    flush?: boolean;
}) {
    return (
        <section className={cn('panel flex flex-col overflow-hidden', className)}>
            {(title || actions) && (
                <div className="panel-head">
                    <div className="min-w-0">
                        {title && <h2 className="panel-title">{title}</h2>}
                        {sub && <p className="panel-sub">{sub}</p>}
                    </div>
                    {actions && <div className="flex flex-none items-center gap-1.5">{actions}</div>}
                </div>
            )}
            <div className={cn('flex-1', !flush && 'p-[18px]')}>{children}</div>
        </section>
    );
}

export function EmptyState({ icon, title, body, action }: { icon?: ReactNode; title: string; body?: ReactNode; action?: ReactNode }) {
    return (
        <div className="flex flex-col items-center px-6 py-12 text-center">
            {icon && (
                <div className="text-accent-ink mb-4 grid size-11 place-items-center rounded-xl border border-white/[.06] bg-[rgba(180,240,60,.08)]">
                    {icon}
                </div>
            )}
            <h3 className="text-[15px] font-semibold">{title}</h3>
            {body && <p className="text-muted-foreground mt-1.5 max-w-sm text-[13px] leading-5">{body}</p>}
            {action && <div className="mt-5">{action}</div>}
        </div>
    );
}
