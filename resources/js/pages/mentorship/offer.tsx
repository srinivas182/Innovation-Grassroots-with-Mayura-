import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { type Offer, OfferCard } from '@/components/mentorship/offer-card';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { FormSteps, StepReview } from '@/components/ux/form-steps';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';

interface Saved {
    kind: string;
    hours_per_month: number;
    cash_min: number | null;
    cash_max: number | null;
    services: string[];
    ask: string;
    equity_percent: number | null;
    vesting_months: number | null;
    revenue_share_percent: number | null;
    revenue_share_cap: number | null;
    notes: string | null;
    support_months: number | null;
    published: boolean;
}

interface Props {
    offer: Saved | null;
    preview: Offer | null;
    rules: { equity_cap: number; min_vesting_months: number; revenue_share_cap_percent: number };
    kinds: Record<string, string>;
    services: Record<string, string>;
    asks: Record<string, string>;
    teams: { name: string; slug: string; active: boolean; invested: number }[];
}

const s = (v: number | null | undefined) => (v === null || v === undefined ? '' : String(v));

/** S19.2 The mentor publishes what they put in and what they ask, so teams can compare before applying. */
export default function MentorOfferPage({ offer, preview, rules, kinds, services, asks, teams }: Props) {
    const zar = useMoney();
    const form = useForm({
        kind: offer?.kind ?? 'adviser',
        hours_per_month: s(offer?.hours_per_month ?? 4),
        cash_min: s(offer?.cash_min),
        cash_max: s(offer?.cash_max),
        services: offer?.services ?? [],
        ask: offer?.ask ?? 'none',
        equity_percent: s(offer?.equity_percent),
        vesting_months: s(offer?.vesting_months ?? rules.min_vesting_months),
        revenue_share_percent: s(offer?.revenue_share_percent),
        revenue_share_cap: s(offer?.revenue_share_cap),
        notes: offer?.notes ?? '',
        support_months: s(offer?.support_months),
        publish: offer?.published ?? true,
    });
    const errors = form.errors as Record<string, string>;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('mentorship.offer.save'), { preserveScroll: true });
    };
    const toggleService = (key: string) =>
        form.setData('services', form.data.services.includes(key) ? form.data.services.filter((x) => x !== key) : [...form.data.services, key]);

    return (
        <AppLayout breadcrumbs={[{ title: 'My offer', href: '/mentor/offer' }]}>
            <Head title="My offer" />
            <div className="mx-auto max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title="My offer"
                    description="Say what you put into a team and what, if anything, you ask in return. Teams see this before they apply and can compare mentors side by side."
                />
                <form onSubmit={submit} className="bg-card space-y-5 rounded-xl border p-4 md:p-6">
                    <FormSteps
                        label="My offer"
                        errors={errors}
                        steps={[
                            {
                                title: 'How you work',
                                fields: ['kind', 'hours_per_month', 'support_months', 'cash_min', 'cash_max'],
                                ready: Number(form.data.hours_per_month) > 0,
                                content: (
                                    <>
                                        <fieldset className="grid gap-2">
                                            <legend className="mb-1 text-sm font-medium">How do you work with teams?</legend>
                                            {Object.entries(kinds).map(([value, label]) => (
                                                <label key={value} className="flex items-center gap-2 text-sm">
                                                    <input
                                                        type="radio"
                                                        className="accent-primary size-4"
                                                        checked={form.data.kind === value}
                                                        onChange={() => form.setData('kind', value)}
                                                    />
                                                    {label}
                                                </label>
                                            ))}
                                            <InputError message={errors.kind} />
                                        </fieldset>
                                        <div className="grid gap-4 sm:grid-cols-3">
                                            <div className="grid gap-1.5">
                                                <Label htmlFor="hours">Hours a month</Label>
                                                <Input
                                                    id="hours"
                                                    type="number"
                                                    min={1}
                                                    value={form.data.hours_per_month}
                                                    onChange={(e) => form.setData('hours_per_month', e.target.value)}
                                                />
                                                <InputError message={errors.hours_per_month} />
                                            </div>
                                            <div className="grid content-start gap-1.5">
                                                <Label htmlFor="support-months">For how many months (empty: as long as needed)</Label>
                                                <Input
                                                    id="support-months"
                                                    type="number"
                                                    min={1}
                                                    max={60}
                                                    value={form.data.support_months}
                                                    onChange={(e) => form.setData('support_months', e.target.value)}
                                                />
                                                <InputError message={errors.support_months} />
                                            </div>
                                            {form.data.kind === 'builder' && (
                                                <>
                                                    <div className="grid content-start gap-1.5">
                                                        <Label htmlFor="cash-min">Prototype money, from (R)</Label>
                                                        <Input
                                                            id="cash-min"
                                                            type="number"
                                                            min={0}
                                                            value={form.data.cash_min}
                                                            onChange={(e) => form.setData('cash_min', e.target.value)}
                                                        />
                                                    </div>
                                                    <div className="grid content-start gap-1.5">
                                                        <Label htmlFor="cash-max">Prototype money, up to (R)</Label>
                                                        <Input
                                                            id="cash-max"
                                                            type="number"
                                                            min={0}
                                                            value={form.data.cash_max}
                                                            onChange={(e) => form.setData('cash_max', e.target.value)}
                                                        />
                                                        <InputError message={errors.cash_max} />
                                                    </div>
                                                </>
                                            )}
                                        </div>
                                    </>
                                ),
                            },
                            {
                                title: 'What you help with',
                                fields: ['services'],
                                content: (
                                    <>
                                        <fieldset className="grid gap-2">
                                            <legend className="mb-1 text-sm font-medium">What you help with</legend>
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {Object.entries(services).map(([key, label]) => (
                                                    <label key={key} className="flex items-center gap-2 text-sm">
                                                        <Checkbox
                                                            checked={form.data.services.includes(key)}
                                                            onCheckedChange={() => toggleService(key)}
                                                            aria-label={label}
                                                        />
                                                        {label}
                                                    </label>
                                                ))}
                                            </div>
                                        </fieldset>
                                    </>
                                ),
                            },
                            {
                                title: 'What you ask in return',
                                fields: ['ask', 'equity_percent', 'vesting_months', 'revenue_share_percent', 'revenue_share_cap'],
                                content: (
                                    <>
                                        <fieldset className="grid gap-2">
                                            <legend className="mb-1 text-sm font-medium">What you ask in return</legend>
                                            {Object.entries(asks).map(([value, label]) => (
                                                <label key={value} className="flex items-center gap-2 text-sm">
                                                    <input
                                                        type="radio"
                                                        className="accent-primary size-4"
                                                        checked={form.data.ask === value}
                                                        onChange={() => form.setData('ask', value)}
                                                    />
                                                    {label}
                                                </label>
                                            ))}
                                            {form.data.ask === 'equity' && (
                                                <div className="grid items-start gap-4 sm:grid-cols-2">
                                                    <div className="grid gap-1.5">
                                                        <Label htmlFor="equity">Shares (%), at most {rules.equity_cap}%</Label>
                                                        <Input
                                                            id="equity"
                                                            type="number"
                                                            step="0.1"
                                                            value={form.data.equity_percent}
                                                            onChange={(e) => form.setData('equity_percent', e.target.value)}
                                                        />
                                                        <InputError message={errors.equity_percent} />
                                                    </div>
                                                    <div className="grid gap-1.5">
                                                        <Label htmlFor="vesting">Vesting (months), at least {rules.min_vesting_months}</Label>
                                                        <Input
                                                            id="vesting"
                                                            type="number"
                                                            value={form.data.vesting_months}
                                                            onChange={(e) => form.setData('vesting_months', e.target.value)}
                                                        />
                                                        <InputError message={errors.vesting_months} />
                                                    </div>
                                                </div>
                                            )}
                                            {form.data.ask === 'revenue_share' && (
                                                <div className="grid items-start gap-4 sm:grid-cols-2">
                                                    <div className="grid gap-1.5">
                                                        <Label htmlFor="rev">Share of revenue (%), at most {rules.revenue_share_cap_percent}%</Label>
                                                        <Input
                                                            id="rev"
                                                            type="number"
                                                            step="0.1"
                                                            value={form.data.revenue_share_percent}
                                                            onChange={(e) => form.setData('revenue_share_percent', e.target.value)}
                                                        />
                                                        <InputError message={errors.revenue_share_percent} />
                                                    </div>
                                                    <div className="grid gap-1.5">
                                                        <Label htmlFor="cap">Stops once this much is paid (R)</Label>
                                                        <Input
                                                            id="cap"
                                                            type="number"
                                                            value={form.data.revenue_share_cap}
                                                            onChange={(e) => form.setData('revenue_share_cap', e.target.value)}
                                                        />
                                                        <InputError message={errors.revenue_share_cap} />
                                                    </div>
                                                </div>
                                            )}
                                            <p className="text-muted-foreground text-xs">
                                                Shares are only issued if the venture goes to market, through an advisor agreement both sides sign. If
                                                an applicant is under 18, their guardian must approve these terms first.
                                            </p>
                                        </fieldset>
                                    </>
                                ),
                            },
                            {
                                title: 'Notes and showing it',
                                fields: ['notes', 'publish'],
                                content: (
                                    <>
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="notes">Anything else teams should know (optional)</Label>
                                            <Textarea
                                                id="notes"
                                                rows={3}
                                                value={form.data.notes}
                                                onChange={(e) => form.setData('notes', e.target.value)}
                                            />
                                        </div>
                                        <label className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                checked={form.data.publish}
                                                onCheckedChange={(v) => form.setData('publish', v === true)}
                                                aria-label="Show my offer"
                                            />
                                            Show my offer on my profile and in the mentor directory
                                        </label>
                                    </>
                                ),
                            },
                        ]}
                        review={
                            <StepReview
                                rows={[
                                    ['How you work', kinds[form.data.kind]],
                                    ['Hours a month', form.data.hours_per_month],
                                    ['For', form.data.support_months ? `${form.data.support_months} months` : 'As long as the team needs'],
                                    ['Help with', form.data.services.map((k) => services[k]).join(', ')],
                                    [
                                        'You ask',
                                        asks[form.data.ask] +
                                            (form.data.ask === 'equity' && form.data.equity_percent
                                                ? `: ${form.data.equity_percent}% over ${form.data.vesting_months} months`
                                                : '') +
                                            (form.data.ask === 'revenue_share' && form.data.revenue_share_percent
                                                ? `: ${form.data.revenue_share_percent}%`
                                                : ''),
                                    ],
                                    ['Shown in the directory', form.data.publish ? 'Yes' : 'No'],
                                ]}
                            />
                        }
                        submit={
                            <Button type="submit" disabled={form.processing}>
                                Save my offer
                            </Button>
                        }
                    />
                </form>
                {preview && <OfferCard offer={preview} title="How teams see it" />}
                {teams.length > 0 && (
                    <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">What you have put into your teams</h2>
                        <ul className="divide-y">
                            {teams.map((t) => (
                                <li key={t.slug} className="flex items-center justify-between py-2">
                                    <span>
                                        {t.name}
                                        {!t.active && <span className="text-muted-foreground"> (ended)</span>}
                                    </span>
                                    <Link href={route('mentorship.ledger', t.slug)} className="text-primary underline">
                                        {zar(t.invested)} · open the ledger
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
