import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { EventForm } from '@/components/events/event-form';
import { ReportButton } from '@/components/operations/report-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';

import { type EventCard } from './index';

interface Props {
    event: EventCard & { id: number; description: string; streamUrl: string | null; recordingUrl: string | null; published: boolean };
    ventures: { name: string; slug: string; tagline: string | null }[];
    registration: string | null;
    signedIn: boolean;
    manage: {
        registrations: { id: number; name: string; email: string; status: string; attended: boolean }[];
        listed: { id: number; name: string }[];
        kinds: Record<string, string>;
        raw: {
            title: string;
            kind: string;
            description: string;
            starts_at: string;
            ends_at: string;
            location: string | null;
            online: boolean;
            stream_url: string | null;
            capacity: number | null;
            recording_url: string | null;
        };
    } | null;
}

function Manage({ slug, manage, ventures }: { slug: string; manage: NonNullable<Props['manage']>; ventures: Props['ventures'] }) {
    const [pitching, setPitching] = useState<number[]>(manage.listed.filter((v) => ventures.some((p) => p.name === v.name)).map((v) => v.id));
    const [attended, setAttended] = useState<number[]>(manage.registrations.filter((r) => r.attended).map((r) => r.id));
    const r = manage.raw;

    return (
        <div className="space-y-6">
            <h2 className="text-lg font-semibold">Manage</h2>
            <EventForm
                initial={{
                    title: r.title,
                    kind: r.kind,
                    description: r.description,
                    starts_at: r.starts_at,
                    ends_at: r.ends_at,
                    location: r.location ?? '',
                    online: r.online,
                    stream_url: r.stream_url ?? '',
                    capacity: r.capacity ? String(r.capacity) : '',
                    recording_url: r.recording_url ?? '',
                    organisation_id: '',
                    publish: true,
                }}
                kinds={manage.kinds}
                organisations={[]}
                submitUrl={route('ecosystem.events.update', slug)}
                method="put"
                showRecording
            />
            <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                <h3 className="font-semibold">Pitching ventures (listed ventures only)</h3>
                <div className="grid gap-1 sm:grid-cols-2">
                    {manage.listed.map((v) => (
                        <label key={v.id} className="flex items-center gap-2">
                            <Checkbox
                                checked={pitching.includes(v.id)}
                                onCheckedChange={(c) => setPitching(c === true ? [...pitching, v.id] : pitching.filter((x) => x !== v.id))}
                                aria-label={v.name}
                            />
                            {v.name}
                        </label>
                    ))}
                </div>
                <Button
                    size="sm"
                    onClick={() => router.put(route('ecosystem.events.pitches', slug), { ventures: pitching }, { preserveScroll: true })}
                >
                    Save ventures
                </Button>
            </section>
            <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                <h3 className="font-semibold">Registrations ({manage.registrations.filter((x) => x.status === 'registered').length})</h3>
                {manage.registrations.map((x) => (
                    <label key={x.id} className="flex items-center gap-2">
                        <Checkbox
                            checked={attended.includes(x.id)}
                            disabled={x.status !== 'registered'}
                            onCheckedChange={(c) => setAttended(c === true ? [...attended, x.id] : attended.filter((y) => y !== x.id))}
                            aria-label={`${x.name} attended`}
                        />
                        <span className="flex-1">
                            {x.name} <span className="text-muted-foreground">{x.email}</span>
                        </span>
                        <Badge variant="neutral">{x.status}</Badge>
                    </label>
                ))}
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => router.put(route('ecosystem.events.attendance', slug), { attended }, { preserveScroll: true })}
                >
                    Save attendance
                </Button>
            </section>
        </div>
    );
}

/** S6-D2 One event: registration, stream, pitching ventures and the recording. */
export default function EventShow({ event, ventures, registration, signedIn, manage }: Props) {
    const { flash } = usePage<SharedData>().props;

    return (
        <PublicLayout appShell={{ title: 'Events', href: '/events' }}>
            <Head title={event.title} />
            <div className="mx-auto max-w-3xl space-y-6 px-4 py-10">
                <div className="space-y-2">
                    <div className="flex flex-wrap gap-1.5">
                        <Badge variant="info">{event.kindLabel}</Badge>
                        {!event.published && <Badge variant="warning">Draft</Badge>}
                    </div>
                    <h1 className="text-2xl font-semibold">{event.title}</h1>
                    <p className="text-muted-foreground">
                        {event.startsAt}–{event.endsAt}
                        {event.online ? ' · online' : event.location ? ` · ${event.location}` : ''}
                    </p>
                </div>
                <p className="whitespace-pre-line">{event.description}</p>
                {event.recordingUrl && (
                    <Button asChild>
                        <a href={event.recordingUrl} target="_blank" rel="noopener noreferrer">
                            Watch the recording
                        </a>
                    </Button>
                )}
                {!signedIn ? (
                    <Button asChild variant="outline">
                        <Link href="/login">Sign in to register</Link>
                    </Button>
                ) : registration === 'registered' || registration === 'waitlist' ? (
                    <div className="space-y-2 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <p>
                            {registration === 'registered'
                                ? 'You are registered. We remind you a day and an hour before.'
                                : 'You are on the waiting list.'}
                        </p>
                        {event.streamUrl && (
                            <a className="underline" href={event.streamUrl} target="_blank" rel="noopener noreferrer">
                                Stream link
                            </a>
                        )}
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => router.delete(route('ecosystem.events.cancel', event.slug), { preserveScroll: true })}
                        >
                            Cancel my place
                        </Button>
                    </div>
                ) : (
                    <Button onClick={() => router.post(route('ecosystem.events.register', event.slug), {}, { preserveScroll: true })}>
                        {event.spaces === 0 ? 'Join the waiting list' : 'Register'}
                    </Button>
                )}
                {signedIn && !manage && <ReportButton type="event" id={event.id} label="Report this event" />}
                {flash?.status === 'event-waitlist' && <p className="text-sm">The event is full, so you are on the waiting list.</p>}
                {ventures.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Pitching</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {ventures.map((v) => (
                                <li key={v.slug} className="p-3">
                                    <p className="font-medium">{v.name}</p>
                                    {v.tagline && <p className="text-muted-foreground">{v.tagline}</p>}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                {manage && <Manage slug={event.slug} manage={manage} ventures={ventures} />}
            </div>
        </PublicLayout>
    );
}
