import { Head, Link, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { MilestonePlan, type PlanView } from '@/components/investing/milestone-plan';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Row = { title: string; evidence_required: string; percent: string; due_on: string };

/** S15.1 Founders split the raise into milestones that investors see before they commit. */
export default function Milestones({
    venture,
    plan,
    required,
    locked,
    raise,
    limits,
}: {
    venture: { slug: string; name: string };
    plan: PlanView | null;
    required: boolean;
    locked: boolean;
    raise: number | null;
    limits: { max: number; firstMax: number; threshold: number };
}) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const initial: Row[] = plan
        ? plan.milestones.map((m) => ({ title: m.title, evidence_required: m.evidence, percent: String(m.percent), due_on: '' }))
        : [
              { title: 'Round verified', evidence_required: 'Our team verifies the round close.', percent: '40', due_on: '' },
              { title: '', evidence_required: '', percent: '60', due_on: '' },
          ];
    const form = useForm<{ milestones: Row[]; publish: boolean }>({ milestones: initial, publish: false });
    const set = (i: number, key: keyof Row, value: string) =>
        form.setData(
            'milestones',
            form.data.milestones.map((r, j) => (j === i ? { ...r, [key]: value } : r)),
        );
    const total = form.data.milestones.reduce((sum, r) => sum + (Number(r.percent) || 0), 0);
    const submit = (publish: boolean) => {
        form.transform((d) => ({ ...d, publish }));
        form.put(route('investing.milestones.save', venture.slug), { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Investors', href: `/ventures/${venture.slug}/investors` },
                { title: 'Milestones', href: `/ventures/${venture.slug}/milestones` },
            ]}
        >
            <Head title="Milestone plan" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 text-sm md:p-6">
                <VentureTabs slug={venture.slug} current="milestones" />
                <PageHeader
                    eyebrow={venture.name}
                    title="Milestone plan"
                    description={`Escrow releases the money in stages. Up to ${limits.firstMax}% is released when our team verifies the round; the rest as you reach each milestone, after your mentor recommends and our team approves.`}
                />
                {required && !plan?.publishedOn && (
                    <p className="rounded-lg border p-3">
                        Raises of R{new Intl.NumberFormat('en-ZA').format(limits.threshold)} or more need a published plan before investors can
                        commit.
                    </p>
                )}
                {locked && plan ? (
                    <>
                        <p className="rounded-lg border p-3">Investors have committed to this plan, so it can no longer change.</p>
                        <MilestonePlan plan={plan} amount={raise ?? undefined} links={plan.status === 'published'} />
                    </>
                ) : (
                    <>
                        {form.data.milestones.map((r, i) => (
                            <fieldset key={i} className="space-y-2 rounded-xl border p-3">
                                <legend className="px-1 font-medium">Milestone {i + 1}</legend>
                                {i === 0 ? (
                                    <p className="text-muted-foreground">Round verified: released when our team verifies the round.</p>
                                ) : (
                                    <>
                                        <Input
                                            aria-label={`Milestone ${i + 1}: what you will achieve`}
                                            placeholder="What you will achieve"
                                            value={r.title}
                                            onChange={(e) => set(i, 'title', e.target.value)}
                                        />
                                        <Textarea
                                            aria-label={`Milestone ${i + 1}: evidence`}
                                            placeholder="The evidence you will show"
                                            value={r.evidence_required}
                                            onChange={(e) => set(i, 'evidence_required', e.target.value)}
                                        />
                                        <DateInput
                                            aria-label={`Milestone ${i + 1}: target date`}
                                            value={r.due_on}
                                            onValue={(v) => set(i, 'due_on', v)}
                                        />
                                    </>
                                )}
                                <label className="flex items-center gap-2">
                                    <span>Share of the money (%)</span>
                                    <Input
                                        className="max-w-24"
                                        type="number"
                                        aria-label={`Milestone ${i + 1}: share`}
                                        value={r.percent}
                                        onChange={(e) => set(i, 'percent', e.target.value)}
                                    />
                                </label>
                                {i > 0 && form.data.milestones.length > 2 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            form.setData(
                                                'milestones',
                                                form.data.milestones.filter((_, j) => j !== i),
                                            )
                                        }
                                    >
                                        Remove
                                    </Button>
                                )}
                            </fieldset>
                        ))}
                        <p>Total: {total}% (must be 100%)</p>
                        <InputError message={errors.milestones} />
                        <div className="flex flex-wrap gap-2">
                            {form.data.milestones.length < limits.max && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        form.setData('milestones', [
                                            ...form.data.milestones,
                                            { title: '', evidence_required: '', percent: '0', due_on: '' },
                                        ])
                                    }
                                >
                                    Add a milestone
                                </Button>
                            )}
                            <Button type="button" variant="outline" disabled={form.processing} onClick={() => submit(false)}>
                                Save draft
                            </Button>
                            <Button type="button" disabled={form.processing} onClick={() => submit(true)}>
                                Publish to investors
                            </Button>
                        </div>
                    </>
                )}
                <Link className="underline" href={`/ventures/${venture.slug}/investors`}>
                    Back to investors
                </Link>
            </div>
        </AppLayout>
    );
}
