import { useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';

interface Question {
    id: number;
    title: string;
    body: string | null;
    asker: string;
    asked: string;
    answer: string | null;
    answerer: string | null;
    answered: string | null;
}

function Answer({ slug, id }: { slug: string; id: number }) {
    const form = useForm({ answer: '' });
    return (
        <form
            className="space-y-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('mentorship.workspace.questions.answer', [slug, id]), { preserveScroll: true });
            }}
        >
            <Textarea aria-label="Your answer" rows={3} value={form.data.answer} onChange={(e) => form.setData('answer', e.target.value)} />
            <InputError message={form.errors.answer} />
            <Button size="sm" type="submit" disabled={!form.data.answer}>
                Answer
            </Button>
        </form>
    );
}

export default function Questions(props: WorkspaceFrame & { questions: Question[] }) {
    const form = useForm({ title: '', body: '' });

    return (
        <WorkspaceShell frame={props} title="Questions">
            {props.role === 'member' && (
                <form
                    className="bg-card space-y-2 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('mentorship.workspace.questions.ask', props.team.slug), {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                        });
                    }}
                >
                    <h2 className="font-semibold">Ask {props.mentor.name}</h2>
                    <Input
                        aria-label="Question"
                        placeholder="Your question"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                    />
                    <InputError message={form.errors.title} />
                    <Textarea
                        aria-label="Details"
                        rows={3}
                        placeholder="Details (optional)"
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                    />
                    <Button type="submit" disabled={!form.data.title || form.processing}>
                        Ask
                    </Button>
                </form>
            )}
            {props.questions.length === 0 && <p className="text-muted-foreground text-sm">No questions yet.</p>}
            <ul className="space-y-3">
                {props.questions.map((q) => (
                    <li key={q.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        {/* Retest 28 Dec: who asked and when comes first, then the question and the description, each labelled. */}
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="text-muted-foreground flex-1 text-xs">
                                Asked by {q.asker} · {q.asked}
                            </p>
                            <Badge variant={q.answer ? 'success' : 'warning'}>{q.answer ? 'Answered' : 'Waiting'}</Badge>
                        </div>
                        <p>
                            <span className="text-muted-foreground">Question: </span>
                            <span className="font-medium">{q.title}</span>
                        </p>
                        {q.body && (
                            <p className="whitespace-pre-line">
                                <span className="text-muted-foreground">Description: </span>
                                {q.body}
                            </p>
                        )}
                        {q.answer ? (
                            <div className="bg-muted rounded-md p-3">
                                <p className="text-muted-foreground mb-1 text-xs">
                                    Answer from {q.answerer} · {q.answered}
                                </p>
                                <p className="whitespace-pre-line">{q.answer}</p>
                            </div>
                        ) : (
                            props.role === 'mentor' && <Answer slug={props.team.slug} id={q.id} />
                        )}
                    </li>
                ))}
            </ul>
        </WorkspaceShell>
    );
}
