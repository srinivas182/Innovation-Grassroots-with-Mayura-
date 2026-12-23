import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Prompt {
    key: string;
    label: string;
    body: string;
    version: number;
    reviewed: boolean;
    reviewedOn: string | null;
    isDefault: boolean;
}

interface Props {
    prompts: Prompt[];
    stats: { purpose: string; drafts: number; kept: number; edited: number; discarded: number }[];
    recent: {
        id: number;
        purpose: string;
        user: string;
        status: string;
        at: string;
        input: string;
        output: string;
        final: string | null;
        driver: string;
    }[];
    purpose: string;
    driver: string;
}

function PromptCard({ prompt }: { prompt: Prompt }) {
    const [body, setBody] = useState(prompt.body);

    return (
        <article className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <h3 className="flex-1 font-semibold">{prompt.label}</h3>
                <span className="text-muted-foreground text-xs">{prompt.isDefault ? 'Default text' : `Version ${prompt.version}`}</span>
                <Badge variant={prompt.reviewed ? 'success' : 'warning'}>{prompt.reviewed ? `Reviewed ${prompt.reviewedOn}` : 'Not reviewed'}</Badge>
            </div>
            <Textarea aria-label={`Instruction: ${prompt.label}`} rows={5} value={body} onChange={(e) => setBody(e.target.value)} />
            <div className="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    disabled={body.trim() === prompt.body.trim()}
                    onClick={() => router.post(route('platform.admin.ai.prompt', prompt.key), { body }, { preserveScroll: true })}
                >
                    Save as a new version
                </Button>
                {!prompt.reviewed && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(route('platform.admin.ai.review', prompt.key), {}, { preserveScroll: true })}
                    >
                        Mark reviewed
                    </Button>
                )}
            </div>
        </article>
    );
}

/** S9.2 Prompt and output review: every AI instruction, versioned and reviewed, and what the AI wrote. */
export default function AdminAi({ prompts, stats, recent, purpose, driver }: Props) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={[{ title: 'AI review', href: '/admin/ai' }]}>
            <Head title="AI review" />
            <div className="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="AI instructions and outputs"
                    description={`Driver: ${driver}. Every AI output starts as a labelled draft that a person edits and keeps, or discards.`}
                />
                {flash?.status && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                <section className="space-y-2">
                    <h2 className="font-semibold">Last 90 days</h2>
                    <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-surface text-muted-foreground text-xs">
                                <tr>
                                    {['Use', 'Drafts', 'Kept', 'Edited before keeping', 'Discarded'].map((h) => (
                                        <th key={h} scope="col" className="p-2">
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {stats.map((s) => (
                                    <tr key={s.purpose} className="border-t">
                                        <td className="p-2">
                                            <button
                                                className="underline"
                                                onClick={() => router.get('/admin/ai', { purpose: s.purpose }, { preserveScroll: true })}
                                            >
                                                {s.purpose}
                                            </button>
                                        </td>
                                        <td className="p-2">{s.drafts}</td>
                                        <td className="p-2">{s.kept}</td>
                                        <td className="p-2">{s.edited}</td>
                                        <td className="p-2">{s.discarded}</td>
                                    </tr>
                                ))}
                                {stats.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-muted-foreground p-2">
                                            No AI use yet.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
                <section className="space-y-3">
                    <h2 className="font-semibold">Instructions</h2>
                    {prompts.map((p) => (
                        <PromptCard key={`${p.key}-${p.version}`} prompt={p} />
                    ))}
                </section>
                <section className="space-y-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="flex-1 font-semibold">Recent outputs{purpose && `: ${purpose}`}</h2>
                        {purpose && (
                            <Button size="sm" variant="ghost" onClick={() => router.get('/admin/ai')}>
                                Show all
                            </Button>
                        )}
                    </div>
                    {recent.map((r) => (
                        <details key={r.id} className="rounded-xl border p-3 text-sm">
                            <summary className="cursor-pointer">
                                <strong>{r.purpose}</strong> · {r.user} · {r.at} ·{' '}
                                <Badge variant={r.status === 'approved' ? 'success' : 'neutral'}>{r.status}</Badge>
                            </summary>
                            <div className="mt-2 grid gap-3 md:grid-cols-2">
                                <div>
                                    <p className="text-muted-foreground text-xs">What the AI was given</p>
                                    <p className="whitespace-pre-line">{r.input}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs">What it wrote ({r.driver})</p>
                                    <p className="whitespace-pre-line">{r.output}</p>
                                    {r.final && (
                                        <>
                                            <p className="text-muted-foreground mt-2 text-xs">What the person kept</p>
                                            <p className="whitespace-pre-line">{r.final}</p>
                                        </>
                                    )}
                                </div>
                            </div>
                        </details>
                    ))}
                </section>
            </div>
        </AppLayout>
    );
}
