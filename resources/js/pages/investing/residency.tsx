import { Head, Link, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    profile: { residency: string; country: string; taxResidence: string; currency: string; acknowledged: boolean };
    countries: Record<string, string>;
    currencies: Record<string, string>;
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S9-C2 Where the investor lives, where they pay tax, and the currency they want to see beside the rand. */
export default function Residency({ profile, countries, currencies }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        residency: profile.residency,
        country: profile.country,
        tax_residence: profile.taxResidence,
        currency: profile.currency,
        acknowledge: profile.acknowledged,
    });
    const abroad = form.data.residency === 'non_resident';

    return (
        <AppLayout breadcrumbs={[{ title: 'Country and currency', href: '/investor/residency' }]}>
            <Head title="Country and currency" />
            <div className="mx-auto w-full max-w-2xl space-y-4 p-4 text-sm md:p-6">
                <PageHeader
                    eyebrow="Investing"
                    title="Country and currency"
                    description="Amounts always show in rand. Choose a currency to see it beside the rand."
                />
                <fieldset className="space-y-2">
                    <legend className="font-medium">For exchange control, are you a South African resident?</legend>
                    {(
                        [
                            ['resident', 'Yes, I live in South Africa (or have not ceased tax residence)'],
                            ['non_resident', 'No, I am a non-resident (including South Africans who emigrated)'],
                        ] as const
                    ).map(([value, label]) => (
                        <label key={value} className="flex items-center gap-2">
                            <input
                                type="radio"
                                name="residency"
                                value={value}
                                checked={form.data.residency === value}
                                onChange={() => form.setData('residency', value)}
                            />
                            {label}
                        </label>
                    ))}
                </fieldset>
                {abroad && (
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="space-y-1">
                            <span>Country you live in</span>
                            <select className={selectClass} value={form.data.country} onChange={(e) => form.setData('country', e.target.value)}>
                                <option value="">Choose</option>
                                {Object.entries(countries).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.country} />
                        </label>
                        <label className="space-y-1">
                            <span>Country of tax residence (optional)</span>
                            <Input value={form.data.tax_residence} onChange={(e) => form.setData('tax_residence', e.target.value)} />
                        </label>
                    </div>
                )}
                <label className="block space-y-1">
                    <span>Show amounts in</span>
                    <select className={selectClass} value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)}>
                        {Object.entries(currencies).map(([k, v]) => (
                            <option key={k} value={k}>
                                {k === 'ZAR' ? v : `${v} and rand`}
                            </option>
                        ))}
                    </select>
                </label>
                {abroad && (
                    <div className="space-y-2 rounded-xl bg-sky-50 p-3 text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                        <p>
                            Before you commit, read the{' '}
                            <Link className="underline" href="/diaspora/exchange-control">
                                exchange-control guidance
                            </Link>
                            : how to send money through your bank, why your share certificate is endorsed &quot;non-resident&quot;, and how to bring
                            money home.
                        </p>
                        <label className="flex items-start gap-2">
                            <Checkbox
                                className="mt-0.5"
                                checked={form.data.acknowledge}
                                onCheckedChange={(v) => form.setData('acknowledge', v === true)}
                                aria-label="I have read it"
                            />
                            I have read the exchange-control guidance.
                        </label>
                        <InputError message={form.errors.acknowledge} />
                    </div>
                )}
                {flash?.status === 'residency-saved' && <p className="text-green-700 dark:text-green-300">Saved.</p>}
                <Button disabled={form.processing} onClick={() => form.put(route('investing.residency.update'), { preserveScroll: true })}>
                    Save
                </Button>
            </div>
        </AppLayout>
    );
}
