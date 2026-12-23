import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ShieldAlert, Sparkles } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { type Listing, ListingCard } from '@/components/ventures/listing-card';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface Item {
    id: number;
    label: string;
    status: string;
    note: string | null;
}
interface Props {
    review: {
        id: number;
        round: number;
        status: string;
        active: boolean;
        assignee: string | null;
        mine: boolean;
        grade: string | null;
        thesis: string | null;
        submitted: string;
        due: string;
        late: boolean;
        note: string | null;
    };
    listing: Listing;
    ventureSlug: string;
    areas: { key: string; label: string; items: Item[] }[];
    grades: Record<string, string>;
    messages: { id: number; body: string; fromStaff: boolean; by: string | null; at: string }[];
    conflicts: string[];
    draft: { id: number; output: string } | null;
}
const STATUSES = [
    ['pass', 'Pass', 'bg-green-600 text-white'],
    ['concern', 'Concern', 'bg-amber text-white'],
    ['fail', 'Fail', 'bg-red-600 text-white'],
] as const;

function ItemRow({ reviewId, item, locked }: { reviewId: number; item: Item; locked: boolean }) {
    const [note, setNote] = useState(item.note ?? '');
    const save = (status: string) =>
        router.patch(route('ventures.admin.reviews.items', [reviewId, item.id]), { status, note }, { preserveScroll: true });
    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <span className="flex-1">{item.label}</span>
                <div className="flex gap-1" role="radiogroup" aria-label={item.label}>
                    {STATUSES.map(([key, label, active]) => (
                        <button
                            key={key}
                            type="button"
                            role="radio"
                            aria-checked={item.status === key}
                            disabled={locked}
                            onClick={() => save(key)}
                            className={cn('min-h-9 rounded-md border px-2 text-xs', item.status === key ? active : 'bg-background')}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </div>
            <Textarea
                aria-label={`Note: ${item.label}`}
                rows={1}
                disabled={locked}
                placeholder="Note for the founders"
                value={note}
                onChange={(e) => setNote(e.target.value)}
                onBlur={() => note !== (item.note ?? '') && save(item.status)}
            />
        </li>
    );
}

export default function ReviewWorkspace({ review, listing, areas, grades, messages, conflicts, draft }: Props) {
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const locked = conflicts.length > 0 || !review.active;
    const assessment = useForm({ risk_grade: review.grade ?? '', thesis: review.thesis ?? '' });
    const decision = useForm({ decision: 'approve', note: '' });
    const reply = useForm({ body: '' });
    const draftForm = useForm({ decision: 'accept', text: draft?.output ?? '' });
    const opts = { preserveScroll: true };
    const decide = (d: string) => {
        decision.transform((data) => ({ ...data, decision: d }));
        decision.post(route('ventures.admin.reviews.decide', review.id), opts);
    };
    const decideDraft = (d: string) => {
        if (!draft) return;
        draftForm.transform((data) => ({ ...data, decision: d }));
        draftForm.post(route('ventures.admin.reviews.thesis.decide', [review.id, draft.id]), opts);
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Due diligence', href: '/admin/reviews' },
                { title: listing.name, href: `/admin/reviews/${review.id}` },
            ]}
        >
            <Head title={`Review · ${listing.name}`} />
            <div className="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Due diligence · round ${review.round}`}
                    title={listing.name}
                    description={`Submitted ${review.submitted} · due ${review.due}`}
                    actions={
                        review.active &&
                        !locked &&
                        !review.mine && (
                            <Button onClick={() => router.post(route('ventures.admin.reviews.assign', review.id), {}, opts)}>
                                {review.assignee ? `Take over from ${review.assignee}` : 'Take this review'}
                            </Button>
                        )
                    }
                />
                <div className="flex flex-wrap gap-2">
                    <Badge variant={review.active ? 'info' : 'neutral'}>{review.status.replace('_', ' ')}</Badge>
                    {review.late && <Badge variant="danger">Late</Badge>}
                    {review.assignee && <Badge variant="neutral">With {review.assignee}</Badge>}
                </div>
                {conflicts.length > 0 && (
                    <div className="flex gap-3 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:bg-red-950/40 dark:text-red-300">
                        <ShieldAlert className="size-5 shrink-0" />
                        <div>
                            <p className="font-semibold">You have a conflict of interest. Another reviewer must handle this pitch.</p>
                            <ul className="list-disc pl-5">
                                {conflicts.map((c) => (
                                    <li key={c}>{c}</li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}
                <div className="grid gap-6 lg:grid-cols-[1fr_420px]">
                    <div className="bg-card rounded-xl border p-4 md:p-6">
                        <ListingCard listing={listing} />
                    </div>
                    <aside className="space-y-6">
                        {areas.map((a) => (
                            <section key={a.key} className="space-y-1">
                                <h2 className="text-sm font-semibold">{a.label}</h2>
                                <ul className="divide-y rounded-xl border">
                                    {a.items.map((i) => (
                                        <ItemRow key={`${i.id}-${i.status}`} reviewId={review.id} item={i} locked={locked} />
                                    ))}
                                </ul>
                            </section>
                        ))}
                        <section className="bg-card space-y-3 rounded-xl border p-4">
                            <h2 className="font-semibold">Assessment</h2>
                            <select
                                aria-label="Risk grade"
                                disabled={locked}
                                className="border-input bg-background h-11 w-full rounded-md border px-3 text-sm"
                                value={assessment.data.risk_grade}
                                onChange={(e) => assessment.setData('risk_grade', e.target.value)}
                            >
                                <option value="">Risk grade</option>
                                {Object.entries(grades).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                            {draft ? (
                                <div className="space-y-2 rounded-lg border border-violet-300 bg-violet-50 p-3 text-violet-950 dark:bg-violet-950/40 dark:text-violet-300">
                                    <p className="flex items-center gap-1 text-xs font-medium">
                                        <Sparkles className="size-3.5" /> AI first draft: edit before using
                                    </p>
                                    <Textarea
                                        aria-label="Draft thesis"
                                        rows={8}
                                        value={draftForm.data.text}
                                        onChange={(e) => draftForm.setData('text', e.target.value)}
                                    />
                                    <div className="flex gap-2">
                                        <Button size="sm" onClick={() => decideDraft('accept')}>
                                            Use as thesis
                                        </Button>
                                        <Button size="sm" variant="outline" onClick={() => decideDraft('discard')}>
                                            Discard
                                        </Button>
                                    </div>
                                </div>
                            ) : (
                                !locked && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('ventures.admin.reviews.thesis.draft', review.id), {}, opts)}
                                    >
                                        <Sparkles className="size-4" /> Draft thesis with AI
                                    </Button>
                                )
                            )}
                            <Textarea
                                aria-label="Investment thesis"
                                rows={6}
                                disabled={locked}
                                placeholder="Investment thesis: why this could work, main risks, what would change our view"
                                value={assessment.data.thesis}
                                onChange={(e) => assessment.setData('thesis', e.target.value)}
                            />
                            {flash?.status === 'assessment-saved' && <p className="text-xs text-green-700 dark:text-green-300">Saved.</p>}
                            <Button
                                size="sm"
                                disabled={locked}
                                onClick={() => assessment.patch(route('ventures.admin.reviews.assess', review.id), opts)}
                            >
                                Save assessment
                            </Button>
                        </section>
                        {review.active && !locked && (
                            <section className="bg-card space-y-2 rounded-xl border p-4">
                                <h2 className="font-semibold">Decision</h2>
                                <Textarea
                                    aria-label="Note to the founders"
                                    rows={3}
                                    placeholder="Note to the founders (needed to return or reject)"
                                    value={decision.data.note}
                                    onChange={(e) => decision.setData('note', e.target.value)}
                                />
                                <InputError message={errors.decision ?? decision.errors.note} />
                                <div className="flex flex-wrap gap-2">
                                    <Button size="sm" onClick={() => decide('approve')}>
                                        Approve and list
                                    </Button>
                                    <Button size="sm" variant="outline" onClick={() => decide('return')}>
                                        Return with feedback
                                    </Button>
                                    <Button size="sm" variant="destructive" onClick={() => decide('reject')}>
                                        Reject
                                    </Button>
                                </div>
                            </section>
                        )}
                        {!review.active && review.note && <p className="bg-muted rounded-md p-3 text-sm">Decision note: {review.note}</p>}
                        <section className="space-y-2">
                            <h2 className="font-semibold">Questions from the founders</h2>
                            {messages.length === 0 && <p className="text-muted-foreground text-sm">None.</p>}
                            {messages.map((m) => (
                                <div key={m.id} className={cn('rounded-lg p-3 text-sm', m.fromStaff ? 'bg-muted' : 'bg-card border')}>
                                    <p className="text-muted-foreground text-xs">
                                        {m.by} · {m.at}
                                    </p>
                                    <p className="whitespace-pre-line">{m.body}</p>
                                </div>
                            ))}
                            {!locked && (
                                <form
                                    className="space-y-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        reply.post(route('ventures.admin.reviews.message', review.id), { ...opts, onSuccess: () => reply.reset() });
                                    }}
                                >
                                    <Textarea
                                        aria-label="Reply"
                                        rows={2}
                                        value={reply.data.body}
                                        onChange={(e) => reply.setData('body', e.target.value)}
                                    />
                                    <Button size="sm" type="submit" variant="outline" disabled={!reply.data.body}>
                                        Reply
                                    </Button>
                                </form>
                            )}
                        </section>
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
