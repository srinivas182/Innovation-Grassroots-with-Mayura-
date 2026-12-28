import { Head, Link, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';

/** S8-C2, S55 What the buyer looks for: sectors, ideas or prototypes, deal types and budget. Drives "For you". */
export default function IdeaBuyerProfile({
    profile,
    sectors,
    membership,
    unlocksLeft,
    dealOptions,
}: {
    profile: { organisation: string; interests: string[]; about: string; kinds: string[]; deals: string[]; budget_max: number | null };
    sectors: string[];
    dealOptions: Record<string, string>;
    membership: string;
    unlocksLeft: number;
}) {
    const form = useForm<{ organisation: string; interests: string[]; about: string; kinds: string[]; deals: string[]; budget_max: string }>({
        ...profile,
        budget_max: profile.budget_max === null ? '' : String(profile.budget_max),
    });
    const toggle = (field: 'kinds' | 'deals', value: string, on: boolean) =>
        form.setData(field, on ? [...form.data[field], value] : form.data[field].filter((x) => x !== value));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Idea Bank', href: '/idea-bank' },
                { title: 'What I look for', href: '/idea-bank/profile' },
            ]}
        >
            <Head title="What I look for" />
            <div className="mx-auto w-full max-w-2xl space-y-4 p-4 text-sm md:p-6">
                <PageHeader
                    eyebrow="Idea Bank"
                    title="What I look for"
                    description="Ideas that fit these show first in the Idea Bank, under For you, with the reasons."
                />
                <p className="bg-muted/50 rounded-xl p-3">
                    {membership} · {unlocksLeft} {unlocksLeft === 1 ? 'unlock' : 'unlocks'} left this month.{' '}
                    <Link href="/billing" className="text-primary underline">
                        Plan and billing
                    </Link>
                </p>
                <label className="block space-y-1">
                    <span>Organisation (optional, shown in the NDAs you sign)</span>
                    <Input value={form.data.organisation} onChange={(e) => form.setData('organisation', e.target.value)} />
                </label>
                <fieldset className="flex flex-wrap gap-3">
                    <legend className="mb-1">Sectors</legend>
                    {sectors.map((s) => (
                        <label key={s} className="flex items-center gap-1.5">
                            <Checkbox
                                checked={form.data.interests.includes(s)}
                                onCheckedChange={(v) =>
                                    form.setData('interests', v === true ? [...form.data.interests, s] : form.data.interests.filter((x) => x !== s))
                                }
                                aria-label={label(s)}
                            />
                            {label(s)}
                        </label>
                    ))}
                </fieldset>
                <InputError message={form.errors.interests} />
                <fieldset className="flex flex-wrap gap-3">
                    <legend className="mb-1">I want to buy</legend>
                    {[
                        ['idea', 'Ideas to build myself'],
                        ['prototype', 'Working prototypes'],
                    ].map(([k, l]) => (
                        <label key={k} className="flex items-center gap-1.5">
                            <Checkbox checked={form.data.kinds.includes(k)} onCheckedChange={(v) => toggle('kinds', k, v === true)} aria-label={l} />
                            {l}
                        </label>
                    ))}
                </fieldset>
                <fieldset className="flex flex-wrap gap-3">
                    <legend className="mb-1">As a</legend>
                    {Object.entries(dealOptions).map(([k, l]) => (
                        <label key={k} className="flex items-center gap-1.5">
                            <Checkbox checked={form.data.deals.includes(k)} onCheckedChange={(v) => toggle('deals', k, v === true)} aria-label={l} />
                            {l}
                        </label>
                    ))}
                </fieldset>
                <label className="block max-w-xs space-y-1">
                    <span>Budget up to (rand, optional)</span>
                    <Input
                        inputMode="numeric"
                        value={form.data.budget_max}
                        onChange={(e) => form.setData('budget_max', e.target.value.replace(/\D/g, ''))}
                    />
                    <InputError message={form.errors.budget_max} />
                </label>
                <label className="block space-y-1">
                    <span>What you are looking for (optional)</span>
                    <Textarea rows={3} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} />
                </label>
                <Button
                    disabled={form.processing}
                    onClick={() => {
                        form.transform((d) => ({ ...d, budget_max: d.budget_max === '' ? null : Number(d.budget_max) }));
                        form.put(route('ventures.idea-bank.profile.update'));
                    }}
                >
                    Save
                </Button>
            </div>
        </AppLayout>
    );
}
