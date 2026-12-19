import { Breadcrumbs } from '@/components/breadcrumbs';
import { CommandSearch } from '@/components/command-search';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bell, MessageSquare } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { unread: shared } = usePage<SharedData>().props;
    const unread = shared?.notifications ?? 0;

    return (
        <header className="border-sidebar-border/50 flex h-16 shrink-0 items-center gap-2 border-b px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex min-w-0 flex-1 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex flex-1 justify-end md:mr-2">
                <CommandSearch />
            </div>
            <Link href="/messages" aria-label="Messages" className="hover:bg-muted inline-flex size-11 items-center justify-center rounded-md">
                <MessageSquare className="size-5" />
            </Link>
            <Link
                href="/notifications"
                aria-label={unread > 0 ? `Notifications, ${unread} unread` : 'Notifications'}
                className="hover:bg-muted relative inline-flex size-11 items-center justify-center rounded-md"
            >
                <Bell className="size-5" />
                {unread > 0 && (
                    <span className="bg-amber text-navy absolute top-1.5 right-1.5 min-w-5 rounded-full px-1 text-center text-[11px] leading-5 font-semibold">
                        {unread > 99 ? '99+' : unread}
                    </span>
                )}
            </Link>
        </header>
    );
}
