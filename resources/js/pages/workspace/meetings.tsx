import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Video } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { ActionList } from '@/components/workspace/action-list';
import { AddToCalendar } from '@/components/workspace/add-to-calendar';
import { type ActionItem, type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

import { type MeetingRow } from './overview';

interface Props extends WorkspaceFrame {
    upcoming: MeetingRow[];
    past: MeetingRow[];
    slots: string[];
    lengths: number[];
    agenda: ActionItem[];
    ownLink: boolean;
}
const fmt = new Intl.DateTimeFormat('en-ZA', { timeZone: 'Africa/Johannesburg', weekday: 'short', day: 'numeric', month: 'short' });
const time = new Intl.DateTimeFormat('en-ZA', { timeZone: 'Africa/Johannesburg', hour: '2-digit', minute: '2-digit' });

export default function Meetings(props: Props) {
    const { upcoming, past, slots, lengths, agenda, ownLink } = props;
    const { flash } = usePage<SharedData>().props;
    const base = `/teams/${props.team.slug}/workspace`;
    const form = useForm({ starts_at: '', minutes: 45, agenda: '' });
    const byDay = slots.reduce<Record<string, string[]>>((acc, s) => {
        const day = fmt.format(new Date(s));
        (acc[day] ??= []).push(s);
        return acc;
    }, {});

    return (
        <WorkspaceShell frame={props} title="Meetings">
            {flash?.status === 'meeting-booked' && (
                <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                    Booked. Everyone gets a WhatsApp reminder a day and an hour before.
                </p>
            )}
            <section className="space-y-2">
                <h2 className="font-semibold">Upcoming</h2>
                {upcoming.length === 0 && <p className="text-muted-foreground text-sm">No sessions booked.</p>}
                <ul className="divide-y rounded-xl border text-sm">
                    {upcoming.map((m) => (
                        <li key={m.id} className="flex flex-wrap items-center gap-2 p-3">
                            <Link href={`${base}/meetings/${m.id}`} className="flex-1 font-medium hover:underline">
                                {m.label} SAST · {m.minutes} min
                            </Link>
                            <Button asChild size="sm">
                                <a href={m.joinUrl} target="_blank" rel="noopener noreferrer">
                                    <Video className="size-4" /> Join
                                </a>
                            </Button>
                            {m.calendar && <AddToCalendar links={m.calendar} />}
                            {props.role !== 'staff' && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        router.post(
                                            route('mentorship.workspace.meetings.cancel', [props.team.slug, m.id]),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Cancel
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            </section>
            {props.role !== 'staff' && (
                <section className="bg-card space-y-3 rounded-xl border p-4">
                    <h2 className="font-semibold">Book a session with {props.mentor.name}</h2>
                    <p className="text-muted-foreground text-xs">
                        Times are South African time, from the mentor's availability.{' '}
                        {ownLink ? 'The mentor’s own video link is used.' : 'A free Jitsi video link is created for you.'}
                    </p>
                    {slots.length === 0 ? (
                        <p className="text-sm">No free times in the next two weeks. Send your mentor a message.</p>
                    ) : (
                        <div className="space-y-2">
                            {Object.entries(byDay).map(([day, list]) => (
                                <div key={day} className="flex flex-wrap items-center gap-2">
                                    <span className="w-24 text-sm font-medium">{day}</span>
                                    {list.map((s) => (
                                        <button
                                            key={s}
                                            type="button"
                                            onClick={() => form.setData('starts_at', s)}
                                            className={cn(
                                                'min-h-11 rounded-md border px-3 text-sm',
                                                form.data.starts_at === s ? 'border-emerald bg-emerald text-white' : 'bg-background',
                                            )}
                                        >
                                            {time.format(new Date(s))}
                                        </button>
                                    ))}
                                </div>
                            ))}
                        </div>
                    )}
                    <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Length">
                        {lengths.map((l) => (
                            <Button
                                key={l}
                                type="button"
                                size="sm"
                                variant={form.data.minutes === l ? 'default' : 'outline'}
                                onClick={() => form.setData('minutes', l)}
                            >
                                {l} min
                            </Button>
                        ))}
                    </div>
                    <Textarea
                        aria-label="Agenda"
                        rows={2}
                        placeholder="What do you want to cover? (open actions are added automatically)"
                        value={form.data.agenda}
                        onChange={(e) => form.setData('agenda', e.target.value)}
                    />
                    <InputError message={form.errors.starts_at} />
                    <Button
                        disabled={!form.data.starts_at || form.processing}
                        onClick={() =>
                            form.post(route('mentorship.workspace.meetings.book', props.team.slug), {
                                preserveScroll: true,
                                onSuccess: () => form.reset(),
                            })
                        }
                    >
                        Book
                    </Button>
                </section>
            )}
            <ActionList frame={props} actions={agenda} title="Next agenda: open actions" />
            {past.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">Past sessions</h2>
                    <ul className="divide-y rounded-xl border text-sm">
                        {past.map((m) => (
                            <li key={m.id} className="flex items-center gap-2 p-3">
                                <Link href={`${base}/meetings/${m.id}`} className="flex-1 hover:underline">
                                    {m.label}
                                </Link>
                                <Badge variant={m.status === 'completed' ? 'success' : 'neutral'}>{m.status}</Badge>
                                {m.hasLog && <Badge variant="info">Summary</Badge>}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </WorkspaceShell>
    );
}
