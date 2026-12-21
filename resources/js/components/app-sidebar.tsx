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
} from '@/components/ui/sidebar';
import { navGroups, type NavContext } from '@/lib/role-navigation';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, LifeBuoy, Plus, Settings, ShieldCheck } from 'lucide-react';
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
                {groups.map((g) => (
                    <SidebarGroup key={g.label} className="px-2 py-1">
                        <SidebarGroupLabel className="text-sidebar-foreground/80 text-[10.5px] font-semibold tracking-[0.07em] uppercase">
                            {g.label}
                        </SidebarGroupLabel>
                        <SidebarMenu>
                            {g.items.map((item) => {
                                const count = nav?.counts?.[item.url] ?? 0;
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
                    </SidebarGroup>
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
