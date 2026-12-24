import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Award, BookOpen, CalendarCheck, ShieldCheck, Users } from 'lucide-react';
import { FormEventHandler, useState, type ReactNode } from 'react';

import { askConfirm } from '@/components/app-feedback';
import { CodeInput } from '@/components/code-input';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';

interface Props {
    token: string;
    /** QA GE-010 Where actions post: the private link, or the signed-in guardian's own page. */
    base: string;
    guardianName: string;
    learnerFirstName: string;
    status: 'invited' | 'consented' | 'withdrawn' | 'declined';
    maskedMobile: string;
    verified: boolean;
    consentedAt: string | null;
    learner: {
        name: string;
        status: string;
        courses: { title: string; completed: boolean }[];
        certificates: { course: string; code: string }[];
        team?: { name: string; mentor: string | null } | null;
        sessions?: { date: string; minutes: number; mentor: string; status: string }[];
    } | null;
    decided?: { mentor: string; team: string; summary: string | null; approved: string | null }[];
    /** QA E2E-56 A signed-in guardian sees this inside their own dashboard, not the public site. */
    signedIn?: boolean;
    approvals?: { id: number; mentor: string; team: string; terms: { summary: string } | null }[];
}

/** Defined outside the page so typing in the code box keeps its focus between renders. */
function Shell({ signedIn, crumb, base, children }: { signedIn: boolean; crumb: string; base: string; children: ReactNode }) {
    return signedIn ? (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: crumb, href: base },
            ]}
        >
            {children}
        </AppLayout>
    ) : (
        <PublicLayout>{children}</PublicLayout>
    );
}

export default function GuardianPage({
    base,
    guardianName,
    learnerFirstName,
    status,
    maskedMobile,
    verified,
    consentedAt,
    learner,
    approvals = [],
    decided = [],
    signedIn = false,
}: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const code = useForm({ code: '' });
    const [agree, setAgree] = useState(false);
    const opts = { preserveScroll: true };
    const verify: FormEventHandler = (e) => {
        e.preventDefault();
        code.post(`${base}/verify`, opts);
    };

    return (
        <Shell signedIn={signedIn} crumb={learnerFirstName} base={base}>
            <Head title="Guardian consent">
                <meta name="robots" content="noindex" />
            </Head>
            <div className="mx-auto max-w-xl space-y-6 px-4 py-10">
                <div className="space-y-2">
                    <ShieldCheck className="text-primary size-10" aria-hidden />
                    <h1 className="font-display text-2xl font-semibold">Hello {guardianName}</h1>
                    <p className="text-muted-foreground">
                        {learnerFirstName} has joined Grassroots Enterprise, a South African platform where young people learn business skills, work
                        with vetted mentors and build projects.
                    </p>
                </div>

                {status === 'declined' ? (
                    <p className="rounded-lg border p-4 text-sm">
                        This invitation has been replaced by a newer one. Please use the most recent message you received.
                    </p>
                ) : !verified ? (
                    <section className="space-y-3 rounded-xl border p-5" aria-labelledby="verify-h">
                        <h2 id="verify-h" className="font-semibold">
                            First, confirm it is you
                        </h2>
                        <p className="text-muted-foreground text-sm">We will send a code by SMS to {maskedMobile}.</p>
                        <Button variant="outline" onClick={() => router.post(`${base}/code`, {}, opts)}>
                            Send me a code
                        </Button>
                        {flash?.status === 'code-sent' && <p className="text-sm text-green-700 dark:text-green-300">Code sent.</p>}
                        <form onSubmit={verify} className="grid gap-3">
                            <CodeInput value={code.data.code} onChange={(v) => code.setData('code', v)} autoFocus={false} />
                            <InputError message={code.errors.code ?? errors.code} />
                            <Button type="submit" disabled={code.data.code.length !== 6 || code.processing}>
                                Confirm
                            </Button>
                        </form>
                    </section>
                ) : status !== 'consented' ? (
                    <section className="space-y-4 rounded-xl border p-5" aria-labelledby="consent-h">
                        <h2 id="consent-h" className="font-semibold">
                            {status === 'withdrawn' ? 'Give consent again' : `Agree to ${learnerFirstName}'s account`}
                        </h2>
                        <ul className="text-muted-foreground list-disc space-y-1 pl-5 text-sm">
                            <li>{learnerFirstName} can take free courses and earn certificates.</li>
                            <li>Mentors are identity-checked and background-checked. Sessions with under-18s are logged.</li>
                            <li>No money changes hands for learners. {learnerFirstName} cannot invest.</li>
                            <li>You can see progress here and withdraw consent at any time, which pauses the account.</li>
                        </ul>
                        <label className="flex items-start gap-3 text-sm">
                            <Checkbox className="mt-0.5" checked={agree} onCheckedChange={(v) => setAgree(v === true)} aria-label="I agree" />I am{' '}
                            {learnerFirstName}&apos;s parent or legal guardian and I agree to their account under the terms of use and privacy notice.
                        </label>
                        <InputError message={errors.agree} />
                        <Button disabled={!agree} onClick={() => router.post(`${base}/consent`, { agree: true }, opts)}>
                            I agree
                        </Button>
                    </section>
                ) : (
                    <>
                        <div
                            className="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"
                            role="status"
                        >
                            <Badge variant="success">Consent given</Badge> on {consentedAt}. {learner?.name}&apos;s account is active.
                        </div>
                        {approvals.length > 0 && (
                            <section
                                className="space-y-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950 dark:bg-amber-950/40 dark:text-amber-300"
                                aria-labelledby="approvals-h"
                            >
                                <h2 id="approvals-h" className="font-semibold">
                                    Mentoring terms waiting for you
                                </h2>
                                {approvals.map((a) => (
                                    <div key={a.id} className="space-y-2 text-sm">
                                        <p>
                                            {learnerFirstName}&apos;s team <strong>{a.team}</strong> wants mentoring from <strong>{a.mentor}</strong>.{' '}
                                            {a.terms?.summary}
                                        </p>
                                        <p className="text-muted-foreground text-xs">
                                            Shares are only issued if the venture goes to market, through an agreement signed by both sides.
                                        </p>
                                        <div className="flex gap-2">
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    router.post(`${base}/offers/${a.id}`, { decision: 'approve' }, { preserveScroll: true })
                                                }
                                            >
                                                Approve
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(`${base}/offers/${a.id}`, { decision: 'decline' }, { preserveScroll: true })
                                                }
                                            >
                                                Decline
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </section>
                        )}
                        <section className="space-y-3" aria-labelledby="progress-h">
                            <h2 id="progress-h" className="font-semibold">
                                Learning progress
                            </h2>
                            {learner && learner.courses.length === 0 && <p className="text-muted-foreground text-sm">No courses started yet.</p>}
                            <ul className="divide-y rounded-xl border">
                                {learner?.courses.map((c) => (
                                    <li key={c.title} className="flex items-center gap-3 p-3 text-sm">
                                        <BookOpen className="text-muted-foreground size-4" aria-hidden />
                                        <span className="flex-1">{c.title}</span>
                                        <Badge variant={c.completed ? 'success' : 'neutral'}>{c.completed ? 'Completed' : 'In progress'}</Badge>
                                    </li>
                                ))}
                                {learner?.certificates.map((c) => (
                                    <li key={c.code} className="flex items-center gap-3 p-3 text-sm">
                                        <Award className="text-amber size-4" aria-hidden />
                                        <span className="flex-1">Certificate: {c.course}</span>
                                        <a className="text-primary underline" href={`/certificates/${c.code}`}>
                                            View
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </section>
                        <section className="space-y-3" aria-labelledby="team-h">
                            <h2 id="team-h" className="font-semibold">
                                Team and mentoring
                            </h2>
                            <div className="flex items-center gap-3 rounded-xl border p-3 text-sm">
                                <Users className="text-muted-foreground size-4" aria-hidden />
                                {learner?.team ? (
                                    <span>
                                        Team <strong>{learner.team.name}</strong>
                                        {learner.team.mentor ? (
                                            <> · mentor {learner.team.mentor} (identity and background checked)</>
                                        ) : (
                                            ' · no mentor yet'
                                        )}
                                    </span>
                                ) : (
                                    <span className="text-muted-foreground">{learnerFirstName} is not in a team yet.</span>
                                )}
                            </div>
                            <h3 className="text-sm font-medium">Mentoring session log</h3>
                            {(learner?.sessions ?? []).length === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    No mentoring sessions yet. Every session with an under-18 is logged here.
                                </p>
                            ) : (
                                <ul className="divide-y rounded-xl border">
                                    {learner?.sessions?.map((m) => (
                                        <li key={m.date + m.mentor} className="flex items-center gap-3 p-3 text-sm">
                                            <CalendarCheck className="text-muted-foreground size-4" aria-hidden />
                                            <span className="flex-1">
                                                {m.date} · {m.minutes} min with {m.mentor}
                                            </span>
                                            <Badge variant={m.status === 'cancelled' ? 'neutral' : 'success'}>
                                                {m.status === 'cancelled' ? 'Cancelled' : 'Logged'}
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <h3 className="text-sm font-medium">Mentoring terms you approved</h3>
                            {decided.length === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    None yet. If a mentor asks for shares or revenue, you approve it here before anything starts.
                                </p>
                            ) : (
                                <ul className="divide-y rounded-xl border">
                                    {decided.map((d) => (
                                        <li key={d.team + d.mentor} className="p-3 text-sm">
                                            {d.mentor} with team {d.team}
                                            {d.summary ? ` · ${d.summary}` : ''} · approved {d.approved}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <section className="space-y-2 rounded-xl border p-5" aria-labelledby="manage-h">
                            <h2 id="manage-h" className="font-semibold">
                                Manage consent
                            </h2>
                            <p className="text-muted-foreground text-sm">
                                Withdrawing consent pauses the account straight away. You can agree again later.
                            </p>
                            <Button
                                variant="destructive"
                                onClick={async () =>
                                    (await askConfirm('Withdraw consent and pause the account?', { destructive: true })) &&
                                    router.post(`${base}/withdraw`, {}, opts)
                                }
                            >
                                Withdraw consent
                            </Button>
                        </section>
                    </>
                )}
            </div>
        </Shell>
    );
}
