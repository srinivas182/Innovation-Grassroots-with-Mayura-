import { useForm } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';

interface Update {
    id: number;
    weekOf: string;
    wins: string;
    blockers: string | null;
    asks: string | null;
    author: string;
    confirmed: boolean;
    mentorNote: string | null;
}

function Confirm({ slug, id }: { slug: string; id: number }) {
    const form = useForm({ mentor_note: '' });
    return (
        <form
            className="flex flex-wrap gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('mentorship.workspace.updates.confirm', [slug, id]), { preserveScroll: true });
            }}
        >
            <Textarea
                aria-label="Note to the team"
                rows={1}
                className="min-w-48 flex-1"
                placeholder="Note to the team (optional)"
                value={form.data.mentor_note}
                onChange={(e) => form.setData('mentor_note', e.target.value)}
            />
            <Button size="sm" type="submit">
                <CheckCircle2 className="size-4" /> Confirm
            </Button>
        </form>
    );
}

export default function Updates(props: WorkspaceFrame & { updates: Update[]; thisWeek: string; doneThisWeek: boolean }) {
    const form = useForm({ wins: '', blockers: '', asks: '' });

    return (
        <WorkspaceShell frame={props} title="Weekly updates">
            {props.role === 'member' && !props.doneThisWeek && (
                <form
                    className="bg-card space-y-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('mentorship.workspace.updates.store', props.team.slug), {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                        });
                    }}
                >
                    <h2 className="font-semibold">Update for the week of {props.thisWeek}</h2>
                    <p className="text-muted-foreground text-xs">
                        Three short answers. Your mentor confirms it, so progress is checked, not just reported.
                    </p>
                    {(['wins', 'blockers', 'asks'] as const).map((k) => (
                        <div key={k} className="grid gap-1.5">
                            <Label htmlFor={k}>
                                {k === 'wins' ? 'What went well?' : k === 'blockers' ? 'What is in the way?' : 'What help do you need?'}
                            </Label>
                            <Textarea id={k} rows={2} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
                            <InputError message={form.errors[k]} />
                        </div>
                    ))}
                    <Button type="submit" disabled={!form.data.wins || form.processing}>
                        Send update
                    </Button>
                </form>
            )}
            {props.updates.length === 0 && <p className="text-muted-foreground text-sm">No updates yet.</p>}
            <ul className="space-y-3">
                {props.updates.map((u) => (
                    <li key={u.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="flex-1 font-medium">Week of {u.weekOf}</span>
                            <Badge variant={u.confirmed ? 'success' : 'warning'}>{u.confirmed ? 'Confirmed by mentor' : 'Waiting for mentor'}</Badge>
                        </div>
                        <p className="text-muted-foreground text-xs">By {u.author}</p>
                        <p>
                            <span className="font-medium">Went well:</span> {u.wins}
                        </p>
                        {u.blockers && (
                            <p>
                                <span className="font-medium">In the way:</span> {u.blockers}
                            </p>
                        )}
                        {u.asks && (
                            <p>
                                <span className="font-medium">Help needed:</span> {u.asks}
                            </p>
                        )}
                        {u.mentorNote && <p className="bg-muted rounded-md p-2">Mentor: {u.mentorNote}</p>}
                        {props.role === 'mentor' && !u.confirmed && <Confirm slug={props.team.slug} id={u.id} />}
                    </li>
                ))}
            </ul>
        </WorkspaceShell>
    );
}
