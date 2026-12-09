import { type SharedData, type Site } from '@/types';
import {
    BadgePercent,
    Banknote,
    BarChart3,
    BellRing,
    Building2,
    CalendarDays,
    CreditCard,
    Crown,
    FileText,
    Gauge,
    Gift,
    Globe,
    Home,
    Inbox,
    LayoutTemplate,
    ListChecks,
    Megaphone,
    Receipt,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Trophy,
    Users,
    Wallet,
    type LucideIcon,
} from 'lucide-react';

export type NavLink = {
    title: string;
    url: string;
    icon: LucideIcon;
    /** Only active on exactly this URL (an overview whose URL prefixes its siblings'). */
    exact?: boolean;
    /** Other URL prefixes that also make this link active (e.g. every settings page). */
    also?: string[];
    badge?: number | null;
};

export type NavSection = { label: string | null; links: NavLink[] };

/** The sidebar for an operator's admin, in the order of the designs: run, grow, site. */
export function siteSections(site: Site): NavSection[] {
    const base = `/sites/${site.slug}`;
    const run: NavLink[] = [
        ...(site.status !== 'live' ? [{ title: 'Set up your site', url: `${base}/setup`, icon: ListChecks }] : []),
        { title: 'Dashboard', url: base, icon: Home, exact: true },
        { title: 'Competitions', url: `${base}/competitions`, icon: Trophy },
        { title: 'Orders', url: `${base}/orders`, icon: ShoppingCart },
        { title: 'Customers', url: `${base}/customers`, icon: Users },
        { title: 'Winners', url: `${base}/winners`, icon: Gift, badge: site.counts?.winners || null },
        ...(site.canPublish && (site.cashWallet || site.counts?.withdrawals)
            ? [{ title: 'Withdrawals', url: `${base}/withdrawals`, icon: Banknote, badge: site.counts?.withdrawals || null }]
            : []),
    ];
    if (!site.canPublish) {
        return [{ label: null, links: [...run, { title: 'Reports', url: `${base}/reports`, icon: BarChart3 }] }];
    }

    return [
        { label: null, links: run },
        {
            label: 'Grow',
            links: [
                { title: 'Promotions', url: `${base}/offers`, icon: BadgePercent },
                { title: 'Members’ club', url: `${base}/members`, icon: Crown },
                { title: 'Influencers', url: `${base}/influencers`, icon: Megaphone },
                { title: 'Notifications', url: `${base}/notifications`, icon: BellRing },
            ],
        },
        {
            label: 'Site',
            links: [
                { title: 'Website builder', url: `${base}/design`, icon: LayoutTemplate },
                { title: 'Pages', url: `${base}/pages`, icon: FileText },
                { title: 'Reports', url: `${base}/reports`, icon: BarChart3 },
                ...(site.role === 'owner' || site.role === 'rafflelabs' ? [{ title: 'Billing', url: `${base}/billing`, icon: CreditCard }] : []),
                { title: 'Settings', url: `${base}/settings/site`, icon: Settings, also: [`${base}/settings`, `${base}/categories`] },
            ],
        },
    ];
}

export const adminSection: NavSection = {
    label: 'RaffleLabs',
    links: [
        { title: 'Platform overview', url: '/admin', icon: ShieldCheck, exact: true },
        { title: 'Operators', url: '/admin/operators', icon: Building2 },
        { title: 'Reports', url: '/admin/reports', icon: Gauge },
        { title: 'Enquiries', url: '/admin/enquiries', icon: Inbox },
        { title: 'Demo bookings', url: '/admin/demos', icon: CalendarDays },
        { title: 'Billing', url: '/admin/billing', icon: Wallet },
        { title: 'Plans & add-ons', url: '/admin/catalog', icon: Receipt },
    ],
};

export function sectionsFor(props: SharedData): NavSection[] {
    const sections = props.site ? siteSections(props.site) : [{ label: null, links: [{ title: 'Your sites', url: '/dashboard', icon: Globe }] }];

    return props.auth.isPlatformAdmin ? [...sections, adminSection] : sections;
}

export function isActive(link: NavLink, path: string): boolean {
    if (link.exact) {
        return path === link.url;
    }

    return [link.url, ...(link.also ?? [])].some((u) => path === u || path.startsWith(u + '/'));
}

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]!.toUpperCase())
        .join('');
}
