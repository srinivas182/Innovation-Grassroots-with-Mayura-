import { router, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';

import { DateInput } from '@/components/ui/date-input';
import { type ActionItem, type WorkspaceFrame } from './workspace-shell';

const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';

/** Open actions: they carry into every next agenda until someone ticks them off. */
export function ActionList({
    frame,
    actions,
    meetingId,
    title = 'Open actions',
}: {
    frame: WorkspaceFrame;
    actions: ActionItem[];
    meetingId?: number;
    title?: string;
}) {
    const canEdit = frame.role !== 'staff';
    const form = useForm({ title: '', owner_id: '', due_on: '', meeting_id: meetingId ? String(meetingId) : '' });
    const people = [...frame.members, { id: frame.mentor.id, name: `${frame.mentor.name} (mentor)` }];

    return (
        <section className="space-y-2">
            <h2 className="font-semibold">{title}</h2>
            {actions.length === 0 && <p className="text-muted-foreground text-sm">No open actions.</p>}
            <ul className="divide-y rounded-xl border text-sm">
                {actions.map((a) => (
                    <li key={a.id} className="flex flex-wrap items-center gap-2 p-3">
                        <Checkbox
                            checked={a.done}
                            disabled={!canEdit}
                            aria-label={`Done: ${a.title}`}
                            onCheckedChange={() =>
                                router.patch(route('mentorship.workspace.actions.toggle', [frame.team.slug, a.id]), {}, { preserveScroll: true })
                            }
                        />
                        <span className={a.done ? 'text-muted-foreground flex-1 line-through' : 'flex-1'}>{a.title}</span>
                        {a.owner && <span className="text-muted-foreground text-xs">{a.owner}</span>}
                        {a.dueOn && <Badge variant={a.overdue ? 'danger' : 'neutral'}>{a.overdue ? `Overdue ${a.dueOn}` : `Due ${a.dueOn}`}</Badge>}
                    </li>
                ))}
            </ul>
            {canEdit && (
                <form
                    className="flex flex-wrap gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('mentorship.workspace.actions.store', frame.team.slug), {
                            preserveScroll: true,
                            onSuccess: () => form.reset('title', 'due_on'),
                        });
                    }}
                >
                    <Input
                        aria-label="New action"
                        className="min-w-48 flex-1"
                        placeholder="New action"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                    />
                    <select
                        aria-label="Owner"
                        className={selectClass}
                        value={form.data.owner_id}
                        onChange={(e) => form.setData('owner_id', e.target.value)}
                    >
                        <option value="">Owner</option>
                        {people.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </select>
                    <DateInput
                        aria-label="Due date"
                        className="w-40"
                        value={form.data.due_on}
                        onValue={(v) => form.setData('due_on', v)}
                        showHint={false}
                    />
                    <Button type="submit" variant="outline" disabled={!form.data.title}>
                        Add
                    </Button>
                    <InputError className="w-full" message={form.errors.title} />
                </form>
            )}
        </section>
    );
}
