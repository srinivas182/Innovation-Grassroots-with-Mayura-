import { router, useForm, usePage } from '@inertiajs/react';
import { Sparkles, Video } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Textarea } from '@/components/ui/textarea';
import { ActionList } from '@/components/workspace/action-list';
import { AddToCalendar } from '@/components/workspace/add-to-calendar';
import { type ActionItem, type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';
import { type SharedData } from '@/types';

import { type MeetingRow } from './overview';

interface Props extends WorkspaceFrame {
    meeting: MeetingRow;
    log: { notes: string | null; summary: string | null };
    agenda: ActionItem[];
    actions: ActionItem[];
    draft: { id: number; output: string } | null;
}

function Draft({ slug, meetingId, draft }: { slug: string; meetingId: number; draft: { id: number; output: string } }) {
    const form = useForm({ decision: 'accept', text: draft.output });
    const send = (decision: string) => {
        form.transform((d) => ({ ...d, decision }));
        form.post(route('mentorship.workspace.session.decide', [slug, meetingId, draft.id]), { preserveScroll: true });
    };
    return (
        <div className="space-y-2 rounded-xl border border-violet-300 bg-violet-50 p-4 text-violet-950 dark:bg-violet-950/40 dark:text-violet-300">
            <p className="flex items-center gap-2 text-sm font-medium">
                <Sparkles className="size-4" /> AI draft: check and edit before the team sees it
            </p>
            <Textarea aria-label="Draft summary" rows={8} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} />
            <div className="flex gap-2">
                <Button size="sm" onClick={() => send('accept')}>
                    Use this summary
                </Button>
                <Button size="sm" variant="outline" onClick={() => send('discard')}>
                    Discard
                </Button>
            </div>
        </div>
    );
}

export default function Session(props: Props) {
    const { meeting, log, agenda, actions, draft } = props;
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const isMentor = props.role === 'mentor';
    const form = useForm({ notes: log.notes ?? '', summary: log.summary ?? '', completed: meeting.status === 'completed' });

    return (
        <WorkspaceShell frame={props} title="Session">
            <section className="bg-card flex flex-wrap items-center gap-2 rounded-xl border p-4">
                <div className="flex-1">
                    <p className="font-semibold">
                        {meeting.label} SAST · {meeting.minutes} min
                    </p>
                    {meeting.agenda && <p className="text-muted-foreground text-sm">Agenda: {meeting.agenda}</p>}
                </div>
                <Badge variant={meeting.status === 'completed' ? 'success' : meeting.status === 'cancelled' ? 'neutral' : 'info'}>
                    {meeting.status}
                </Badge>
                {meeting.status === 'scheduled' && (
                    <Button asChild size="sm">
                        <a href={meeting.joinUrl} target="_blank" rel="noopener noreferrer">
                            <Video className="size-4" /> Join
                        </a>
                    </Button>
                )}
                {meeting.calendar && <AddToCalendar links={meeting.calendar} />}
            </section>
            <ActionList frame={props} actions={agenda} title="Agenda: open actions from earlier sessions" />
            {isMentor ? (
                <section className="space-y-3">
                    <h2 className="font-semibold">Session log</h2>
                    {flash?.status === 'log-saved' && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                    <Textarea
                        aria-label="Notes"
                        rows={6}
                        placeholder="Your notes (only you see these)"
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                    />
                    <InputError message={errors.notes} />
                    {draft ? (
                        <Draft slug={props.team.slug} meetingId={meeting.id} draft={draft} />
                    ) : (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(route('mentorship.workspace.session.draft', [props.team.slug, meeting.id]), {}, { preserveScroll: true })
                            }
                        >
                            <Sparkles className="size-4" /> Draft a summary from my saved notes
                        </Button>
                    )}
                    <Textarea
                        aria-label="Summary"
                        rows={5}
                        placeholder="Summary the team will read"
                        value={form.data.summary}
                        onChange={(e) => form.setData('summary', e.target.value)}
                    />
                    <label className="flex min-h-11 items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.completed}
                            onCheckedChange={(v) => form.setData('completed', v === true)}
                            aria-label="Session took place"
                        />
                        The session took place
                    </label>
                    <Button
                        onClick={() => form.put(route('mentorship.workspace.session.save', [props.team.slug, meeting.id]), { preserveScroll: true })}
                        disabled={form.processing}
                    >
                        Save log
                    </Button>
                </section>
            ) : (
                <section className="bg-card space-y-2 rounded-xl border p-4">
                    <h2 className="font-semibold">Summary</h2>
                    <p className="text-sm whitespace-pre-line">{log.summary ?? 'Your mentor has not written the summary yet.'}</p>
                </section>
            )}
            <ActionList frame={props} actions={actions} meetingId={meeting.id} title="Actions from this session" />
        </WorkspaceShell>
    );
}
