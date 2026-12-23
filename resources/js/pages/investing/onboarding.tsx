import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, CheckCircle2, XCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import { ChipPicker } from '@/components/chip-picker';
import { IndustryPicker } from '@/components/industry-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { FormSteps } from '@/components/ux/form-steps';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };
interface Profile {
    investor_type: string | null;
    entity_name: string | null;
    income_band: string | null;
    net_worth_band: string | null;
    experience: string | null;
    quiz_answers: number[] | null;
    quiz_score: number | null;
    suggested_limit: number | null;
    source_of_funds: string | null;
    source_of_funds_detail: string | null;
    conflicts: { mentor: boolean; related: boolean; competitor: boolean; details?: string | null } | null;
    sectors: string[] | null;
    stages: string[] | null;
    provinces: string[] | null;
    deal_types: string[] | null;
    ticket_min: number | null;
    ticket_max: number | null;
    impact_themes: string[] | null;
}
interface Props {
    step: 'type' | 'checks' | 'preferences';
    steps: string[];
    completed: string[];
    profile: Profile;
    verified: boolean;
    onboarded: boolean;
    options: {
        types: { value: string; label: string; hint: string }[];
        incomeBands: string[];
        netWorthBands: string[];
        sources: string[];
        dealTypes: string[];
        impactThemes: string[];
        quiz: { prompt: string; options: string[] }[];
        sectors: string[];
        provinces: Option[];
        stages: string[];
    };
    matchCount: number;
    quizResult: { score: number; total: number; results: { correct: boolean; explanation: string }[] } | null;
}

const LABELS: Record<string, string> = { type: 'Investor type', checks: 'Checks', preferences: 'Preferences' };
const pretty = (s: string) =>
    label(s)
        .replace(/(\d)k/g, '$1 000')
        .replace(/(\d)m/g, '$1 million')
        .replace(/^./, (c) => c.toUpperCase());
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

function TypeStep({ profile, options }: Pick<Props, 'profile' | 'options'>) {
    const form = useForm({ investor_type: profile.investor_type ?? '', entity_name: profile.entity_name ?? '' });
    const institutional = ['fund', 'corporate', 'dfi', 'family_office'].includes(form.data.investor_type);
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('investing.onboarding.update', 'type'));
    };
    return (
        <form onSubmit={submit} className="space-y-4">
            <fieldset className="grid gap-2 sm:grid-cols-2">
                <legend className="mb-2 text-sm font-medium">How do you invest?</legend>
                {options.types.map((t) => (
                    <label
                        key={t.value}
                        className={cn(
                            'flex min-h-16 cursor-pointer flex-col justify-center rounded-lg border px-4 py-2 text-sm',
                            form.data.investor_type === t.value ? 'border-primary bg-primary/5' : 'hover:bg-muted',
                        )}
                    >
                        <input
                            type="radio"
                            className="sr-only"
                            name="investor_type"
                            checked={form.data.investor_type === t.value}
                            onChange={() => form.setData('investor_type', t.value)}
                        />
                        <span className="font-medium">{t.label}</span>
                        <span className="text-muted-foreground text-xs">{t.hint}</span>
                    </label>
                ))}
            </fieldset>
            <InputError message={form.errors.investor_type} />
            {institutional && (
                <div className="grid gap-1.5">
                    <Label htmlFor="entity_name">Name of the organisation</Label>
                    <Input id="entity_name" value={form.data.entity_name} onChange={(e) => form.setData('entity_name', e.target.value)} />
                    <InputError message={form.errors.entity_name} />
                </div>
            )}
            <Button type="submit" disabled={form.processing || !form.data.investor_type}>
                Continue
            </Button>
        </form>
    );
}

function ChecksStep({ profile, options, verified, quizResult }: Pick<Props, 'profile' | 'options' | 'verified' | 'quizResult'>) {
    const form = useForm({
        income_band: profile.income_band ?? '',
        net_worth_band: profile.net_worth_band ?? '',
        experience: profile.experience ?? '',
        quiz_answers: profile.quiz_answers ?? options.quiz.map(() => -1),
        source_of_funds: profile.source_of_funds ?? '',
        source_of_funds_detail: profile.source_of_funds_detail ?? '',
        conflicts: {
            mentor: profile.conflicts?.mentor ?? false,
            related: profile.conflicts?.related ?? false,
            competitor: profile.conflicts?.competitor ?? false,
            details: profile.conflicts?.details ?? '',
        },
        risk_acknowledged: false as boolean,
    });
    const errors = form.errors as Record<string, string>;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('investing.onboarding.update', 'checks'));
    };
    const setConflict = (k: 'mentor' | 'related' | 'competitor', v: boolean) => form.setData('conflicts', { ...form.data.conflicts, [k]: v });

    return (
        <form onSubmit={submit} className="space-y-6">
            <FormSteps
                label="Checks"
                errors={errors}
                steps={[
                    {
                        title: 'You and your money',
                        fields: ['income_band', 'net_worth_band', 'experience'],
                        ready: Boolean(form.data.income_band && form.data.net_worth_band && form.data.experience),
                        content: (
                            <>
                                <div
                                    className={cn(
                                        'rounded-lg border p-3 text-sm',
                                        verified
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-100'
                                            : 'border-amber-300 bg-amber-50 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100',
                                    )}
                                >
                                    {verified ? (
                                        'Identity check approved.'
                                    ) : (
                                        <>
                                            Data rooms open only after your identity check is approved.{' '}
                                            <Link href="/verify-identity" className="font-medium underline">
                                                Verify your identity
                                            </Link>
                                        </>
                                    )}
                                </div>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    {(
                                        [
                                            ['income_band', 'Yearly income', options.incomeBands],
                                            ['net_worth_band', 'Net worth', options.netWorthBands],
                                            ['experience', 'Start-up investing experience', ['none', 'some', 'experienced']],
                                        ] as const
                                    ).map(([key, label, opts]) => (
                                        <div key={key} className="grid gap-1.5">
                                            <Label htmlFor={key}>{label}</Label>
                                            <select
                                                id={key}
                                                className={selectClass}
                                                value={form.data[key]}
                                                onChange={(e) => form.setData(key, e.target.value)}
                                            >
                                                <option value="">Choose</option>
                                                {opts.map((o) => (
                                                    <option key={o} value={o}>
                                                        {pretty(o)}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError message={errors[key]} />
                                        </div>
                                    ))}
                                </div>
                            </>
                        ),
                    },
                    {
                        title: 'Quick risk check',
                        fields: ['quiz_answers'],
                        ready: form.data.quiz_answers.every((a) => a >= 0),
                        content: (
                            <>
                                <fieldset className="space-y-4">
                                    <legend className="text-sm font-medium">Quick risk check</legend>
                                    {options.quiz.map((q, qi) => (
                                        <div key={qi} className="space-y-1.5">
                                            <p className="text-sm">
                                                {qi + 1}. {q.prompt}
                                            </p>
                                            <div className="grid gap-1.5">
                                                {q.options.map((o, oi) => (
                                                    <label
                                                        key={oi}
                                                        className={cn(
                                                            'flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 text-sm',
                                                            form.data.quiz_answers[qi] === oi ? 'border-primary bg-primary/5' : 'hover:bg-muted',
                                                        )}
                                                    >
                                                        <input
                                                            type="radio"
                                                            className="accent-primary size-4"
                                                            name={`q${qi}`}
                                                            checked={form.data.quiz_answers[qi] === oi}
                                                            onChange={() =>
                                                                form.setData(
                                                                    'quiz_answers',
                                                                    form.data.quiz_answers.map((a, j) => (j === qi ? oi : a)),
                                                                )
                                                            }
                                                        />
                                                        {o}
                                                    </label>
                                                ))}
                                            </div>
                                            {quizResult?.results[qi] && (
                                                <p
                                                    className={cn(
                                                        'flex gap-1.5 text-xs',
                                                        quizResult.results[qi].correct
                                                            ? 'text-emerald-700 dark:text-emerald-300'
                                                            : 'text-red-700 dark:text-red-300',
                                                    )}
                                                >
                                                    {quizResult.results[qi].correct ? (
                                                        <CheckCircle2 className="size-4 shrink-0" />
                                                    ) : (
                                                        <XCircle className="size-4 shrink-0" />
                                                    )}
                                                    {quizResult.results[qi].explanation}
                                                </p>
                                            )}
                                        </div>
                                    ))}
                                    <InputError message={errors.quiz_answers} />
                                </fieldset>
                            </>
                        ),
                    },
                    {
                        title: 'Where the money comes from',
                        fields: ['source_of_funds', 'source_of_funds_detail'],
                        ready: Boolean(form.data.source_of_funds),
                        content: (
                            <>
                                <div className="grid items-start gap-3 sm:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="source_of_funds">Where does the money come from?</Label>
                                        <select
                                            id="source_of_funds"
                                            className={selectClass}
                                            value={form.data.source_of_funds}
                                            onChange={(e) => form.setData('source_of_funds', e.target.value)}
                                        >
                                            <option value="">Choose</option>
                                            {options.sources.map((s) => (
                                                <option key={s} value={s}>
                                                    {pretty(s)}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.source_of_funds} />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="source_of_funds_detail">Tell us a little more</Label>
                                        <Textarea
                                            id="source_of_funds_detail"
                                            rows={2}
                                            value={form.data.source_of_funds_detail}
                                            onChange={(e) => form.setData('source_of_funds_detail', e.target.value)}
                                        />
                                        <InputError message={errors.source_of_funds_detail} />
                                    </div>
                                </div>
                            </>
                        ),
                    },
                    {
                        title: 'Conflicts of interest',
                        fields: ['conflicts'],
                        content: (
                            <>
                                <fieldset className="space-y-2">
                                    <legend className="text-sm font-medium">Conflicts of interest</legend>
                                    {(
                                        [
                                            ['mentor', 'I am a mentor on this platform'],
                                            ['related', 'I am related to, or work with, a founder on this platform'],
                                            ['competitor', 'I own or run a business that may compete with ventures here'],
                                        ] as const
                                    ).map(([k, l]) => (
                                        <label key={k} className="flex min-h-11 items-center gap-3 text-sm">
                                            <Checkbox
                                                checked={form.data.conflicts[k]}
                                                onCheckedChange={(v) => setConflict(k, v === true)}
                                                aria-label={l}
                                            />
                                            {l}
                                        </label>
                                    ))}
                                    {form.data.conflicts.related && (
                                        <Textarea
                                            rows={2}
                                            aria-label="Details"
                                            placeholder="Which venture or founder?"
                                            value={form.data.conflicts.details ?? ''}
                                            onChange={(e) => form.setData('conflicts', { ...form.data.conflicts, details: e.target.value })}
                                        />
                                    )}
                                    <InputError message={errors['conflicts.details']} />
                                    <p className="text-muted-foreground text-xs">
                                        Declared conflicts are shown on pitches you engage with, which protects you and the founders.
                                    </p>
                                </fieldset>
                            </>
                        ),
                    },
                    {
                        title: 'Confirm',
                        fields: ['risk_acknowledged'],
                        content: (
                            <>
                                <label className="flex items-start gap-3 text-sm">
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={form.data.risk_acknowledged}
                                        onCheckedChange={(v) => form.setData('risk_acknowledged', v === true)}
                                        aria-label="I understand the risks"
                                    />
                                    I understand that investing in early-stage businesses is high-risk, that I could lose all the money I invest, and
                                    that information on this platform is not financial advice.
                                </label>
                                <InputError message={errors.risk_acknowledged} />
                                {quizResult && (
                                    <p
                                        className={cn(
                                            'text-sm',
                                            quizResult.score >= 4 ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300',
                                        )}
                                    >
                                        Risk check: {quizResult.score}/{quizResult.total}.{' '}
                                        {quizResult.score < 4 && 'Go back to the risk check and read the explanations before you invest.'}
                                    </p>
                                )}
                                {profile.suggested_limit && (
                                    <p className="bg-surface rounded-lg border p-3 text-sm">
                                        Suggested yearly limit for start-up investing: {zar(profile.suggested_limit)} (10% of income or 5% of net
                                        worth, whichever is higher). This is guidance, not a rule.
                                    </p>
                                )}
                            </>
                        ),
                    },
                ]}
                submit={
                    <Button type="submit" disabled={form.processing || !form.data.risk_acknowledged}>
                        Continue
                    </Button>
                }
            />
        </form>
    );
}

function PreferencesStep({ profile, options, matchCount }: Pick<Props, 'profile' | 'options' | 'matchCount'>) {
    const form = useForm({
        sectors: profile.sectors ?? [],
        stages: profile.stages ?? [],
        provinces: profile.provinces ?? [],
        deal_types: profile.deal_types ?? [],
        ticket_min: profile.ticket_min ?? 10000,
        ticket_max: profile.ticket_max ?? 250000,
        impact_themes: profile.impact_themes ?? [],
    });
    const errors = form.errors as Record<string, string>;
    const refresh = (patch: Partial<typeof form.data>) => {
        const next = { ...form.data, ...patch };
        form.setData(next);
        router.reload({ only: ['matchCount'], data: { sectors: next.sectors, stages: next.stages, provinces: next.provinces } });
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('investing.onboarding.update', 'preferences'));
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <p className="bg-navy sticky top-2 z-10 rounded-xl px-4 py-3 text-sm text-white" role="status" aria-live="polite">
                <span className="font-display text-xl font-semibold">{matchCount}</span> ventures on the platform match these preferences
            </p>
            <div className="grid gap-1.5">
                <Label>Industries</Label>
                <IndustryPicker name="Industries" options={options.sectors} value={form.data.sectors} onChange={(v) => refresh({ sectors: v })} />
                <InputError message={errors.sectors} />
            </div>
            <div className="grid gap-1.5">
                <Label>Stages</Label>
                <ChipPicker
                    name="Stages"
                    options={options.stages}
                    labelFor={pretty}
                    value={form.data.stages}
                    onChange={(v) => refresh({ stages: v })}
                />
                <InputError message={errors.stages} />
            </div>
            <div className="grid gap-1.5">
                <Label>Provinces (leave empty for all)</Label>
                <ChipPicker
                    name="Provinces"
                    options={options.provinces.map((p) => p.value)}
                    labelFor={(v) => options.provinces.find((p) => p.value === v)?.label ?? v}
                    value={form.data.provinces}
                    onChange={(v) => refresh({ provinces: v })}
                />
            </div>
            <div className="grid gap-1.5">
                <Label>Deal types</Label>
                <ChipPicker
                    name="Deal types"
                    options={options.dealTypes}
                    labelFor={pretty}
                    value={form.data.deal_types}
                    onChange={(v) => form.setData('deal_types', v)}
                />
                <InputError message={errors.deal_types} />
            </div>
            <div className="grid items-start gap-3 sm:grid-cols-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="ticket_min">Smallest investment (R)</Label>
                    <Input
                        id="ticket_min"
                        type="number"
                        inputMode="numeric"
                        value={form.data.ticket_min}
                        onChange={(e) => form.setData('ticket_min', Number(e.target.value))}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="ticket_max">Largest investment (R)</Label>
                    <Input
                        id="ticket_max"
                        type="number"
                        inputMode="numeric"
                        value={form.data.ticket_max}
                        onChange={(e) => form.setData('ticket_max', Number(e.target.value))}
                    />
                    <InputError message={errors.ticket_max} />
                </div>
            </div>
            <div className="grid gap-1.5">
                <Label>Impact you care about (optional)</Label>
                <ChipPicker
                    name="Impact"
                    options={options.impactThemes}
                    labelFor={pretty}
                    value={form.data.impact_themes}
                    onChange={(v) => form.setData('impact_themes', v)}
                />
            </div>
            <Button type="submit" disabled={form.processing}>
                Save and choose a plan
            </Button>
        </form>
    );
}

export default function InvestorOnboarding(props: Props) {
    const { step, steps, completed } = props;
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <AppLayout breadcrumbs={[{ title: 'Investing', href: '/investor/onboarding' }]}>
            <Head title="Investor onboarding" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Step ${steps.indexOf(step) + 1} of ${steps.length}`}
                    title="Set up your investor profile"
                    description="Open to every serious South African investor, not only the wealthy. We help you understand the risks."
                />
                <ol className="grid grid-cols-3 gap-2" aria-label="Steps">
                    {steps.map((s, i) => (
                        <li key={s}>
                            <Link
                                href={route('investing.onboarding', s)}
                                aria-current={s === step ? 'step' : undefined}
                                className={cn(
                                    'flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm',
                                    s === step ? 'border-primary bg-primary/5 font-medium' : 'text-muted-foreground',
                                )}
                            >
                                <span
                                    className={cn(
                                        'grid size-6 shrink-0 place-items-center rounded-full text-xs',
                                        completed.includes(s) ? 'bg-primary text-primary-foreground' : 'bg-muted',
                                    )}
                                >
                                    {completed.includes(s) ? <Check className="size-3.5" /> : i + 1}
                                </span>
                                <span className="truncate">{LABELS[s]}</span>
                            </Link>
                        </li>
                    ))}
                </ol>
                <InputError message={errors.step} />
                <div className="bg-card rounded-xl border p-4 md:p-6">
                    {step === 'type' && <TypeStep {...props} />}
                    {step === 'checks' && <ChecksStep {...props} />}
                    {step === 'preferences' && <PreferencesStep {...props} />}
                </div>
            </div>
        </AppLayout>
    );
}
