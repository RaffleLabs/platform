import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';

export interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total?: number;
}

export function Pagination({ links }: { links: Paginated<unknown>['links'] }) {
    if (links.length <= 3) return null;
    return (
        <nav className="flex flex-wrap gap-1" aria-label="Pages">
            {links.map((l, i) => (
                <Link
                    key={i}
                    href={l.url ?? '#'}
                    preserveScroll
                    className={cn(
                        'rounded-md border px-3 py-1 text-sm',
                        l.active && 'bg-primary text-primary-foreground',
                        !l.url && 'pointer-events-none opacity-50',
                    )}
                    dangerouslySetInnerHTML={{ __html: l.label }}
                />
            ))}
        </nav>
    );
}
