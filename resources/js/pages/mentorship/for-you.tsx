import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, Lightbulb, MapPin, Sparkles, Users } from 'lucide-react';
import { useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { label, plural } from '@/lib/labels';

interface MentorCard {
    id: number;
    name: string;
    headline: string | null;
    sectors: string[];
    province: string | null;
    match: { score: number; reasons: string[] };
    accepting: boolean;
    offer: { summary: string; asks: boolean } | null;
    status: string | null;
    canApply: boolean;
    quick: boolean;
}

interface Props {
    team: { slug: string; name: string; idea: string | null; sector: string | null };
    mentors: MentorCard[];
    mentor: { name: string; userId: number; since: string; headline: string | null } | null;
    open: number;
    maxOpen: number;
    pitch: string;
    applications: { id: number; href: string; mentor: string; status: string; question: string | null; daysLeft: number; canWithdraw: boolean }[];
    replyDays: number;
}

const STATUS: Record<string, string> = {
    open: 'Applied',
    question: 'Mentor asked a question',
    waitlisted: 'On the waitlist',
    accepted: 'Your mentor',
    declined: 'Declined',
    withdrawn: 'Closed',
    expired: 'No reply in time',
    lapsed: 'No reply in time',
};

/** S25 Part C Mentors that match the student's idea, best first, with one-click apply. */
export default function MentorsForYou({ team, mentors, mentor, open, maxOpen, pitch, applications, replyDays }: Props) {
    const { errors, flash } = usePage<{ errors: Record<string, string>; flash: { status?: string } }>().props;
    const [showPitch, setShowPitch] = useState(false);
    const [text, setText] = useState(pitch);
    const [answers, setAnswers] = useState<Record<number, string>>({});
    const sendAnswer = (id: number) => router.post(route('mentorship.requests.answer', id), { answer: answers[id] ?? '' }, { preserveScroll: true });
    const [busy, setBusy] = useState<number | null>(null);
    const full = open >= maxOpen;
    // Issues 24 Dec: mentors whose teams are full are hidden unless you already applied to them; you can still show them.
    const [showFull, setShowFull] = useState(false);
    const fullCount = mentors.filter((m) => !m.accepting && !m.status).length;
    const shown = showFull ? mentors : mentors.filter((m) => m.accepting || m.status);

    const apply = (m: MentorCard) => {
        setBusy(m.id);
        router.post(route('mentorship.for-you.apply', m.id), { pitch: text }, { preserveScroll: true, onFinish: () => setBusy(null) });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Mentors for you', href: '/mentors/for-you' }]}>
            <Head title="Mentors for you" />
            <div className="mx-auto max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Find a mentor"
                    title="Mentors for you"
                    description="Vetted mentors ranked by how well they fit your idea: industry, the help you asked for, province and language. Apply to up to three at a time; when one says yes, the others are closed for you."
                />

                {flash?.status === 'applied' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300" role="status">
                        Application sent. Mentors reply within 7 days, and you get an email either way.
                    </p>
                )}
                {!mentor && (
                    <section id="your-applications" className="bg-card scroll-mt-20 space-y-3 rounded-xl border p-4" aria-labelledby="apps-h">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 id="apps-h" className="font-semibold">
                                Your applications
                            </h2>
                            <span className="text-sm font-medium">
                                {open} of {maxOpen} places used
                            </span>
                        </div>
                        <div className="grid grid-cols-3 gap-1.5" aria-hidden>
                            {Array.from({ length: maxOpen }, (_, i) => (
                                <span key={i} className={i < open ? 'bg-primary h-2 rounded-full' : 'bg-muted h-2 rounded-full'} />
                            ))}
                        </div>
                        {applications.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                No applications yet. Choose up to {maxOpen} mentors below and press Apply.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-lg border">
                                {applications.map((a) => (
                                    <li key={a.id} className="flex flex-wrap items-center gap-3 p-3 text-sm">
                                        <span className="min-w-0 flex-1">
                                            <Link href={a.href} className="block font-medium underline-offset-2 hover:underline">
                                                {a.mentor}
                                            </Link>
                                            <span className="text-muted-foreground text-xs">
                                                {a.status === 'waitlisted'
                                                    ? 'On the waitlist: this does not use one of your places'
                                                    : a.status === 'question'
                                                      ? 'The mentor asked a question: answer it below'
                                                      : `Waiting for a reply · ${a.daysLeft} ${a.daysLeft === 1 ? 'day' : 'days'} left`}
                                            </span>
                                        </span>
                                        {a.canWithdraw && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={async () =>
                                                    (await askConfirm(
                                                        `Withdraw your application to ${a.mentor}? The place frees up for another mentor.`,
                                                        { destructive: true },
                                                    )) && router.post(route('mentorship.requests.withdraw', a.id), {}, { preserveScroll: true })
                                                }
                                            >
                                                Withdraw
                                            </Button>
                                        )}
                                        {a.status === 'question' && a.question && (
                                            <div className="w-full space-y-2 rounded-lg bg-amber-50 p-3 text-amber-950 dark:bg-amber-950/40 dark:text-amber-300">
                                                <p className="text-sm">
                                                    <span className="font-medium">{a.mentor} asks: </span>
                                                    {a.question}
                                                </p>
                                                <label htmlFor={`answer-${a.id}`} className="sr-only">
                                                    Your answer to {a.mentor}
                                                </label>
                                                <textarea
                                                    id={`answer-${a.id}`}
                                                    rows={3}
                                                    maxLength={2000}
                                                    className="bg-background w-full rounded-md border p-2 text-base md:text-sm"
                                                    placeholder="Your answer"
                                                    value={answers[a.id] ?? ''}
                                                    onChange={(e) => setAnswers({ ...answers, [a.id]: e.target.value })}
                                                />
                                                <InputError message={errors.answer} />
                                                <Button size="sm" onClick={() => sendAnswer(a.id)} disabled={!(answers[a.id] ?? '').trim()}>
                                                    Send answer
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="text-muted-foreground text-xs">
                            Mentors reply within {replyDays} days. If one says no, or does not reply in time, you get an email and the place frees up
                            for another mentor. When one says yes, your other applications close.
                        </p>
                    </section>
                )}

                <section
                    className="bg-card flex flex-col items-start gap-3 rounded-xl border p-4 sm:flex-row sm:flex-wrap sm:gap-4"
                    aria-label="Your idea"
                >
                    <Lightbulb className="text-primary mt-0.5 hidden size-5 shrink-0 sm:block" aria-hidden />
                    <div className="w-full min-w-0 flex-1 space-y-1 sm:w-auto">
                        <p className="text-sm font-semibold">{team.idea ?? team.name}</p>
                        <p className="text-muted-foreground text-xs">
                            {team.sector ? `${label(team.sector)} · ` : ''}
                            {plural(open, 'open application')} of {maxOpen}
                        </p>
                    </div>
                    <Button variant="outline" size="sm" onClick={() => setShowPitch((s) => !s)} aria-expanded={showPitch}>
                        {showPitch ? 'Hide my message' : 'See or edit what mentors receive'}
                    </Button>
                    {showPitch && (
                        <div className="w-full space-y-1">
                            <label htmlFor="pitch" className="text-sm font-medium">
                                Message sent with each application
                            </label>
                            <textarea
                                id="pitch"
                                rows={5}
                                value={text}
                                onChange={(e) => setText(e.target.value)}
                                className="border-input bg-background w-full rounded-md border px-3 py-2 text-base md:text-sm"
                            />
                            <p className="text-muted-foreground text-xs">Written from your sign-up answers. At least 80 characters.</p>
                            <InputError message={errors.pitch} />
                        </div>
                    )}
                </section>

                <InputError message={errors.apply} />
                {/* S37 Once a mentor accepts, this page is about them: the list of other mentors is gone. */}
                {mentor && (
                    <section aria-labelledby="your-mentor-h" className="bg-card flex flex-col gap-3 rounded-2xl border p-4 md:p-5">
                        <p className="text-primary text-sm font-semibold">Your mentor</p>
                        <h2 id="your-mentor-h" className="text-xl font-semibold">
                            {mentor.name}
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            {mentor.headline ? `${mentor.headline} · ` : ''}Mentoring you since {mentor.since}. Your other applications were closed
                            and those mentors were told. You can look for another mentor only if this mentorship ends.
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild>
                                <Link href={`/messages?to=${mentor.userId}`}>Message {mentor.name.split(' ')[0]}</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={`/teams/${team.slug}`}>Plan, sessions and money</Link>
                            </Button>
                        </div>
                    </section>
                )}
                {!mentor && full && (
                    <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        All {maxOpen} places are in use. Wait for a reply, or withdraw one under Your applications.
                    </p>
                )}

                {mentor ? null : shown.length === 0 && !fullCount ? (
                    <EmptyState
                        icon={Users}
                        title="No mentors are taking teams yet"
                        description="New mentors are vetted every week. We will tell you when one matches your idea."
                    />
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2">
                        {shown.map((m) => (
                            <li key={m.id} className="bg-card flex flex-col gap-3 rounded-xl border p-4">
                                <div className="flex items-start gap-3">
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/mentors/${m.id}`} className="font-semibold hover:underline">
                                            {m.name}
                                        </Link>
                                        {m.headline && <p className="text-muted-foreground text-sm">{m.headline}</p>}
                                    </div>
                                    <Badge variant={m.match.score >= 60 ? 'success' : m.match.score >= 30 ? 'info' : 'neutral'}>
                                        {m.match.score}% match
                                    </Badge>
                                </div>
                                {m.match.reasons.length > 0 && (
                                    <ul className="space-y-1 text-sm">
                                        {m.match.reasons.map((r) => (
                                            <li key={r} className="flex items-center gap-2">
                                                <Sparkles className="text-primary size-3.5 shrink-0" aria-hidden /> {r}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <p className="text-muted-foreground flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                    {m.province && (
                                        <span className="inline-flex items-center gap-1">
                                            <MapPin className="size-3" aria-hidden /> {m.province}
                                        </span>
                                    )}
                                    {m.sectors.slice(0, 3).map((s) => (
                                        <span key={s}>{label(s)}</span>
                                    ))}
                                </p>
                                {m.offer && <p className="text-sm">Terms: {m.offer.summary}</p>}
                                <div className="mt-auto flex flex-wrap items-center gap-2 pt-1">
                                    {m.status && STATUS[m.status] ? (
                                        <Badge variant={m.status === 'accepted' ? 'success' : 'neutral'}>
                                            {m.status === 'open' && <Check className="size-3" aria-hidden />} {STATUS[m.status]}
                                        </Badge>
                                    ) : null}
                                    {m.canApply && (
                                        <Button size="sm" disabled={busy !== null} onClick={() => apply(m)}>
                                            {busy === m.id ? 'Sending…' : m.quick ? 'Apply' : 'Read terms and apply'}
                                        </Button>
                                    )}
                                    {!m.accepting && <span className="text-muted-foreground text-xs">Full for now</span>}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                {!mentor && fullCount > 0 && (
                    <p className="text-muted-foreground text-center text-sm">
                        {showFull
                            ? 'Mentors marked “Full for now” cannot take a new team until a place frees up.'
                            : `${fullCount} ${fullCount === 1 ? 'mentor is' : 'mentors are'} full right now and hidden.`}{' '}
                        <button
                            type="button"
                            className="text-primary inline-flex min-h-11 items-center underline"
                            onClick={() => setShowFull(!showFull)}
                        >
                            {showFull ? 'Hide full mentors' : 'Show them'}
                        </button>
                    </p>
                )}
                <p className="text-muted-foreground text-center text-sm">
                    Want to look wider?{' '}
                    <Link href="/mentors" className="text-primary underline">
                        Browse every mentor
                    </Link>
                </p>
            </div>
        </AppLayout>
    );
}
