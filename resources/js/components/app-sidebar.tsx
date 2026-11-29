import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Building2, CreditCard, ExternalLink, Gauge, LayoutGrid, Receipt, ShieldCheck, ShoppingBag, Ticket, Trophy, Users } from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [{ title: 'Your sites', url: '/dashboard', icon: LayoutGrid }];

const adminNavItems: NavItem[] = [
    { title: 'Overview', url: '/admin', icon: ShieldCheck, exact: true },
    { title: 'Operators', url: '/admin/operators', icon: Building2 },
    { title: 'Plans & add-ons', url: '/admin/catalog', icon: Receipt },
];

export function AppSidebar() {
    const { auth, site } = usePage<SharedData>().props;
    const siteNav: NavItem[] = site
        ? [
              { title: 'Overview', url: `/sites/${site.slug}`, icon: Gauge, exact: true },
              { title: 'Competitions', url: `/sites/${site.slug}/competitions`, icon: Ticket },
              { title: 'Orders', url: `/sites/${site.slug}/orders`, icon: ShoppingBag },
              { title: 'Customers', url: `/sites/${site.slug}/customers`, icon: Users },
              { title: 'Winners', url: `/sites/${site.slug}/winners`, icon: Trophy },
              ...(site.canPublish ? [{ title: 'Payments', url: `/sites/${site.slug}/settings/payments`, icon: CreditCard }] : []),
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
