import { Head, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Pricing = { investor_monthly: number; investor_yearly: number; organisation_yearly: number; organisation_growth_yearly: number; note: string };
type PriceKey = 'investor_monthly' | 'investor_yearly' | 'organisation_yearly' | 'organisation_growth_yearly';

export default function SiteSettings({ pricing, defaults }: { pricing: Pricing; defaults: Pricing }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<Pricing>(pricing);
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('ecosystem.admin.settings.update'), { preserveScroll: true });
    };
    const fields: [PriceKey, string][] = [
        ['investor_monthly', 'Investor membership per month (R)'],
        ['investor_yearly', 'Investor membership per year (R)'],
        ['organisation_yearly', 'Organisation Starter licence per year (R)'],
        ['organisation_growth_yearly', 'Organisation Growth licence per year (R)'],
    ];

    return (
        <AppLayout breadcrumbs={[{ title: 'Site settings', href: '/admin/settings' }]}>
            <Head title="Site settings" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Administrators"
                    title="Prices on the public site"
                    description="Changes show on the landing page straight away. Students and mentors are always free."
                />
                {flash?.status === 'settings-saved' && <p className="text-sm text-green-700">Saved.</p>}
                <form onSubmit={submit} className="bg-card space-y-4 rounded-xl border p-4 md:p-6">
                    {fields.map(([key, label]) => (
                        <div key={key} className="grid gap-1.5">
                            <Label htmlFor={key}>{label}</Label>
                            <Input
                                id={key}
                                type="number"
                                min={0}
                                inputMode="numeric"
                                value={form.data[key]}
                                onChange={(e) => form.setData(key, Number(e.target.value))}
                            />
                            <p className="text-muted-foreground text-xs">Default: R{new Intl.NumberFormat('en-ZA').format(defaults[key])}</p>
                            <InputError message={form.errors[key]} />
                        </div>
                    ))}
                    <div className="grid gap-1.5">
                        <Label htmlFor="note">Note under the prices</Label>
                        <Input id="note" value={form.data.note ?? ''} onChange={(e) => form.setData('note', e.target.value)} />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Save prices
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
