import { Head, Link, router } from '@inertiajs/react';
import { Bell, Settings2 } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };
interface Item {
    id: number;
    category: string;
    title: string;
    body: string | null;
    actionUrl: string | null;
    actionLabel: string | null;
    urgent: boolean;
    read: boolean;
    time: string;
}
interface Props {
    groups: { label: string; items: Item[] }[];
    filters: { category: string; unread: boolean };
    categories: Option[];
    unreadCount: number;
}

export default function Notifications({ groups, filters, categories, unreadCount }: Props) {
    const opts = { preserveScroll: true, preserveState: true };
    const apply = (next: Partial<Props['filters']>) => {
        const f = { ...filters, ...next };
        router.get(
            '/notifications',
            { ...(f.category ? { category: f.category } : {}), ...(f.unread ? { unread: 1 } : {}) },
            { ...opts, replace: true },
        );
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Notifications', href: '/notifications' }]}>
            <Head title="Notifications" />
            <div className="mx-auto w-full max-w-3xl space-y-5 p-4 md:p-6">
                <PageHeader
                    title="Notifications"
                    description={unreadCount > 0 ? `${unreadCount} unread` : 'You are all caught up.'}
                    actions={
                        <div className="flex gap-2">
                            {unreadCount > 0 && (
                                <Button variant="outline" size="sm" onClick={() => router.post(route('platform.notifications.read-all'), {}, opts)}>
                                    Mark all read
                                </Button>
                            )}
                            <Button asChild variant="ghost" size="icon" aria-label="Notification settings">
                                <Link href="/settings/notifications">
                                    <Settings2 className="size-5" />
                                </Link>
                            </Button>
                        </div>
                    }
                />
                <div className="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Filter by category">
                    {[{ value: '', label: 'All' }, ...categories].map((c) => (
                        <button
                            key={c.value || 'all'}
                            type="button"
                            aria-pressed={filters.category === c.value}
                            onClick={() => apply({ category: c.value })}
                            className={cn(
                                'min-h-11 rounded-full border px-4 text-sm whitespace-nowrap',
                                filters.category === c.value ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted',
                            )}
                        >
                            {c.label}
                        </button>
                    ))}
                    <label className="flex min-h-11 shrink-0 items-center gap-2 px-2 text-sm">
                        <Checkbox checked={filters.unread} onCheckedChange={(v) => apply({ unread: v === true })} aria-label="Unread only" />
                        Unread only
                    </label>
                </div>
                {groups.length === 0 ? (
                    <EmptyState
                        icon={Bell}
                        title="Nothing here"
                        description="Alerts about applications, mentoring, messages and funding will appear here."
                    />
                ) : (
                    groups.map((g) => (
                        <section key={g.label} aria-label={g.label} className="space-y-2">
                            <h2 className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">{g.label}</h2>
                            <ul className="divide-y rounded-xl border">
                                {g.items.map((n) => (
                                    <li key={n.id} className={cn('flex gap-3 p-4', !n.read && 'bg-primary/5')}>
                                        <span
                                            className={cn('mt-1.5 size-2 shrink-0 rounded-full', n.read ? 'bg-transparent' : 'bg-primary')}
                                            aria-hidden
                                        />
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className={cn('text-sm', !n.read && 'font-semibold')}>{n.title}</p>
                                                {n.urgent && <Badge variant="danger">Urgent</Badge>}
                                            </div>
                                            {n.body && <p className="text-muted-foreground text-sm">{n.body}</p>}
                                            <p className="text-muted-foreground text-xs">
                                                {n.time} · {n.category}
                                            </p>
                                        </div>
                                        {n.actionUrl ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => router.post(route('platform.notifications.read', n.id), { open: true })}
                                            >
                                                {n.actionLabel ?? 'Open'}
                                            </Button>
                                        ) : (
                                            !n.read && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => router.post(route('platform.notifications.read', n.id), {}, opts)}
                                                >
                                                    Mark read
                                                </Button>
                                            )
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
