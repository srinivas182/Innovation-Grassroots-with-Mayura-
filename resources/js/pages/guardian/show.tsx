import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Award, BookOpen, ShieldCheck } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import { CodeInput } from '@/components/code-input';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';

interface Props {
    token: string;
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
    } | null;
    approvals?: { id: number; mentor: string; team: string; terms: { summary: string } | null }[];
}

export default function GuardianPage({
    token,
    guardianName,
    learnerFirstName,
    status,
    maskedMobile,
    verified,
    consentedAt,
    learner,
    approvals = [],
}: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const code = useForm({ code: '' });
    const [agree, setAgree] = useState(false);
    const opts = { preserveScroll: true };
    const verify: FormEventHandler = (e) => {
        e.preventDefault();
        code.post(route('identity.guardian.verify', token), opts);
    };

    return (
        <PublicLayout>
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
                        <Button variant="outline" onClick={() => router.post(route('identity.guardian.code', token), {}, opts)}>
                            Send me a code
                        </Button>
                        {flash?.status === 'code-sent' && <p className="text-sm text-green-700">Code sent.</p>}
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
                        <Button disabled={!agree} onClick={() => router.post(route('identity.guardian.consent', token), { agree: true }, opts)}>
                            I agree
                        </Button>
                    </section>
                ) : (
                    <>
                        <div className="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800" role="status">
                            <Badge variant="success">Consent given</Badge> on {consentedAt}. {learner?.name}&apos;s account is active.
                        </div>
                        {approvals.length > 0 && (
                            <section className="space-y-3 rounded-xl border border-amber-300 bg-amber-50 p-4" aria-labelledby="approvals-h">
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
                                                    router.post(
                                                        `/guardian/${token}/offers/${a.id}`,
                                                        { decision: 'approve' },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                Approve
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(
                                                        `/guardian/${token}/offers/${a.id}`,
                                                        { decision: 'decline' },
                                                        { preserveScroll: true },
                                                    )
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
                        <section className="space-y-2 rounded-xl border p-5" aria-labelledby="manage-h">
                            <h2 id="manage-h" className="font-semibold">
                                Manage consent
                            </h2>
                            <p className="text-muted-foreground text-sm">
                                Withdrawing consent pauses the account straight away. You can agree again later.
                            </p>
                            <Button
                                variant="destructive"
                                onClick={() =>
                                    window.confirm('Withdraw consent and pause the account?') &&
                                    router.post(route('identity.guardian.withdraw', token), {}, opts)
                                }
                            >
                                Withdraw consent
                            </Button>
                        </section>
                    </>
                )}
            </div>
        </PublicLayout>
    );
}
