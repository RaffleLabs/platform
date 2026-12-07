import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';

const tabs = [
    ['Site details', '/settings/site'],
    ['Payments', '/settings/payments'],
    ['Emails', '/settings/emails'],
    ['Tracking', '/settings/tracking'],
    ['Integrations', '/settings/integrations'],
    ['Domains', '/settings/domains'],
    ['Team', '/settings/team'],
    ['Categories', '/categories'],
] as const;

export function SettingsTabs() {
    const { site } = usePage<SharedData>().props;
    const url = usePage().url;
    if (!site) return null;
    const base = `/sites/${site.slug}`;
    return (
        <nav className="seg w-fit max-w-full overflow-x-auto" aria-label="Settings">
            {tabs.map(([label, path]) => (
                <Link key={path} href={base + path} prefetch className={cn('whitespace-nowrap', url.startsWith(base + path) && 'on')}>
                    {label}
                </Link>
            ))}
        </nav>
    );
}
