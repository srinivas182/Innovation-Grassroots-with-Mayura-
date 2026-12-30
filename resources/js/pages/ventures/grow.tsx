import { Head, Link, router, useForm } from '@inertiajs/react';
import { BadgeCheck, Building2, Check, CircleDashed, Handshake, Lock, Megaphone, Sprout, TrendingUp } from 'lucide-react';
import { type ComponentType, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

interface Stage {
    key: 'pitching' | 'market' | 'incubation' | 'commercialisation' | 'referrals';
    title: string;
    status: 'locked' | 'to_do' | 'in_progress' | 'done';
    done: { label: string; done: boolean }[];
}

interface Intake {
    id: number;
    title: string;
    description: string;
    organisation: string;
    closes: string | null;
    seats: number | null;
    sectors: string[];
    fits: boolean;
    application: { id: number; status: string; label: string; note: string | null } | null;
}

interface Traction {
    month: string;
    label: string;
    customers: number;
    revenue: number;
    jobs: number;
}

interface Referral {
    id: number;
    kind: string;
    need: string;
    status: string;
    statusLabel: string;
    partner: string | null;
    contact: string | null;
    hqNote: string | null;
    outcome: string | null;
    asked: string;
}

interface Props {
    venture: { slug: string; name: string; status: string };
    approved: boolean;
    documentsVerified: boolean;
    stages: Stage[];
    intakes: Intake[];
    traction: Traction[];
    referrals: Referral[];
    referralKinds: Record<string, string>;
    teamSlug: string | null;
}

/** The five stages, each with its own colour from the brand palette (the same order as the journey on the website). */
const LOOK: Record<Stage['key'], { icon: ComponentType<{ className?: string }>; tint: string; dot: string; who: string }> = {
    pitching: { icon: Megaphone, tint: 'bg-[#FFF4DA] dark:bg-amber-950/30', dot: 'bg-[#F7B32B] text-[#10233A]', who: 'You, your mentor and HQ' },
    market: { icon: Building2, tint: 'bg-[#FCE8EF] dark:bg-pink-950/30', dot: 'bg-[#D6336C] text-white', who: 'Investors, corporates and buyers' },
    incubation: { icon: Sprout, tint: 'bg-[#EAF2FE] dark:bg-sky-950/30', dot: 'bg-[#2F80ED] text-white', who: 'Incubators and HQ' },
    commercialisation: {
        icon: TrendingUp,
        tint: 'bg-[#E9F7F0] dark:bg-emerald-950/30',
        dot: 'bg-[#1FA971] text-white',
        who: 'You and your customers',
    },
    referrals: { icon: Handshake, tint: 'bg-slate-100 dark:bg-slate-900', dot: 'bg-[#10233A] text-white', who: 'HQ and partners' },
};

const STATUS: Record<Stage['status'], string> = { locked: 'Opens after HQ approval', to_do: 'Not started', in_progress: 'In progress', done: 'Done' };

/**
 * S60 Minutes of 30 Dec, point 9: what a venture does after registration. Pitching first; once HQ approves the venture,
 * market access, incubation, commercialisation and referral support open together.
 */
export default function Grow({ venture, approved, documentsVerified, stages, intakes, traction, referrals, referralKinds, teamSlug }: Props) {
    const doneCount = stages.filter((s) => s.status === 'done').length;
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: venture.name, href: `/ventures/${venture.slug}/grow` },
            ]}
        >
            <Head title={`Grow · ${venture.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="After registration"
                    title={`Grow ${venture.name}`}
                    description="Five stages. Pitching comes first; once HQ approves your venture, the other four open together, so you can work on several at once."
                />
                <VentureTabs slug={venture.slug} current="grow" />

                <section aria-label="Your progress" className="rounded-2xl bg-[#10233A] p-4 text-white">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <p className="font-display text-lg font-semibold">
                            {doneCount} of {stages.length} stages done
                        </p>
                        {!approved && <p className="text-sm text-[#FFD77A]">Finish pitching and get HQ’s approval to open the rest.</p>}
                    </div>
                    <ol className="mt-3 grid grid-cols-5 gap-1.5">
                        {stages.map((s) => (
                            <li key={s.key}>
                                <a href={`#${s.key}`} className="block">
                                    <span
                                        className={cn(
                                            'block h-2 rounded-full',
                                            s.status === 'done' ? 'bg-[#1FA971]' : s.status === 'in_progress' ? 'bg-[#F7B32B]' : 'bg-white/20',
                                        )}
                                    />
                                    <span className="mt-1 block truncate text-[11px] text-slate-300">{s.title}</span>
                                </a>
                            </li>
                        ))}
                    </ol>
                </section>

                {stages.map((s) => (
                    <StageCard key={s.key} stage={s}>
                        {s.key === 'pitching' && (
                            <div className="flex flex-wrap gap-2">
                                <Button asChild size="sm" variant={s.status === 'done' ? 'outline' : 'default'}>
                                    <Link href={`/ventures/${venture.slug}/pitch`}>
                                        {s.status === 'done' ? 'Open your pitch' : 'Work on your pitch'}
                                    </Link>
                                </Button>
                                <Button asChild size="sm" variant="outline">
                                    <Link href={`/ventures/${venture.slug}/review`}>HQ review</Link>
                                </Button>
                            </div>
                        )}
                        {s.key === 'market' && s.status !== 'locked' && (
                            <div className="flex flex-wrap gap-2">
                                {teamSlug && (
                                    <Button asChild size="sm">
                                        <Link href={`/teams/${teamSlug}/workspace/market`}>Investors and idea buyers</Link>
                                    </Button>
                                )}
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/challenges">Corporate challenges</Link>
                                </Button>
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/pilots">Pilots</Link>
                                </Button>
                                <Button asChild size="sm" variant="outline">
                                    <Link href={`/ventures/${venture.slug}/supplier`}>Supplier pack</Link>
                                </Button>
                            </div>
                        )}
                        {s.key === 'incubation' && s.status !== 'locked' && <Incubation slug={venture.slug} intakes={intakes} />}
                        {s.key === 'commercialisation' && s.status !== 'locked' && (
                            <Commercialisation slug={venture.slug} traction={traction} documentsVerified={documentsVerified} />
                        )}
                        {s.key === 'referrals' && s.status !== 'locked' && (
                            <Referrals slug={venture.slug} referrals={referrals} kinds={referralKinds} />
                        )}
                    </StageCard>
                ))}
            </div>
        </AppLayout>
    );
}

function StageCard({ stage, children }: { stage: Stage; children: React.ReactNode }) {
    const look = LOOK[stage.key];
    const Icon = look.icon;
    const locked = stage.status === 'locked';
    return (
        <section
            id={stage.key}
            aria-labelledby={`h-${stage.key}`}
            className={cn('scroll-mt-20 space-y-3 rounded-2xl p-4', look.tint, locked && 'opacity-80')}
        >
            <div className="flex items-start gap-3">
                <span className={cn('grid size-11 shrink-0 place-items-center rounded-full', look.dot)}>
                    {locked ? <Lock className="size-5" aria-hidden="true" /> : <Icon className="size-5" aria-hidden="true" />}
                </span>
                <div className="min-w-0 flex-1">
                    <h2 id={`h-${stage.key}`} className="font-display text-lg font-semibold">
                        {stage.title}
                    </h2>
                    <p className="text-muted-foreground text-xs">With: {look.who}</p>
                </div>
                <span
                    className={cn(
                        'rounded-full px-2.5 py-1 text-xs font-semibold',
                        stage.status === 'done'
                            ? 'bg-[#0B5F46] text-white'
                            : stage.status === 'in_progress'
                              ? 'bg-[#F7B32B] text-[#10233A]'
                              : 'bg-white/80 dark:bg-slate-800',
                    )}
                >
                    {STATUS[stage.status]}
                </span>
            </div>
            <ul className="space-y-1 text-sm">
                {stage.done.map((d) => (
                    <li key={d.label} className="flex items-start gap-2">
                        {d.done ? (
                            <Check className="mt-0.5 size-4 shrink-0 text-[#0B5F46] dark:text-emerald-300" aria-label="Done" />
                        ) : (
                            <CircleDashed className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-label="Not yet" />
                        )}
                        {d.label}
                    </li>
                ))}
            </ul>
            {children}
        </section>
    );
}

function Incubation({ slug, intakes }: { slug: string; intakes: Intake[] }) {
    if (intakes.length === 0) {
        return (
            <p className="rounded-xl bg-white/70 p-3 text-sm dark:bg-slate-900">
                No incubator has an open intake right now. You will be told when one opens.
            </p>
        );
    }
    return (
        <ul className="space-y-2">
            {intakes.map((i) => (
                <IntakeRow key={i.id} slug={slug} intake={i} />
            ))}
        </ul>
    );
}

function IntakeRow({ slug, intake }: { slug: string; intake: Intake }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ motivation: '' });
    const a = intake.application;
    return (
        <li className="space-y-2 rounded-xl bg-white p-3 text-sm dark:bg-slate-900">
            <div className="flex flex-wrap items-baseline gap-2">
                <strong className="flex-1">{intake.title}</strong>
                {intake.fits && <span className="rounded-full bg-[#E9F7F0] px-2 py-0.5 text-xs font-medium text-[#0B5F46]">Fits your sector</span>}
            </div>
            <p className="text-muted-foreground text-xs">
                {intake.organisation}
                {intake.closes ? ` · closes ${intake.closes}` : ''}
                {intake.seats ? ` · ${intake.seats} places` : ''}
                {intake.sectors.length > 0 ? ` · ${intake.sectors.join(', ')}` : ''}
            </p>
            <p>{intake.description}</p>
            {a && a.status !== 'withdrawn' ? (
                <div className="flex flex-wrap items-center gap-2">
                    <span
                        className={cn(
                            'rounded-full px-2.5 py-1 text-xs font-semibold',
                            a.status === 'accepted' ? 'bg-[#0B5F46] text-white' : 'bg-slate-100 dark:bg-slate-800',
                        )}
                    >
                        {a.label}
                    </span>
                    {a.note && <span className="text-muted-foreground text-xs">“{a.note}”</span>}
                    {a.status === 'applied' && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => router.post(route('ventures.grow.withdraw', [slug, a.id]), {}, { preserveScroll: true })}
                        >
                            Withdraw
                        </Button>
                    )}
                </div>
            ) : open ? (
                <form
                    className="space-y-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('ventures.grow.apply', [slug, intake.id]), { preserveScroll: true });
                    }}
                >
                    <label className="block space-y-1">
                        <span className="font-medium">Why this programme, and what do you want from it?</span>
                        <Textarea rows={3} value={form.data.motivation} onChange={(e) => form.setData('motivation', e.target.value)} />
                    </label>
                    <InputError message={form.errors.motivation} />
                    <p className="text-muted-foreground text-xs">
                        The incubator also sees your venture passport (pitch, prototype and mentor record).
                    </p>
                    <Button type="submit" size="sm" disabled={form.processing}>
                        Send application
                    </Button>
                </form>
            ) : (
                <Button size="sm" onClick={() => setOpen(true)}>
                    Apply
                </Button>
            )}
        </li>
    );
}

function Commercialisation({ slug, traction, documentsVerified }: { slug: string; traction: Traction[]; documentsVerified: boolean }) {
    const zar = useMoney();
    const last = new Date();
    const form = useForm({
        month: `${last.getFullYear()}-${String(last.getMonth() + 1).padStart(2, '0')}`,
        customers: '',
        revenue: '',
        jobs: '',
        note: '',
    });
    const max = Math.max(1, ...traction.map((t) => t.revenue));
    return (
        <div className="space-y-3">
            {traction.length > 0 && (
                <figure className="rounded-xl bg-white p-3 dark:bg-slate-900">
                    <figcaption className="text-xs font-medium">Sales per month</figcaption>
                    <div
                        className="mt-2 flex h-28 items-end gap-1.5"
                        role="img"
                        aria-label={traction.map((t) => `${t.label}: ${zar(t.revenue)}`).join(', ')}
                    >
                        {traction.map((t, i) => (
                            <div key={t.month} className="flex flex-1 flex-col items-center gap-1">
                                <div
                                    className={cn('w-full rounded-t-md', i === traction.length - 1 ? 'bg-[#F7B32B]' : 'bg-[#1FA971]')}
                                    style={{ height: `${Math.max(4, (t.revenue / max) * 96)}px` }}
                                    title={`${t.label}: ${zar(t.revenue)}`}
                                />
                                <span className="text-muted-foreground text-[10px]">{t.label.split(' ')[0]}</span>
                            </div>
                        ))}
                    </div>
                    <p className="text-muted-foreground mt-2 text-xs">
                        Latest: {zar(traction[traction.length - 1].revenue)} from {traction[traction.length - 1].customers} customers,{' '}
                        {traction[traction.length - 1].jobs} jobs.
                    </p>
                </figure>
            )}
            <form
                className="grid gap-2 rounded-xl bg-white p-3 sm:grid-cols-4 dark:bg-slate-900"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(route('ventures.grow.traction', slug), {
                        preserveScroll: true,
                        onSuccess: () => form.reset('customers', 'revenue', 'jobs', 'note'),
                    });
                }}
            >
                <p className="font-medium sm:col-span-4">Report a month</p>
                {(
                    [
                        ['month', 'Month', 'month'],
                        ['customers', 'Customers', 'number'],
                        ['revenue', 'Sales (R)', 'number'],
                        ['jobs', 'Jobs', 'number'],
                    ] as const
                ).map(([key, label, type]) => (
                    <label key={key} className="space-y-1 text-sm">
                        <span>{label}</span>
                        <Input
                            type={type}
                            min={type === 'number' ? 0 : undefined}
                            value={form.data[key]}
                            onChange={(e) => form.setData(key, e.target.value)}
                        />
                        <InputError message={form.errors[key]} />
                    </label>
                ))}
                <div className="sm:col-span-4">
                    <Button type="submit" size="sm" disabled={form.processing}>
                        Save month
                    </Button>
                </div>
            </form>
            <p className="rounded-xl bg-white/70 p-3 text-sm dark:bg-slate-900">
                {documentsVerified ? (
                    <>
                        <BadgeCheck className="mr-1 inline size-4 text-[#0B5F46]" aria-hidden="true" />
                        Your documents are verified by HQ, so you can apply for funding.{' '}
                        <Link href="/funding" className="font-medium underline">
                            Open the Funding Hub
                        </Link>
                    </>
                ) : (
                    'Funding applications open once HQ has verified all your company documents (Details → Documents).'
                )}
            </p>
        </div>
    );
}

function Referrals({ slug, referrals, kinds }: { slug: string; referrals: Referral[]; kinds: Record<string, string> }) {
    const form = useForm({ kind: 'banking', need: '' });
    return (
        <div className="space-y-3">
            {referrals.length > 0 && (
                <ul className="space-y-2">
                    {referrals.map((r) => (
                        <ReferralRow key={r.id} slug={slug} r={r} />
                    ))}
                </ul>
            )}
            <form
                className="space-y-2 rounded-xl bg-white p-3 dark:bg-slate-900"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(route('ventures.grow.refer', slug), { preserveScroll: true, onSuccess: () => form.reset('need') });
                }}
            >
                <p className="font-medium">Ask HQ for a referral</p>
                <label className="block space-y-1 text-sm">
                    <span>What kind of help?</span>
                    <select
                        className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                        value={form.data.kind}
                        onChange={(e) => form.setData('kind', e.target.value)}
                    >
                        {Object.entries(kinds).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="block space-y-1 text-sm">
                    <span>What do you need?</span>
                    <Textarea
                        rows={2}
                        placeholder="e.g. A business account that accepts card payments at markets"
                        value={form.data.need}
                        onChange={(e) => form.setData('need', e.target.value)}
                    />
                </label>
                <InputError message={form.errors.need} />
                <Button type="submit" size="sm" disabled={form.processing}>
                    Send to HQ
                </Button>
            </form>
        </div>
    );
}

function ReferralRow({ slug, r }: { slug: string; r: Referral }) {
    const [note, setNote] = useState('');
    const send = (helped: boolean) => router.post(route('ventures.grow.outcome', [slug, r.id]), { helped, outcome: note }, { preserveScroll: true });
    return (
        <li className="space-y-1.5 rounded-xl bg-white p-3 text-sm dark:bg-slate-900">
            <div className="flex flex-wrap items-baseline gap-2">
                <strong className="flex-1">{r.kind}</strong>
                <span
                    className={cn(
                        'rounded-full px-2.5 py-1 text-xs font-semibold',
                        r.status === 'helped' ? 'bg-[#0B5F46] text-white' : 'bg-slate-100 dark:bg-slate-800',
                    )}
                >
                    {r.statusLabel}
                </span>
            </div>
            <p className="text-muted-foreground text-xs">
                Asked {r.asked}: {r.need}
            </p>
            {r.partner && (
                <p>
                    Contact <strong>{r.partner}</strong>
                    {r.contact ? ` (${r.contact})` : ''}.{r.hqNote ? ` ${r.hqNote}` : ''}
                </p>
            )}
            {r.outcome && <p className="text-muted-foreground text-xs">Outcome: {r.outcome}</p>}
            {r.status === 'referred' && (
                <div className="flex flex-wrap items-center gap-2">
                    <Input
                        className="min-w-48 flex-1"
                        placeholder="How did it go? (optional)"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <Button size="sm" onClick={() => send(true)}>
                        It helped
                    </Button>
                    <Button size="sm" variant="outline" onClick={() => send(false)}>
                        It did not help
                    </Button>
                </div>
            )}
        </li>
    );
}
