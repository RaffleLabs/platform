import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    Check,
    ChevronsUpDown,
    CircleHelp,
    ExternalLink,
    LogOut,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
    Search,
    Settings,
    X,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { CommandPalette } from './command-palette';
import { initials, isActive, sectionsFor, type NavLink } from './nav';

const COLLAPSE_KEY = 'rl-nav-collapsed';

export function Shell({ children, breadcrumbs = [] }: { children: ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    const page = usePage<SharedData>();
    const [collapsed, setCollapsed] = useState(() => typeof window !== 'undefined' && localStorage.getItem(COLLAPSE_KEY) === '1');
    const [mobileOpen, setMobileOpen] = useState(false);
    const [paletteOpen, setPaletteOpen] = useState(false);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setPaletteOpen((o) => !o);
            }
        };
        window.addEventListener('keydown', onKey);
        const off = router.on('navigate', () => setMobileOpen(false));

        return () => {
            window.removeEventListener('keydown', onKey);
            off();
        };
    }, []);

    const toggle = () => {
        setCollapsed((c) => {
            localStorage.setItem(COLLAPSE_KEY, c ? '0' : '1');

            return !c;
        });
    };

    return (
        <div className="bg-background text-foreground flex min-h-svh">
            {/* Desktop sidebar */}
            <aside
                aria-label="Sidebar"
                className={cn(
                    'bg-sidebar border-sidebar-border sticky top-0 hidden h-svh flex-none border-r transition-[width] duration-300 ease-[cubic-bezier(.2,.7,.2,1)] lg:block',
                    collapsed ? 'w-[68px]' : 'w-[236px]',
                )}
            >
                <Sidebar collapsed={collapsed} onToggle={toggle} onSearch={() => setPaletteOpen(true)} />
            </aside>

            {/* Mobile drawer */}
            <div
                className={cn(
                    'fixed inset-0 z-40 bg-black/60 backdrop-blur-sm transition-opacity lg:hidden',
                    mobileOpen ? 'opacity-100' : 'pointer-events-none opacity-0',
                )}
                onClick={() => setMobileOpen(false)}
                aria-hidden="true"
            />
            <aside
                className={cn(
                    'bg-sidebar border-sidebar-border fixed inset-y-0 left-0 z-50 w-[260px] border-r transition-transform duration-300 ease-[cubic-bezier(.2,.7,.2,1)] lg:hidden',
                    mobileOpen ? 'translate-x-0' : '-translate-x-full',
                )}
                aria-label="Menu"
            >
                <Sidebar collapsed={false} onToggle={() => setMobileOpen(false)} onSearch={() => setPaletteOpen(true)} mobile />
            </aside>

            <div className="flex min-w-0 flex-1 flex-col">
                <TopBar breadcrumbs={breadcrumbs} onMenu={() => setMobileOpen(true)} />
                <main key={page.url.split('?')[0]} className="rise min-w-0 flex-1">
                    {children}
                </main>
            </div>

            <CommandPalette open={paletteOpen} onOpenChange={setPaletteOpen} />
        </div>
    );
}

function Sidebar({
    collapsed,
    onToggle,
    onSearch,
    mobile = false,
}: {
    collapsed: boolean;
    onToggle: () => void;
    onSearch: () => void;
    mobile?: boolean;
}) {
    const props = usePage<SharedData>().props;
    const path = usePage().url.split('?')[0];
    const sections = sectionsFor(props);

    return (
        <nav aria-label="Main" className="flex h-full flex-col px-2.5 py-3.5">
            <div className={cn('flex items-center pb-3.5', collapsed ? 'flex-col gap-3' : 'justify-between px-1.5')}>
                <Link href={props.site ? `/sites/${props.site.slug}` : '/dashboard'} className="flex items-center" aria-label="RaffleLabs home">
                    {collapsed ? (
                        <span className="bg-primary text-primary-foreground grid size-8 place-items-center rounded-[9px] text-[13px] font-extrabold">
                            R
                        </span>
                    ) : (
                        <img src="/images/rafflelabs-logo-white.svg" alt="RaffleLabs" className="h-4 w-auto dark:block" />
                    )}
                </Link>
                <button
                    type="button"
                    onClick={onToggle}
                    className="btn btn-ghost btn-sm"
                    aria-label={mobile ? 'Close menu' : collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                >
                    {mobile ? (
                        <X className="size-[15px]" />
                    ) : collapsed ? (
                        <PanelLeftOpen className="size-[15px]" />
                    ) : (
                        <PanelLeftClose className="size-[15px]" />
                    )}
                </button>
            </div>

            {props.site && <SiteSwitcher collapsed={collapsed} />}

            <button
                type="button"
                onClick={onSearch}
                className={cn(
                    'text-subtle hover:text-foreground border-border bg-sunken hover:border-foreground/10 mb-1.5 flex h-[34px] items-center gap-2 rounded-[9px] border px-2.5 text-[13px] font-medium transition-colors',
                    collapsed && 'justify-center px-0',
                )}
                aria-label="Search"
            >
                <Search className="size-[15px] flex-none" />
                {!collapsed && (
                    <>
                        <span className="flex-1 text-left">Search</span>
                        <kbd className="kbd" aria-hidden="true">
                            ⌘K
                        </kbd>
                    </>
                )}
            </button>

            <div className="-mx-1 flex-1 overflow-y-auto px-1">
                {sections.map((section, i) => (
                    <div key={section.label ?? i} className={cn(i > 0 && 'mt-5')}>
                        {section.label &&
                            (collapsed ? (
                                <div className="mx-auto mb-2 h-px w-6 bg-white/[.08]" />
                            ) : (
                                <div className="text-subtle px-2.5 pb-1.5 text-xs font-medium">{section.label}</div>
                            ))}
                        <div className="flex flex-col gap-0.5">
                            {section.links.map((link) => (
                                <NavItem key={link.url} link={link} active={isActive(link, path)} collapsed={collapsed} />
                            ))}
                        </div>
                    </div>
                ))}
                {props.site && (
                    <div className="mt-5 flex flex-col gap-0.5">
                        <a
                            href={props.site.url}
                            target="_blank"
                            rel="noreferrer"
                            className={cn('nav-link', collapsed && 'justify-center px-0')}
                            title={collapsed ? 'View site' : undefined}
                        >
                            <ExternalLink className="nav-icon" />
                            {!collapsed && <span>View site</span>}
                        </a>
                    </div>
                )}
            </div>

            <UserFooter collapsed={collapsed} />
        </nav>
    );
}

function NavItem({ link, active, collapsed }: { link: NavLink; active: boolean; collapsed: boolean }) {
    const Icon = link.icon;

    return (
        <Link
            href={link.url}
            prefetch
            className={cn('nav-link group relative', active && 'nav-link-active', collapsed && 'justify-center px-0')}
            aria-current={active ? 'page' : undefined}
            title={collapsed ? link.title : undefined}
        >
            <Icon className="nav-icon" />
            {!collapsed && <span className="flex-1 truncate">{link.title}</span>}
            {link.badge ? (
                collapsed ? (
                    <span className="bg-warning absolute top-1.5 right-2.5 size-1.5 rounded-full" aria-label={`${link.badge} waiting`} />
                ) : (
                    <span className="grid h-[18px] min-w-[18px] place-items-center rounded-full bg-[rgba(251,191,36,.12)] px-1 text-[11px] font-semibold text-[#fbbf24]">
                        {link.badge}
                    </span>
                )
            ) : null}
        </Link>
    );
}

function SiteSwitcher({ collapsed }: { collapsed: boolean }) {
    const { site, sites, auth } = usePage<SharedData>().props;
    if (!site) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className={cn(
                        'border-foreground/10 bg-popover hover:bg-hover mb-2 flex h-11 items-center gap-2.5 rounded-[9px] border px-2 text-left shadow-[inset_0_1px_0_rgba(255,255,255,.04)] transition-colors',
                        collapsed && 'justify-center px-0',
                    )}
                    aria-label={collapsed ? `${site.name}: switch site` : undefined}
                >
                    <span
                        className="grid size-[26px] flex-none place-items-center rounded-[7px] text-xs font-extrabold text-[#0b0d10]"
                        style={{ background: site.colour }}
                    >
                        {site.name[0]?.toUpperCase()}
                    </span>
                    {!collapsed && (
                        <>
                            <span className="min-w-0 flex-1 leading-[15px]">
                                <b className="block truncate text-[13px] font-semibold">{site.name}</b>
                                <span className="text-subtle block truncate text-[11px]">
                                    {site.plan ? `${site.plan} plan` : statusLabel(site.status)}
                                </span>
                                <span className="sr-only">(switch site)</span>
                            </span>
                            <ChevronsUpDown className="text-subtle size-3.5 flex-none" />
                        </>
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-60">
                <DropdownMenuLabel className="text-subtle text-xs font-medium">Your sites</DropdownMenuLabel>
                {sites.map((s) => (
                    <DropdownMenuItem key={s.id} asChild>
                        <Link href={`/sites/${s.slug}`} className="flex items-center gap-2">
                            <span className="flex-1 truncate">{s.name}</span>
                            {s.id === site.id && <Check className="text-primary size-4" />}
                        </Link>
                    </DropdownMenuItem>
                ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href="/dashboard">All sites</Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a href="/get-started" className="flex items-center gap-2">
                        <Plus className="size-4" />
                        New site
                    </a>
                </DropdownMenuItem>
                {auth.isPlatformAdmin && (
                    <DropdownMenuItem asChild>
                        <Link href="/admin/operators">Every operator</Link>
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function statusLabel(status: string): string {
    return { live: 'Live', onboarding: 'Setting up', suspended: 'Paused', closed: 'Closed' }[status] ?? status;
}

function UserFooter({ collapsed }: { collapsed: boolean }) {
    const { auth, site } = usePage<SharedData>().props;
    const role = site?.role
        ? { owner: 'Owner', admin: 'Admin', staff: 'Staff', rafflelabs: 'RaffleLabs' }[site.role]
        : auth.isPlatformAdmin
          ? 'RaffleLabs'
          : 'Account';

    return (
        <div className={cn('border-border mt-2 flex items-center gap-2.5 border-t px-1.5 pt-3', collapsed && 'flex-col px-0')}>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className={cn(
                            'hover:bg-foreground/[.04] flex min-w-0 flex-1 items-center gap-2.5 rounded-lg p-1 text-left transition-colors',
                            collapsed && 'justify-center',
                        )}
                    >
                        <span className="bg-primary text-primary-foreground grid size-7 flex-none place-items-center rounded-full text-[10px] font-bold">
                            {initials(auth.user.name)}
                        </span>
                        {!collapsed && (
                            <span className="min-w-0 flex-1 leading-4">
                                <b className="block truncate text-[13px] font-semibold">{auth.user.name}</b>
                                <span className="text-subtle block text-[11px]">{role}</span>
                            </span>
                        )}
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" side="top" className="w-56">
                    <DropdownMenuLabel className="font-normal">
                        <b className="block text-[13px] font-semibold">{auth.user.name}</b>
                        <span className="text-subtle text-xs">{auth.user.email}</span>
                    </DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild>
                        <Link href="/settings/profile" className="flex items-center gap-2">
                            <Settings className="size-4" />
                            Your account
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem asChild>
                        <Link href="/logout" method="post" as="button" className="flex w-full items-center gap-2">
                            <LogOut className="size-4" />
                            Log out
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            {!collapsed && (
                <Link href="/settings/profile" className="btn btn-ghost btn-sm" aria-label="Account settings">
                    <Settings className="size-[15px]" />
                </Link>
            )}
        </div>
    );
}

function TopBar({ breadcrumbs, onMenu }: { breadcrumbs: BreadcrumbItem[]; onMenu: () => void }) {
    const { site } = usePage<SharedData>().props;
    const crumbs = site && breadcrumbs[0]?.title !== site.name ? [{ title: site.name, href: `/sites/${site.slug}` }, ...breadcrumbs] : breadcrumbs;

    return (
        <header className="bg-background/80 border-border sticky top-0 z-30 flex h-[52px] flex-none items-center gap-3 border-b px-4 backdrop-blur-xl md:px-7">
            <button type="button" onClick={onMenu} className="btn btn-ghost btn-sm -ml-1 lg:hidden" aria-label="Open menu">
                <Menu className="size-[17px]" />
            </button>
            <nav aria-label="Breadcrumb" className="min-w-0 flex-1">
                <ol className="flex min-w-0 items-center gap-2 text-[13px]">
                    {crumbs.map((c, i) => {
                        const last = i === crumbs.length - 1;

                        return (
                            <li key={i} className={cn('flex min-w-0 items-center gap-2', !last && 'hidden sm:flex')}>
                                {last ? (
                                    <span className="truncate font-medium" aria-current="page">
                                        {c.title}
                                    </span>
                                ) : (
                                    <>
                                        <Link href={c.href} className="text-muted-foreground hover:text-foreground truncate transition-colors">
                                            {c.title}
                                        </Link>
                                        <span className="text-subtle">/</span>
                                    </>
                                )}
                            </li>
                        );
                    })}
                </ol>
            </nav>
            <a href="mailto:info@rafflelabs.co.uk" className="btn btn-ghost btn-sm" aria-label="Help">
                <CircleHelp className="size-[15px]" />
            </a>
            <button type="button" className="btn btn-ghost btn-sm" aria-label="Notifications">
                <Bell className="size-[15px]" />
            </button>
        </header>
    );
}
