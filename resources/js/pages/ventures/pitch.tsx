import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, FileText, Plus, Sparkles, Trash2, Upload, Users } from 'lucide-react';
import { FormEventHandler } from 'react';

import { AiDraft } from '@/components/ai/ai-draft';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import { Textarea } from '@/components/ui/textarea';
import { rand } from '@/components/ventures/format';
import { type PrototypeStep } from '@/components/ventures/listing-card';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Option = { value: string; label: string };
type UseRow = { label: string; amount: number };
interface Props {
    venture: { slug: string; name: string; tagline: string | null };
    pitch: {
        sections: { key: string; label: string; value: string }[];
        dealType: string | null;
        amount: number | null;
        terms: Record<string, number>;
        useOfFunds: UseRow[];
        videos: string[];
        status: 'draft' | 'ready' | 'submitted' | 'listed' | 'returned' | 'rejected';
        deck: { name: string; url: string } | null;
    };
    dealTypes: Option[];
    readiness: { score: number; parts: { label: string; points: number; max: number }[] };
    readyScore: number;
    mentorship: {
        mentor: string | null;
        since: string | null;
        sessions: number;
        lastSession: string | null;
        messages: number;
        approvedToPitch: boolean;
    };
    fees: { listing_fee: number; success_fee_percent: number; investor_fee_percent: number };
    gaps: { id: number; output: string; kept: boolean; mine: boolean } | null;
    approval: { approved: string | null; requested: string | null };
    prototype: PrototypeStep[];
    prototypeLevels: Record<string, string>;
}

/** S19.1 Prototype steps for the venture passport; self-reported until our team checks them. */
function PrototypeSection({ venture, prototype, prototypeLevels }: Pick<Props, 'venture' | 'prototype' | 'prototypeLevels'>) {
    const form = useForm({ level: '3', users_tested: '', summary: '', media_url: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('ventures.prototype.store', venture.slug), { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <div className="space-y-4">
            <p className="text-muted-foreground text-sm">
                Investors see each step on your venture passport. Add a step each time the prototype moves forward. Our team checks it (for example on
                a video call) and marks it verified.
            </p>
            {prototype.length > 0 && (
                <ul className="space-y-2">
                    {prototype.map((p) => (
                        <li key={p.id} className="flex items-start gap-2 rounded-lg border p-3 text-sm">
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">
                                    Level {p.level}: {p.label}{' '}
                                    <Badge variant={p.verified ? 'success' : 'neutral'}>{p.verified ? 'Verified' : 'Self-reported'}</Badge>
                                </p>
                                {p.usersTested > 0 && <p className="text-muted-foreground text-xs">Tested with {p.usersTested} people</p>}
                                <p className="mt-1">{p.summary}</p>
                            </div>
                            {!p.verified && (
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    aria-label="Remove this step"
                                    onClick={() => router.delete(route('ventures.prototype.destroy', [venture.slug, p.id]), { preserveScroll: true })}
                                >
                                    <Trash2 />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <form onSubmit={submit} className="grid items-start gap-3 sm:grid-cols-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="proto-level">How far is it?</Label>
                    <select
                        id="proto-level"
                        className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                        value={form.data.level}
                        onChange={(e) => form.setData('level', e.target.value)}
                    >
                        {Object.entries(prototypeLevels).map(([value, label]) => (
                            <option key={value} value={value}>
                                {value}. {label}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="proto-users">People who tested it</Label>
                    <Input
                        id="proto-users"
                        type="number"
                        min={0}
                        value={form.data.users_tested}
                        onChange={(e) => form.setData('users_tested', e.target.value)}
                    />
                </div>
                <div className="grid gap-1.5 sm:col-span-2">
                    <Label htmlFor="proto-summary">What you built and what you learnt</Label>
                    <Textarea id="proto-summary" rows={3} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                    <InputError message={form.errors.summary} />
                </div>
                <div className="grid gap-1.5 sm:col-span-2">
                    <Label htmlFor="proto-media">Photo or video link (optional)</Label>
                    <Input
                        id="proto-media"
                        type="url"
                        placeholder="https://"
                        value={form.data.media_url}
                        onChange={(e) => form.setData('media_url', e.target.value)}
                    />
                    <InputError message={form.errors.media_url} />
                </div>
                <div className="sm:col-span-2">
                    <Button type="submit" disabled={form.processing}>
                        <Plus /> Add this step
                    </Button>
                </div>
            </form>
        </div>
    );
}

const HINTS: Record<string, string> = {
    story: 'Why you started and why you care. Two or three sentences.',
    problem: 'Who has the problem, how often, and what it costs them.',
    solution: 'What you do, in plain words. What makes it better than what people use today?',
    market: 'How many customers could you reach in South Africa, and who pays?',
    business_model: 'How you make money on each sale, and your price.',
    team: 'Who is on the team and why you can do this.',
    traction: 'Sales, users, pilots, letters of intent: real numbers.',
};

const TERM_FIELDS: Record<string, { key: string; label: string; suffix?: string; prefix?: string }[]> = {
    equity: [
        { key: 'equity_percent', label: 'Equity offered', suffix: '%' },
        { key: 'pre_money_valuation', label: 'Pre-money valuation', prefix: 'R' },
    ],
    crowdfunding: [
        { key: 'equity_percent', label: 'Equity offered', suffix: '%' },
        { key: 'minimum_ticket', label: 'Minimum investment', prefix: 'R' },
    ],
    convertible_note: [
        { key: 'discount_percent', label: 'Discount', suffix: '%' },
        { key: 'valuation_cap', label: 'Valuation cap', prefix: 'R' },
        { key: 'interest_percent', label: 'Interest per year', suffix: '%' },
        { key: 'maturity_months', label: 'Maturity', suffix: 'months' },
    ],
    revenue_share: [
        { key: 'revenue_share_percent', label: 'Share of monthly revenue', suffix: '%' },
        { key: 'repayment_cap_multiple', label: 'Repayment cap', suffix: '× amount' },
    ],
};

function StorySection({ venture, pitch }: Pick<Props, 'venture' | 'pitch'>) {
    const form = useForm<Record<string, string>>(Object.fromEntries(pitch.sections.map((s) => [s.key, s.value])));
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.patch(route('ventures.pitch.story', venture.slug), { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="space-y-4">
            {pitch.sections.map((s) => (
                <div key={s.key} className="grid gap-1.5">
                    <Label htmlFor={s.key}>{s.label}</Label>
                    <p className="text-muted-foreground text-xs">{HINTS[s.key]}</p>
                    <Textarea id={s.key} rows={3} maxLength={4000} value={form.data[s.key]} onChange={(e) => form.setData(s.key, e.target.value)} />
                    <InputError message={form.errors[s.key]} />
                </div>
            ))}
            <Button type="submit" disabled={form.processing}>
                Save story
            </Button>
        </form>
    );
}

function DealSection({ venture, pitch, dealTypes, fees }: Pick<Props, 'venture' | 'pitch' | 'dealTypes' | 'fees'>) {
    const form = useForm<{ deal_type: string; amount: number | ''; terms: Record<string, number | ''>; use_of_funds: UseRow[] }>({
        deal_type: pitch.dealType ?? 'equity',
        amount: pitch.amount ?? '',
        terms: pitch.terms ?? {},
        use_of_funds: pitch.useOfFunds.length > 0 ? pitch.useOfFunds : [{ label: '', amount: 0 }],
    });
    const errors = form.errors as Record<string, string>;
    const total = form.data.use_of_funds.reduce((s, u) => s + (Number(u.amount) || 0), 0);
    const amount = Number(form.data.amount) || 0;
    const successFee = Math.round((amount * fees.success_fee_percent) / 100);
    const setUse = (i: number, patch: Partial<UseRow>) =>
        form.setData(
            'use_of_funds',
            form.data.use_of_funds.map((u, j) => (j === i ? { ...u, ...patch } : u)),
        );
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.patch(route('ventures.pitch.deal', venture.slug), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">Deal type</legend>
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    {dealTypes.map((t) => (
                        <Button
                            key={t.value}
                            type="button"
                            variant={form.data.deal_type === t.value ? 'default' : 'outline'}
                            aria-pressed={form.data.deal_type === t.value}
                            onClick={() => form.setData({ ...form.data, deal_type: t.value, terms: {} })}
                        >
                            {t.label}
                        </Button>
                    ))}
                </div>
            </fieldset>
            <div className="grid gap-1.5 sm:max-w-xs">
                <Label htmlFor="amount">{form.data.deal_type === 'crowdfunding' ? 'Target amount (R)' : 'Amount you are raising (R)'}</Label>
                <Input
                    id="amount"
                    type="number"
                    min={1000}
                    inputMode="numeric"
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value === '' ? '' : Number(e.target.value))}
                />
                <InputError message={errors.amount} />
            </div>
            <div className="grid items-start gap-4 sm:grid-cols-2">
                {TERM_FIELDS[form.data.deal_type].map((f) => (
                    <div key={f.key} className="grid gap-1.5">
                        <Label htmlFor={f.key}>
                            {f.label} {f.suffix && <span className="text-muted-foreground">({f.suffix})</span>}
                            {f.prefix && <span className="text-muted-foreground">({f.prefix})</span>}
                        </Label>
                        <Input
                            id={f.key}
                            type="number"
                            step="any"
                            inputMode="decimal"
                            value={form.data.terms[f.key] ?? ''}
                            onChange={(e) =>
                                form.setData('terms', { ...form.data.terms, [f.key]: e.target.value === '' ? '' : Number(e.target.value) })
                            }
                        />
                        <InputError message={errors[`terms.${f.key}`]} />
                    </div>
                ))}
            </div>
            <fieldset className="space-y-2">
                <legend className="text-sm font-medium">Use of funds</legend>
                {form.data.use_of_funds.map((u, i) => (
                    <div key={i} className="grid grid-cols-[1fr_140px_auto] gap-2">
                        <Input
                            aria-label="What for"
                            placeholder="e.g. Cold-room equipment"
                            value={u.label}
                            onChange={(e) => setUse(i, { label: e.target.value })}
                        />
                        <Input
                            aria-label="Amount in rand"
                            type="number"
                            inputMode="numeric"
                            value={u.amount || ''}
                            onChange={(e) => setUse(i, { amount: Number(e.target.value) })}
                        />
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label="Remove"
                            onClick={() =>
                                form.setData(
                                    'use_of_funds',
                                    form.data.use_of_funds.filter((_, j) => j !== i),
                                )
                            }
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => form.setData('use_of_funds', [...form.data.use_of_funds, { label: '', amount: 0 }])}
                    >
                        <Plus className="size-4" /> Add item
                    </Button>
                    <span
                        className={total === amount ? 'text-sm text-emerald-700 dark:text-emerald-300' : 'text-sm text-amber-700 dark:text-amber-300'}
                    >
                        {rand(total)} of {rand(amount)}
                    </span>
                </div>
                <InputError message={errors.use_of_funds} />
            </fieldset>
            <div className="bg-surface rounded-lg border p-3 text-sm">
                <p className="font-medium">Platform fees, shown up front</p>
                <p className="text-muted-foreground">
                    Listing: {fees.listing_fee === 0 ? 'free' : rand(fees.listing_fee)} · Success fee: {fees.success_fee_percent}% of funds raised
                    {amount > 0 && ` (${rand(successFee)} if you raise the full amount)`} · Investor fee: {fees.investor_fee_percent}%
                </p>
            </div>
            <Button type="submit" disabled={form.processing}>
                Save deal
            </Button>
        </form>
    );
}

function MediaSection({ venture, pitch }: Pick<Props, 'venture' | 'pitch'>) {
    const deck = useForm<{ deck: File | null }>({ deck: null });
    const videos = useForm<{ videos: string[] }>({ videos: pitch.videos });
    const errors = videos.errors as Record<string, string>;

    return (
        <div className="space-y-6">
            <div className="space-y-2">
                <h3 className="font-medium">Pitch deck (PDF)</h3>
                {pitch.deck && (
                    <a href={pitch.deck.url} className="text-primary inline-flex items-center gap-2 text-sm underline">
                        <FileText className="size-4" aria-hidden /> {pitch.deck.name}
                    </a>
                )}
                <label className="hover:bg-muted flex min-h-11 w-fit cursor-pointer items-center gap-2 rounded-md border px-4 text-sm font-medium">
                    <Upload className="size-4" aria-hidden /> {pitch.deck ? 'Replace deck' : 'Upload deck'}
                    <input
                        type="file"
                        accept=".pdf"
                        className="sr-only"
                        onChange={(e) => {
                            const file = e.target.files?.[0];
                            if (!file) return;
                            deck.transform(() => ({ deck: file }));
                            deck.post(route('ventures.pitch.deck', venture.slug), { forceFormData: true, preserveScroll: true });
                        }}
                    />
                </label>
                <InputError message={deck.errors.deck} />
            </div>
            <form
                className="space-y-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    videos.patch(route('ventures.pitch.videos', venture.slug), { preserveScroll: true });
                }}
            >
                <h3 className="font-medium">Short videos (up to 3, YouTube or Vimeo)</h3>
                {videos.data.videos.map((v, i) => (
                    <div key={i} className="flex gap-2">
                        <Input
                            aria-label={`Video ${i + 1}`}
                            type="url"
                            placeholder="https://youtu.be/…"
                            value={v}
                            onChange={(e) =>
                                videos.setData(
                                    'videos',
                                    videos.data.videos.map((x, j) => (j === i ? e.target.value : x)),
                                )
                            }
                        />
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label="Remove video"
                            onClick={() =>
                                videos.setData(
                                    'videos',
                                    videos.data.videos.filter((_, j) => j !== i),
                                )
                            }
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
                {Object.entries(errors).map(([k, m]) => (
                    <InputError key={k} message={m} />
                ))}
                <div className="flex gap-2">
                    {videos.data.videos.length < 3 && (
                        <Button type="button" size="sm" variant="outline" onClick={() => videos.setData('videos', [...videos.data.videos, ''])}>
                            <Plus className="size-4" /> Add video
                        </Button>
                    )}
                    <Button type="submit" size="sm" disabled={videos.processing}>
                        Save videos
                    </Button>
                </div>
            </form>
        </div>
    );
}

const PITCH_STATUS: Record<string, string> = {
    draft: 'Draft',
    ready: 'Ready to submit',
    submitted: 'In due diligence',
    listed: 'Listed for investors',
    returned: 'Returned with feedback',
    rejected: 'Not accepted',
};

export default function PitchBuilder(props: Props) {
    const { venture, pitch, readiness, readyScore, mentorship } = props;
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: venture.name, href: `/ventures/${venture.slug}/pitch` },
            ]}
        >
            <Head title={`Pitch · ${venture.name}`} />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Pitch builder"
                    title={venture.name}
                    description={venture.tagline ?? undefined}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant={['ready', 'listed'].includes(pitch.status) ? 'success' : pitch.status === 'returned' ? 'warning' : 'neutral'}
                            >
                                {PITCH_STATUS[pitch.status] ?? 'Draft'}
                            </Badge>
                            <Button asChild size="sm" variant="outline">
                                <Link href={`/ventures/${venture.slug}/preview`}>Preview listing</Link>
                            </Button>
                        </div>
                    }
                />
                <VentureTabs slug={venture.slug} current="pitch" />
                <a href="#readiness-h" className="bg-navy flex items-center justify-between rounded-xl px-4 py-3 text-white lg:hidden">
                    <span className="text-sm">Readiness score</span>
                    <span className="font-display text-xl font-semibold">
                        {readiness.score}
                        <span className="text-sm text-white/60">/100</span>
                    </span>
                </a>
                {flash?.status && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                <div className="grid gap-6 lg:grid-cols-[1fr_300px]">
                    <div className="space-y-6">
                        <section className="bg-card rounded-xl border p-4 md:p-6">
                            <h2 className="mb-4 text-lg font-semibold">Story</h2>
                            <StorySection venture={venture} pitch={pitch} />
                        </section>
                        <section className="bg-card rounded-xl border p-4 md:p-6">
                            <h2 className="mb-4 text-lg font-semibold">Deal and terms</h2>
                            <DealSection {...props} />
                        </section>
                        <section className="bg-card rounded-xl border p-4 md:p-6">
                            <h2 className="mb-4 text-lg font-semibold">Deck and videos</h2>
                            <MediaSection venture={venture} pitch={pitch} />
                        </section>
                        <section className="bg-card rounded-xl border p-4 md:p-6">
                            <h2 className="mb-4 text-lg font-semibold">Prototype</h2>
                            <PrototypeSection venture={venture} prototype={props.prototype} prototypeLevels={props.prototypeLevels} />
                        </section>
                    </div>
                    <aside className="space-y-4 lg:sticky lg:top-4 lg:self-start">
                        <section className="bg-navy rounded-xl p-4 text-white" aria-labelledby="readiness-h">
                            <h2 id="readiness-h" className="text-xs font-semibold tracking-wider text-white/70 uppercase">
                                Readiness score
                            </h2>
                            <p className="font-display mt-1 text-4xl font-semibold">
                                {readiness.score}
                                <span className="text-lg text-white/60">/100</span>
                            </p>
                            <ul className="mt-3 space-y-1.5 text-sm">
                                {readiness.parts.map((p) => (
                                    <li key={p.label} className="flex items-center gap-2">
                                        {p.points === p.max ? (
                                            <CheckCircle2 className="text-amber size-4 shrink-0" aria-hidden />
                                        ) : (
                                            <Circle className="size-4 shrink-0 text-white/40" aria-hidden />
                                        )}
                                        <span className="flex-1">{p.label}</span>
                                        <span className="text-white/70">
                                            {p.points}/{p.max}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                        <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            {props.gaps ? (
                                <>
                                    <p className="flex items-center gap-1 font-semibold">
                                        <Sparkles className="size-4" aria-hidden /> How to raise your score
                                    </p>
                                    <AiDraft
                                        key={props.gaps.id}
                                        id={props.gaps.id}
                                        text={props.gaps.output}
                                        kept={props.gaps.kept}
                                        canDecide={props.gaps.mine}
                                        label="AI suggestions, only for your team. Edit them and check them with your mentor."
                                    />
                                    {props.gaps.kept && readiness.score < 100 && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => router.post(route('ventures.pitch.gaps', venture.slug), {}, { preserveScroll: true })}
                                        >
                                            <Sparkles className="size-4" /> Explain my gaps again
                                        </Button>
                                    )}
                                </>
                            ) : (
                                readiness.score < 100 && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="w-full"
                                        onClick={() => router.post(route('ventures.pitch.gaps', venture.slug), {}, { preserveScroll: true })}
                                    >
                                        <Sparkles className="size-4" /> Explain my gaps
                                    </Button>
                                )
                            )}
                        </section>
                        <section className="bg-card space-y-2 rounded-xl border p-4 text-sm" aria-labelledby="mentor-h">
                            <h2 id="mentor-h" className="flex items-center gap-2 font-semibold">
                                <Users className="size-4" aria-hidden /> Mentorship history
                            </h2>
                            {mentorship.sessions === 0 ? (
                                <p className="text-muted-foreground">
                                    No mentor sessions yet. Sessions are added automatically once you work with a mentor, and only your mentor can
                                    approve you to pitch.
                                </p>
                            ) : (
                                <p>
                                    {mentorship.sessions} sessions with {mentorship.mentor}. Last: {mentorship.lastSession}
                                </p>
                            )}
                        </section>
                        {['ready', 'returned'].includes(pitch.status) &&
                            (props.approval.approved ? (
                                <div className="space-y-2">
                                    <p className="rounded-lg bg-emerald-50 p-2 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                                        Your mentor approved this pitch on {props.approval.approved}.
                                    </p>
                                    <Button asChild className="w-full">
                                        <Link href={`/ventures/${venture.slug}/review`}>Submit for due diligence</Link>
                                    </Button>
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    <p className="text-muted-foreground text-xs">
                                        Your mentor must approve the pitch before it goes to due diligence.
                                    </p>
                                    <Button
                                        className="w-full"
                                        onClick={() => router.post(route('ventures.approval.request', venture.slug), {}, { preserveScroll: true })}
                                    >
                                        {props.approval.requested ? `Asked on ${props.approval.requested}: ask again` : 'Ask my mentor to approve'}
                                    </Button>
                                    <InputError message={errors.approval} />
                                    {flash?.status === 'approval-requested' && (
                                        <p className="text-sm text-green-700 dark:text-green-300">Your mentor has been asked.</p>
                                    )}
                                </div>
                            ))}
                        {pitch.status === 'draft' && (
                            <div className="space-y-2">
                                <ProgressBar
                                    value={Math.min(100, Math.round((readiness.score / readyScore) * 100))}
                                    label={`Ready at ${readyScore}`}
                                />
                                <Button
                                    className="w-full"
                                    onClick={() => router.post(route('ventures.pitch.ready', venture.slug), {}, { preserveScroll: true })}
                                >
                                    Mark ready for mentor review
                                </Button>
                                <InputError message={errors.ready} />
                            </div>
                        )}
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
