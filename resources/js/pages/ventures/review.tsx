import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, XCircle } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface Review {
    id: number;
    round: number;
    status: string;
    submitted: string;
    due: string;
    decided: string | null;
    note: string | null;
    grade: string | null;
    items: { area: string; label: string; status: string; note: string | null }[];
    messages: { id: number; body: string; fromStaff: boolean; by: string | null; at: string }[];
}
interface Props {
    venture: { slug: string; name: string; status: string };
    pitchStatus: string;
    canSubmit: boolean;
    blocker: string | null;
    approval: { approved: string | null; requested: string | null; hasMentor: boolean; note: string | null };
    targetDays: number;
    review: Review | null;
    history: { round: number; status: string; decided: string | null }[];
}
const ITEM: Record<string, ['success' | 'warning' | 'danger' | 'neutral', string]> = {
    pass: ['success', 'Pass'],
    concern: ['warning', 'Concern'],
    fail: ['danger', 'Fail'],
    pending: ['neutral', 'Not checked'],
};

export default function ReviewStatus({ venture, pitchStatus, canSubmit, blocker, approval, targetDays, review }: Props) {
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const message = useForm({ body: '' });
    const steps = [
        { label: 'Pitch ready', done: pitchStatus !== 'draft' },
        { label: 'Mentor approved', done: approval.approved !== null || ['submitted', 'listed'].includes(pitchStatus) },
        { label: 'Submitted', done: review !== null },
        { label: 'In review', done: review !== null && review.status !== 'queued' },
        { label: 'Decision', done: review !== null && ['approved', 'returned', 'rejected'].includes(review.status) },
    ];
    const outcome: Record<string, [string, string]> = {
        approved: [
            'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-900 dark:text-emerald-300',
            'Approved and listed. Verified investors can now see your pitch.',
        ],
        returned: [
            'bg-amber-50 dark:bg-amber-950/40 text-amber-900 dark:text-amber-300',
            'Returned with feedback. Fix the items below with your mentor, then submit again.',
        ],
        rejected: ['bg-red-50 dark:bg-red-950/40 text-red-900 dark:text-red-300', 'Not accepted this time.'],
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: venture.name, href: `/ventures/${venture.slug}/review` },
            ]}
        >
            <Head title={`Review · ${venture.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Due diligence"
                    title={venture.name}
                    description={`Our team checks every pitch before investors see it. Target: ${targetDays} days.`}
                />
                <VentureTabs slug={venture.slug} current="review" />
                <ol className="grid grid-cols-5 gap-2 text-center text-xs">
                    {steps.map((s) => (
                        <li key={s.label} className="space-y-1">
                            {s.done ? (
                                <CheckCircle2 className="text-emerald mx-auto size-6" />
                            ) : (
                                <Circle className="text-muted-foreground mx-auto size-6" />
                            )}
                            <span className={s.done ? 'font-medium' : 'text-muted-foreground'}>{s.label}</span>
                        </li>
                    ))}
                </ol>
                {flash?.status === 'review-submitted' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Submitted. We aim to finish within {targetDays} days.
                    </p>
                )}
                {review && outcome[review.status] && (
                    <div className={cn('space-y-1 rounded-lg p-4 text-sm', outcome[review.status][0])}>
                        <p className="font-semibold">{outcome[review.status][1]}</p>
                        {review.note && <p className="whitespace-pre-line">{review.note}</p>}
                        {review.grade && <p>Risk grade: {review.grade}</p>}
                    </div>
                )}
                {review && ['queued', 'in_review'].includes(review.status) && (
                    <p className="bg-card rounded-xl border p-4 text-sm">
                        Round {review.round}, submitted {review.submitted}. Expected by {review.due}.
                    </p>
                )}
                {canSubmit ? (
                    <div className="bg-card space-y-2 rounded-xl border p-4">
                        <p className="text-sm">
                            When you submit, a reviewer checks your company, team, market, product, traction, financials, deal terms and risks.
                        </p>
                        <Button onClick={() => router.post(route('ventures.review.submit', venture.slug), {}, { preserveScroll: true })}>
                            Submit for due diligence
                        </Button>
                        <InputError message={errors.submit} />
                    </div>
                ) : (
                    blocker &&
                    (!review || !['queued', 'in_review', 'approved'].includes(review.status)) && (
                        <div className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <p>{blocker}</p>
                            {approval.approved === null && ['ready', 'returned'].includes(pitchStatus) && approval.hasMentor && (
                                <Button
                                    size="sm"
                                    onClick={() => router.post(route('ventures.approval.request', venture.slug), {}, { preserveScroll: true })}
                                >
                                    {approval.requested ? 'Ask my mentor again' : 'Ask my mentor to approve'}
                                </Button>
                            )}
                            {!approval.hasMentor && (
                                <Link href="/mentors" className="underline">
                                    Find a mentor
                                </Link>
                            )}
                            <InputError message={errors.approval} />
                        </div>
                    )
                )}
                {review && review.items.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">What the reviewer found</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {review.items.map((i) => {
                                const [variant, label] = ITEM[i.status] ?? ITEM.pending;
                                return (
                                    <li key={i.label} className="space-y-1 p-3">
                                        <div className="flex items-start gap-2">
                                            {i.status === 'fail' && <XCircle className="mt-0.5 size-4 shrink-0 text-red-600 dark:text-red-300" />}
                                            <span className="flex-1">
                                                <span className="text-muted-foreground text-xs">{i.area} · </span>
                                                {i.label}
                                            </span>
                                            <Badge variant={variant}>{label}</Badge>
                                        </div>
                                        {i.note && <p className="bg-muted rounded-md p-2">{i.note}</p>}
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}
                {review && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Questions to the review team</h2>
                        {review.messages.map((m) => (
                            <div key={m.id} className={cn('rounded-lg p-3 text-sm', m.fromStaff ? 'bg-muted' : 'bg-card border')}>
                                <p className="text-muted-foreground text-xs">
                                    {m.by} · {m.at}
                                </p>
                                <p className="whitespace-pre-line">{m.body}</p>
                            </div>
                        ))}
                        <form
                            className="space-y-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                message.post(route('ventures.review.message', venture.slug), {
                                    preserveScroll: true,
                                    onSuccess: () => message.reset(),
                                });
                            }}
                        >
                            <Textarea
                                aria-label="Your question"
                                rows={2}
                                value={message.data.body}
                                onChange={(e) => message.setData('body', e.target.value)}
                            />
                            <Button size="sm" type="submit" variant="outline" disabled={!message.data.body}>
                                Send
                            </Button>
                        </form>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
