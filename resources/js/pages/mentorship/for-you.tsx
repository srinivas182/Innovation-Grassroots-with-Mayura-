import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, Lightbulb, MapPin, Sparkles, Users } from 'lucide-react';
import { useState } from 'react';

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
    mentor: { name: string } | null;
    open: number;
    maxOpen: number;
    pitch: string;
}

const STATUS: Record<string, string> = {
    open: 'Applied',
    question: 'Mentor asked a question',
    waitlisted: 'On the waitlist',
    accepted: 'Your mentor',
    declined: 'Declined',
    withdrawn: 'Closed',
    expired: 'No reply in time',
};

/** S25 Part C Mentors that match the student's idea, best first, with one-click apply. */
export default function MentorsForYou({ team, mentors, mentor, open, maxOpen, pitch }: Props) {
    const { errors, flash } = usePage<{ errors: Record<string, string>; flash: { status?: string } }>().props;
    const [showPitch, setShowPitch] = useState(false);
    const [text, setText] = useState(pitch);
    const [busy, setBusy] = useState<number | null>(null);
    const full = open >= maxOpen;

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

                <section className="bg-card flex flex-wrap items-start gap-4 rounded-xl border p-4" aria-label="Your idea">
                    <Lightbulb className="text-primary mt-0.5 size-5 shrink-0" aria-hidden />
                    <div className="min-w-0 flex-1 space-y-1">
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

                {flash?.status === 'applied' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800" role="status">
                        Application sent. Mentors reply within 7 days; you will get a message.
                    </p>
                )}
                <InputError message={errors.apply} />
                {mentor && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">
                        {mentor.name} is your mentor.{' '}
                        <Link href={`/teams/${team.slug}`} className="underline">
                            Open your team
                        </Link>
                    </p>
                )}
                {!mentor && full && (
                    <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                        You have {maxOpen} open applications. Wait for a reply, or withdraw one on your{' '}
                        <Link href={`/teams/${team.slug}`} className="underline">
                            team page
                        </Link>
                        .
                    </p>
                )}

                {mentors.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title="No mentors are taking teams yet"
                        description="New mentors are vetted every week. We will tell you when one matches your idea."
                    />
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2">
                        {mentors.map((m) => (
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
