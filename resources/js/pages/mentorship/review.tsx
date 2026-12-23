import { Head, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { VideoPlayer } from '@/components/learning/video-player';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

interface Props {
    request: {
        id: number;
        status: string;
        closedReason?: string | null;
        pitch: string;
        videoUrl: string | null;
        match: number;
        question: string | null;
        answer: string | null;
        submittedAt: string;
        expiresAt: string;
        terms: string | null;
        waitingForGuardian: boolean;
    };
    team: {
        name: string;
        description: string | null;
        sector: string | null;
        province: string | null;
        stage: string | null;
        languages: string[] | null;
        members: string[];
        foundation?: boolean;
        helpWanted?: string[];
    };
    venture: { name: string; tagline: string | null; readiness: number } | null;
    hasRoom: boolean;
    reasons: Record<string, string>;
}

type Decision = 'accept' | 'decline' | 'waitlist' | 'question';

export default function Review({ request, team, venture, hasRoom, reasons }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm<{ decision: Decision; reason: string; note: string }>({ decision: 'accept', reason: '', note: '' });
    const decide = (decision: Decision) => {
        form.transform((d) => ({ ...d, decision }));
        form.post(route('mentorship.inbox.decide', request.id));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Applications', href: '/mentor/inbox' },
                { title: team.name, href: '#' },
            ]}
        >
            <Head title={`Application · ${team.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Reply by ${request.expiresAt}`}
                    title={team.name}
                    description={team.description ?? undefined}
                    actions={<Badge variant="info">Match {request.match}/100</Badge>}
                />
                <dl className="bg-card grid grid-cols-2 gap-3 rounded-xl border p-4 text-sm sm:grid-cols-4">
                    {[
                        ['Sector', team.sector],
                        ['Province', team.province],
                        ['Stage', team.stage],
                        ['Members', team.members.join(', ')],
                        ['Foundation certificate', team.foundation ? 'Yes' : 'Not yet'],
                        ['Help wanted', (team.helpWanted ?? []).join(', ')],
                    ].map(([k, v]) => (
                        <div key={k}>
                            <dt className="text-muted-foreground text-xs">{k}</dt>
                            <dd className="font-medium capitalize">{v || '—'}</dd>
                        </div>
                    ))}
                </dl>
                {venture && (
                    <p className="text-sm">
                        Project: <span className="font-medium">{venture.name}</span> · readiness {venture.readiness}/100
                    </p>
                )}
                <section className="bg-card space-y-2 rounded-xl border p-4">
                    <h2 className="font-semibold">Their pitch</h2>
                    <p className="text-sm whitespace-pre-line">{request.pitch}</p>
                    {request.videoUrl && <VideoPlayer url={request.videoUrl} title={`${team.name} video`} />}
                </section>
                {request.terms && (
                    <p className="bg-card rounded-xl border p-3 text-sm">
                        <span className="font-medium">Terms the team accepted:</span> {request.terms}
                        {request.waitingForGuardian && (
                            <span className="mt-1 block text-amber-800">
                                The applicant is under 18. You can accept once their guardian approves these terms.
                            </span>
                        )}
                    </p>
                )}
                {request.question && (
                    <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
                        You asked: {request.question}
                        <span className="block">{request.answer ? `They answered: ${request.answer}` : 'Waiting for their answer.'}</span>
                    </p>
                )}
                {!['open', 'question', 'waitlisted'].includes(request.status) ? (
                    // S29 Closed applications show why, with nothing left to do.
                    <p className="bg-muted rounded-lg p-3 text-sm" role="status">
                        This application is closed{request.closedReason ? `: ${request.closedReason}` : ''}. There is nothing to do.
                    </p>
                ) : (
                    <section className="bg-card space-y-3 rounded-xl border p-4">
                        <h2 className="font-semibold">Your decision</h2>
                        <div className="grid gap-1.5">
                            <Label htmlFor="reason">Reason (needed to decline)</Label>
                            <select
                                id="reason"
                                className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                                value={form.data.reason}
                                onChange={(e) => form.setData('reason', e.target.value)}
                            >
                                <option value="">Choose</option>
                                {Object.entries(reasons).map(([k, l]) => (
                                    <option key={k} value={k}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.reason} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="note">Note or question for the team</Label>
                            <Textarea id="note" rows={3} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                            <InputError message={form.errors.note ?? errors.decision} />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button disabled={!hasRoom || form.processing} onClick={() => decide('accept')}>
                                Accept team
                            </Button>
                            <Button variant="outline" disabled={form.processing} onClick={() => decide('question')}>
                                Ask a question
                            </Button>
                            <Button variant="outline" disabled={form.processing} onClick={() => decide('waitlist')}>
                                Waitlist
                            </Button>
                            <Button variant="destructive" disabled={form.processing} onClick={() => decide('decline')}>
                                Decline
                            </Button>
                        </div>
                        {!hasRoom && (
                            <p className="text-muted-foreground text-xs">
                                You are at capacity. Waitlist the team, or raise your capacity in your mentor profile.
                            </p>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
