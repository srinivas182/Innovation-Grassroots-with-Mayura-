import { NavUser } from '@/components/nav-user';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { navGroups, type NavContext, type NavGroup } from '@/lib/role-navigation';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Check, ChevronRight, ChevronsUpDown, LifeBuoy, Plus, Settings, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import AppLogo from './app-logo';

/** S21.1 The sidebar: a role switcher, then the menu for the role being viewed, grouped, with counters. */
export function AppSidebar() {
    const { nav, modules, trustBlocked } = usePage<
        SharedData & { modules: Record<string, boolean>; nav: NavContext | null; trustBlocked?: boolean }
    >().props;
    const page = usePage();
    // S26 Part B Until HQ verifies the member, only the check, Help and Settings are open, so only they are listed.
    const groups = trustBlocked
        ? [
              {
                  label: 'Get verified',
                  items: [
                      { title: 'Verified member', url: '/trust-check', icon: ShieldCheck },
                      { title: 'Help', url: '/support', icon: LifeBuoy },
                      { title: 'Settings', url: '/settings/profile', icon: Settings },
                  ],
              },
          ]
        : navGroups(nav, modules);
    const url = page.url.split('?')[0];
    // The most specific matching item is the active one, so "Overview" and "/investor" do not both light up.
    const all = groups.flatMap((g) => g.items.map((i) => i.url));
    const active = all.filter((u) => url === u || url.startsWith(u + '/')).sort((a, b) => b.length - a.length)[0];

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
                    {nav && <RoleSwitcher nav={nav} />}
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-0">
                {groups.map((g, gi) => (
                    <MenuGroup key={g.label} group={g} first={gi === 0} active={active} counts={nav?.counts ?? {}} role={nav?.role ?? 'member'} />
                ))}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

function RoleSwitcher({ nav }: { nav: NavContext }) {
    const many = nav.roles.length > 1;
    const choose = (role: string) => {
        if (role === nav.role) return;
        router.patch('/settings/roles', { active_role: role }, { preserveScroll: true, onSuccess: () => router.visit('/dashboard') });
    };

    return (
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <SidebarMenuButton size="lg" className="border-sidebar-border bg-sidebar-accent/60 hover:bg-sidebar-accent mt-1 border">
                        <div className="bg-sidebar-primary text-sidebar-primary-foreground grid size-8 shrink-0 place-items-center rounded-lg text-xs font-bold">
                            {nav.roleLabel
                                .split(/[\s/]+/)
                                .map((w) => w[0])
                                .join('')
                                .slice(0, 2)}
                        </div>
                        <div className="grid flex-1 text-left leading-tight">
                            <span className="text-sidebar-foreground/80 text-[11px]">Viewing as</span>
                            <span className="line-clamp-2 text-[13px] font-semibold">{nav.roleLabel}</span>
                        </div>
                        <ChevronsUpDown className="ml-auto size-4 opacity-60" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent className="w-(--radix-dropdown-menu-trigger-width) min-w-60 rounded-lg" align="start">
                    <DropdownMenuLabel className="text-muted-foreground text-xs">{many ? 'Switch role' : 'Your role'}</DropdownMenuLabel>
                    {nav.roles.map((r) => (
                        <DropdownMenuItem key={r.value} onSelect={() => choose(r.value)} className="gap-2">
                            <span className="flex-1">{r.label}</span>
                            {r.value === nav.role && <Check className="text-primary size-4" />}
                        </DropdownMenuItem>
                    ))}
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild>
                        <Link href="/settings/roles" className="gap-2">
                            <Plus className="size-4" /> Add a role
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    );
}

/** S67 Which groups a person has opened or closed, per role, kept in this browser. */
const OPEN_KEY = 'ge-menu-open';
function readOpen(role: string): Record<string, boolean> {
    try {
        return (JSON.parse(window.localStorage.getItem(OPEN_KEY) ?? '{}') as Record<string, Record<string, boolean>>)[role] ?? {};
    } catch {
        return {};
    }
}
function saveOpen(role: string, label: string, open: boolean) {
    try {
        const all = JSON.parse(window.localStorage.getItem(OPEN_KEY) ?? '{}') as Record<string, Record<string, boolean>>;
        all[role] = { ...(all[role] ?? {}), [label]: open };
        window.localStorage.setItem(OPEN_KEY, JSON.stringify(all));
    } catch {
        // Private browsing: the group simply opens again next time.
    }
}

/**
 * S67 A menu group that folds away. Main stays open; the group holding the current page always opens; the others
 * remember what the person chose (by default the role's own groups are open and Explore / Platform pages are folded).
 * A folded group shows how many items it holds and the sum of its counters, so nothing waiting is hidden.
 */
function MenuGroup({
    group,
    first,
    active,
    counts,
    role,
}: {
    group: NavGroup;
    first: boolean;
    active: string | undefined;
    counts: Record<string, number>;
    role: string;
}) {
    const { state, isMobile } = useSidebar();
    const holdsActive = group.items.some((i) => i.url === active);
    const foldedByDefault = ['Explore', 'Platform pages', 'Account', 'Content', 'Platform'].includes(group.label);
    const [chosen, setChosen] = useState<boolean | undefined>(() => (typeof window === 'undefined' ? undefined : readOpen(role)[group.label]));
    const iconsOnly = state === 'collapsed' && !isMobile;
    const open = first || iconsOnly || holdsActive || (chosen ?? !foldedByDefault);
    const waiting = group.items.reduce((n, i) => n + (counts[i.url] ?? 0), 0);
    const id = `menu-${group.label.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`;

    const toggle = () => {
        const next = !open;
        setChosen(next);
        saveOpen(role, group.label, next);
    };

    return (
        <SidebarGroup className="px-2 py-1">
            {first || iconsOnly ? (
                <SidebarGroupLabel className="text-sidebar-foreground/80 text-[10.5px] font-semibold tracking-[0.07em] uppercase">
                    {group.label}
                </SidebarGroupLabel>
            ) : (
                <button
                    type="button"
                    onClick={toggle}
                    aria-expanded={open}
                    aria-controls={id}
                    disabled={holdsActive}
                    title={holdsActive ? 'This group holds the page you are on' : open ? 'Fold this group' : 'Open this group'}
                    className="text-sidebar-foreground/80 hover:bg-sidebar-accent hover:text-sidebar-foreground focus-visible:ring-sidebar-ring flex h-8 w-full items-center gap-1.5 rounded-md px-2 text-[10.5px] font-semibold tracking-[0.07em] uppercase outline-none focus-visible:ring-2 disabled:cursor-default disabled:hover:bg-transparent"
                >
                    <ChevronRight aria-hidden className={`size-3.5 shrink-0 transition-transform ${open ? 'rotate-90' : ''}`} />
                    <span className="flex-1 truncate text-left">{group.label}</span>
                    {!open && (
                        <span className="text-sidebar-foreground/60 text-[10.5px] font-medium tracking-normal normal-case">{group.items.length}</span>
                    )}
                    {!open && waiting > 0 && (
                        <span className="rounded-full bg-[#c2413b] px-1.5 text-[10.5px] font-medium tracking-normal text-white normal-case">
                            {waiting > 99 ? '99+' : waiting}
                        </span>
                    )}
                </button>
            )}
            {open && (
                <SidebarMenu id={id}>
                    {group.items.map((item) => {
                        const count = counts[item.url] ?? 0;
                        return (
                            <SidebarMenuItem key={item.url}>
                                <SidebarMenuButton asChild isActive={item.url === active} tooltip={item.title}>
                                    <Link href={item.url} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                                {count > 0 && (
                                    <SidebarMenuBadge className="rounded-full bg-[#c2413b] px-1.5 text-[10.5px] text-white">
                                        {count > 99 ? '99+' : count}
                                    </SidebarMenuBadge>
                                )}
                            </SidebarMenuItem>
                        );
                    })}
                </SidebarMenu>
            )}
        </SidebarGroup>
    );
}
