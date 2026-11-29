import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    BadgePercent,
    BarChart3,
    Building2,
    CreditCard,
    ExternalLink,
    Gauge,
    Globe,
    Inbox,
    LayoutGrid,
    ListChecks,
    Palette,
    Receipt,
    Settings,
    ShieldCheck,
    ShoppingBag,
    Tags,
    Ticket,
    Trophy,
    UserCog,
    Users,
} from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [{ title: 'Your sites', url: '/dashboard', icon: LayoutGrid }];

const adminNavItems: NavItem[] = [
    { title: 'Overview', url: '/admin', icon: ShieldCheck, exact: true },
    { title: 'Operators', url: '/admin/operators', icon: Building2 },
    { title: 'Reports', url: '/admin/reports', icon: BarChart3 },
    { title: 'Enquiries', url: '/admin/enquiries', icon: Inbox },
    { title: 'Plans & add-ons', url: '/admin/catalog', icon: Receipt },
];

export function AppSidebar() {
    const { auth, site } = usePage<SharedData>().props;
    const siteNav: NavItem[] = site
        ? [
              ...(site.status !== 'live' ? [{ title: 'Set up', url: `/sites/${site.slug}/setup`, icon: ListChecks }] : []),
              { title: 'Overview', url: `/sites/${site.slug}`, icon: Gauge, exact: true },
              { title: 'Competitions', url: `/sites/${site.slug}/competitions`, icon: Ticket },
              { title: 'Orders', url: `/sites/${site.slug}/orders`, icon: ShoppingBag },
              { title: 'Customers', url: `/sites/${site.slug}/customers`, icon: Users },
              { title: 'Winners', url: `/sites/${site.slug}/winners`, icon: Trophy },
              ...(site.canPublish
                  ? [
                        { title: 'Offers', url: `/sites/${site.slug}/offers`, icon: BadgePercent },
                        { title: 'Reports', url: `/sites/${site.slug}/reports`, icon: BarChart3 },
                    ]
                  : []),
          ]
        : [];
    const siteSettings: NavItem[] = site
        ? [
              ...(site.canPublish
                  ? [
                        { title: 'Design', url: `/sites/${site.slug}/design`, icon: Palette },
                        { title: 'Site details', url: `/sites/${site.slug}/settings/site`, icon: Settings },
                        { title: 'Payments', url: `/sites/${site.slug}/settings/payments`, icon: CreditCard },
                        { title: 'Domains', url: `/sites/${site.slug}/settings/domains`, icon: Globe },
                    ]
                  : []),
              { title: 'Categories', url: `/sites/${site.slug}/categories`, icon: Tags },
              { title: 'Team', url: `/sites/${site.slug}/settings/team`, icon: UserCog },
          ]
        : [];
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {site ? (
                    <>
                        <NavMain label={site.name} items={siteNav} />
                        <NavMain label="Your site" items={siteSettings} />
                        <SidebarMenu className="px-2">
                            <SidebarMenuItem>
                                <SidebarMenuButton asChild tooltip={{ children: 'View site' }}>
                                    <a href={site.url} target="_blank" rel="noreferrer">
                                        <ExternalLink />
                                        <span>View site</span>
                                    </a>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </>
                ) : (
                    <NavMain label="Account" items={mainNavItems} />
                )}
                {auth.isPlatformAdmin && <NavMain label="RaffleLabs" items={adminNavItems} />}
            </SidebarContent>

            <SidebarFooter>
                {site && (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild>
                                <Link href="/dashboard">
                                    <LayoutGrid />
                                    <span>All sites</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
