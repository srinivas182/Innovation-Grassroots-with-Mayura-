import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Rate {
    currency: string;
    name: string;
    zarPerUnit: number | null;
    asOf: string | undefined;
    manual: boolean;
    source: string | undefined;
}

function RateRow({ rate }: { rate: Rate }) {
    const [value, setValue] = useState(rate.zarPerUnit === null ? '' : String(rate.zarPerUnit));

    return (
        <li className="flex flex-wrap items-center gap-3 p-3">
            <span className="w-40 font-medium">
                {rate.currency} · {rate.name}
            </span>
            <span className="flex-1">{rate.zarPerUnit === null ? 'No rate yet' : `R${rate.zarPerUnit} = 1 ${rate.currency} (${rate.asOf})`}</span>
            <Badge variant={rate.manual ? 'warning' : 'neutral'}>{rate.manual ? 'Set by hand' : 'Daily feed'}</Badge>
            <Input
                className="w-28"
                type="number"
                step="0.0001"
                aria-label={`Rand per ${rate.currency}`}
                value={value}
                onChange={(e) => setValue(e.target.value)}
            />
            <Button
                size="sm"
                variant="outline"
                onClick={() =>
                    router.post(route('investing.admin.diaspora.rate'), { currency: rate.currency, zar_per_unit: value }, { preserveScroll: true })
                }
            >
                Set by hand
            </Button>
            {rate.manual && (
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => router.post(route('investing.admin.diaspora.automatic', rate.currency), {}, { preserveScroll: true })}
                >
                    Back to the daily feed
                </Button>
            )}
        </li>
    );
}

/** S9-C2 Exchange rates (with a manual override) and the diaspora showcase. */
export default function AdminDiaspora({
    rates,
    ventures,
    nonResidents,
}: {
    rates: Rate[];
    ventures: { id: number; name: string; showcase: boolean }[];
    nonResidents: number;
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Diaspora and rates', href: '/admin/diaspora' }]}>
            <Head title="Diaspora and rates" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Back office"
                    title="Diaspora investors and exchange rates"
                    description={`${nonResidents} non-resident investors. Rates refresh daily at 06:40 from the European Central Bank reference rates.`}
                />
                <ul className="divide-y rounded-xl border text-sm">
                    {rates.map((r) => (
                        <RateRow key={`${r.currency}-${r.zarPerUnit}`} rate={r} />
                    ))}
                </ul>
                <section className="space-y-2 text-sm">
                    <h2 className="font-semibold">Diaspora showcase</h2>
                    <ul className="divide-y rounded-xl border">
                        {ventures.map((v) => (
                            <li key={v.id} className="flex items-center gap-3 p-3">
                                <span className="flex-1">{v.name}</span>
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={v.showcase}
                                        onCheckedChange={() =>
                                            router.post(route('investing.admin.diaspora.showcase', v.id), {}, { preserveScroll: true })
                                        }
                                        aria-label={`Show ${v.name} in the diaspora showcase`}
                                    />
                                    In the showcase
                                </label>
                            </li>
                        ))}
                        {ventures.length === 0 && <li className="text-muted-foreground p-3">No listed ventures.</li>}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
