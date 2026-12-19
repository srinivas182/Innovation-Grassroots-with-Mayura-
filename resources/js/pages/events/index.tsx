import { Head, Link } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import PublicLayout from '@/layouts/public-layout';

export interface EventCard {
    slug: string;
    title: string;
    kind: string;
    kindLabel: string;
    startsAt: string;
    endsAt: string;
    location: string | null;
    online: boolean;
    organisation: string | null;
    hasRecording: boolean;
    spaces: number | null;
}

function Card({ e }: { e: EventCard }) {
    return (
        <Link href={`/events/${e.slug}`} className="bg-card block space-y-1 rounded-xl border p-4 text-sm hover:shadow-sm">
            <div className="flex flex-wrap gap-1.5">
                <Badge variant="info">{e.kindLabel}</Badge>
                {e.online && <Badge variant="secondary">Online</Badge>}
                {e.hasRecording && <Badge variant="success">Recording</Badge>}
            </div>
            <p className="font-semibold">{e.title}</p>
            <p className="text-muted-foreground">
                {e.startsAt}–{e.endsAt}
                {e.location ? ` · ${e.location}` : ''}
            </p>
            {e.organisation && <p className="text-muted-foreground text-xs">Hosted by {e.organisation}</p>}
            {e.spaces !== null && <p className="text-xs">{e.spaces > 0 ? `${e.spaces} places left` : 'Full: join the waiting list'}</p>}
        </Link>
    );
}

/** S6-D2 Events and demo days. */
export default function Events({ upcoming, past, canManage }: { upcoming: EventCard[]; past: EventCard[]; canManage: boolean }) {
    return (
        <PublicLayout appShell={{ title: 'Events', href: '/events' }}>
            <Head title="Events and demo days" />
            <div className="mx-auto max-w-4xl space-y-8 px-4 py-10">
                <div className="flex flex-wrap items-end gap-3">
                    <div className="flex-1">
                        <h1 className="text-2xl font-semibold">Events and demo days</h1>
                        <p className="text-muted-foreground">Workshops, meet-ups and demo days where checked ventures pitch to investors.</p>
                    </div>
                    {canManage && (
                        <Button asChild>
                            <Link href="/events/create">New event</Link>
                        </Button>
                    )}
                </div>
                {upcoming.length === 0 ? (
                    <EmptyState
                        icon={CalendarDays}
                        title="No upcoming events"
                        description="New events are announced here and in your notifications."
                    />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {upcoming.map((e) => (
                            <Card key={e.slug} e={e} />
                        ))}
                    </div>
                )}
                {past.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="font-semibold">Past events</h2>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {past.map((e) => (
                                <Card key={e.slug} e={e} />
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
