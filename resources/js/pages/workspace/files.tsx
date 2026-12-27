import { useForm, usePage } from '@inertiajs/react';
import { Download, Upload } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ProgressBar } from '@/components/ui/progress-bar';
import { Textarea } from '@/components/ui/textarea';
import { type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';
import { type SharedData } from '@/types';

type Feedback = { id: number; body: string; author: string; at: string };
interface Props extends WorkspaceFrame {
    files: { id: number; name: string; size: number; by: string | null; at: string | null; url: string; feedback: Feedback[] }[];
    goals: { id: number; title: string; progress: number; status: string; feedback: Feedback[] }[];
    maxKilobytes: number;
}

function Thread({
    slug,
    items,
    target,
    canWrite,
}: {
    slug: string;
    items: Feedback[];
    target: { document_id?: number; team_goal_id?: number };
    canWrite: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ body: '', document_id: target.document_id ?? '', team_goal_id: target.team_goal_id ?? '' });
    return (
        <div className="space-y-2">
            {items.map((f) => (
                <div key={f.id} className="bg-muted rounded-md p-2 text-sm">
                    <p className="text-muted-foreground text-xs">
                        {f.author} · {f.at}
                    </p>
                    <p className="whitespace-pre-line">{f.body}</p>
                </div>
            ))}
            {canWrite &&
                (open ? (
                    <form
                        className="space-y-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(route('mentorship.workspace.feedback', slug), {
                                preserveScroll: true,
                                onSuccess: () => (form.reset('body'), setOpen(false)),
                            });
                        }}
                    >
                        <Textarea aria-label="Feedback" rows={2} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                        <Button size="sm" type="submit" disabled={!form.data.body}>
                            Send feedback
                        </Button>
                    </form>
                ) : (
                    <Button size="sm" variant="ghost" onClick={() => setOpen(true)}>
                        Give feedback
                    </Button>
                ))}
        </div>
    );
}

export default function Files(props: Props) {
    const { flash } = usePage<SharedData>().props;
    const upload = useForm<{ file: File | null }>({ file: null });
    const canWrite = props.role !== 'staff';
    const mb = (b: number) => (b < 1024 * 1024 ? `${Math.max(1, Math.round(b / 1024))} KB` : `${(b / 1024 / 1024).toFixed(1)} MB`);

    return (
        <WorkspaceShell frame={props} title="Files and feedback">
            {canWrite && (
                <form
                    className="bg-card flex flex-wrap items-center gap-2 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        upload.post(route('mentorship.workspace.files.upload', props.team.slug), {
                            forceFormData: true,
                            preserveScroll: true,
                            onSuccess: () => upload.reset(),
                        });
                    }}
                >
                    <Input aria-label="File" type="file" className="max-w-xs" onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)} />
                    <Button type="submit" disabled={!upload.data.file || upload.processing}>
                        <Upload className="size-4" /> Upload
                    </Button>
                    <span className="text-muted-foreground text-xs">
                        PDF, Office documents or images, up to {props.maxKilobytes / 1024} MB. Only your team and mentor can see files.
                    </span>
                    <InputError className="w-full" message={upload.errors.file} />
                    {flash?.status === 'file-uploaded' && <p className="w-full text-sm text-green-700 dark:text-green-300">Uploaded.</p>}
                </form>
            )}
            <section className="space-y-3">
                <h2 className="font-semibold">Files</h2>
                {props.files.length === 0 && (
                    <p className="text-muted-foreground text-sm">No files yet. Share drafts of your plan, deck or prototype for feedback.</p>
                )}
                {props.files.map((f) => (
                    <div key={f.id} className="bg-card space-y-2 rounded-xl border p-4">
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="flex-1 font-medium">{f.name}</span>
                            <span className="text-muted-foreground text-xs">
                                {mb(f.size)} · {f.by} · {f.at}
                            </span>
                            <Button asChild size="sm" variant="outline">
                                <a href={f.url}>
                                    <Download className="size-4" /> Download
                                </a>
                            </Button>
                        </div>
                        <Thread slug={props.team.slug} items={f.feedback} target={{ document_id: f.id }} canWrite={canWrite} />
                    </div>
                ))}
            </section>
            <section className="space-y-3">
                <h2 className="font-semibold">Feedback on goals</h2>
                {props.goals.map((g) => (
                    <div key={g.id} className="bg-card space-y-2 rounded-xl border p-4">
                        <div className="flex items-center gap-2 text-sm">
                            <span className="flex-1 font-medium">{g.title}</span>
                            <Badge variant="neutral">{g.status.replace('_', ' ')}</Badge>
                        </div>
                        <ProgressBar value={g.progress} label={g.title} />
                        <Thread slug={props.team.slug} items={g.feedback} target={{ team_goal_id: g.id }} canWrite={canWrite} />
                    </div>
                ))}
            </section>
        </WorkspaceShell>
    );
}
