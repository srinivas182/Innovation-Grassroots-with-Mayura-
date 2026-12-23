import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Video } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { AddToCalendar, type CalendarLinksData } from '@/components/workspace/add-to-calendar';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Row = {
    id: number;
    team: string;
    teamSlug: string;
    status: string;
    minutes: number;
    joinUrl: string;
    label: string;
    agenda: string | null;
    calendar: CalendarLinksData | null;
};

export default function MentorSessions({ upcoming, recent, meetingLink }: { upcoming: Row[]; recent: Row[]; meetingLink: string | null }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ meeting_link: meetingLink ?? '' });
    const row = (m: Row) => (
        <li key={m.id} className="flex flex-wrap items-center gap-2 p-3 text-sm">
            <Link href={`/teams/${m.teamSlug}/workspace/meetings/${m.id}`} className="flex-1 hover:underline">
                <span className="font-medium">{m.label}</span> · {m.team} · {m.minutes} min
            </Link>
            {m.calendar && <AddToCalendar links={m.calendar} />}
            {m.status === 'scheduled' ? (
                <Button asChild size="sm">
                    <a href={m.joinUrl} target="_blank" rel="noopener noreferrer">
                        <Video className="size-4" /> Join
                    </a>
                </Button>
            ) : (
                <Badge variant={m.status === 'completed' ? 'success' : 'neutral'}>{m.status}</Badge>
            )}
        </li>
    );

    return (
        <AppLayout breadcrumbs={[{ title: 'Sessions', href: '/mentor/sessions' }]}>
            <Head title="Sessions" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Mentoring"
                    title="Your sessions"
                    description="Times in South African time. Teams book from the availability on your profile."
                />
                <section className="space-y-2">
                    <h2 className="font-semibold">Upcoming</h2>
                    {upcoming.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Nothing booked.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border">{upcoming.map(row)}</ul>
                    )}
                </section>
                {recent.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Last 30 days</h2>
                        <ul className="divide-y rounded-xl border">{recent.map(row)}</ul>
                    </section>
                )}
                <form
                    className="bg-card space-y-2 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(route('mentorship.mentor.meeting-link'), { preserveScroll: true });
                    }}
                >
                    <h2 className="font-semibold">Your video link</h2>
                    <p className="text-muted-foreground text-xs">
                        Paste your Google Meet, Zoom or Teams link to use it for every session. Leave it empty and we create a free Jitsi link each
                        time.
                    </p>
                    <Input
                        aria-label="Meeting link"
                        type="url"
                        placeholder="https://meet.google.com/..."
                        value={form.data.meeting_link}
                        onChange={(e) => form.setData('meeting_link', e.target.value)}
                    />
                    <InputError message={form.errors.meeting_link} />
                    {flash?.status === 'link-saved' && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                    <Button type="submit" variant="outline">
                        Save link
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
