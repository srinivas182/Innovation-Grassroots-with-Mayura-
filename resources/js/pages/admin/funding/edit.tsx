import { Head, router, useForm } from '@inertiajs/react';
import { ChangeEvent, FormEventHandler } from 'react';

import { ChipPicker, TagInput } from '@/components/chip-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

type Option = { value: string; label: string };
type ProgrammeForm = {
    name: string;
    provider: string;
    type: string;
    summary: string;
    description: string;
    amount_min: number | '';
    amount_max: number | '';
    min_age: number | '';
    max_age: number | '';
    provinces: string[];
    sectors: string[];
    stages: string[];
    ownership: string;
    deadline: string;
    always_open: boolean;
    url: string;
    checklist: string[];
    published: boolean;
    last_checked_on: string;
};
type NumberKey = 'amount_min' | 'amount_max' | 'min_age' | 'max_age';
interface Props {
    programme:
        | (Partial<Omit<ProgrammeForm, NumberKey>> &
              Partial<Record<NumberKey, number | null>> & {
                  slug: string;
                  description?: string | null;
                  ownership?: string | null;
                  deadline?: string | null;
                  last_checked_on?: string | null;
              })
        | null;
    types: Option[];
    provinces: Option[];
    sectors: string[];
    stages: string[];
}

const pretty = (s: string) => s.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

export default function FundingEdit({ programme: p, types, provinces, sectors, stages }: Props) {
    const form = useForm<ProgrammeForm>({
        name: p?.name ?? '',
        provider: p?.provider ?? '',
        type: p?.type ?? 'grant',
        summary: p?.summary ?? '',
        description: p?.description ?? '',
        amount_min: p?.amount_min ?? '',
        amount_max: p?.amount_max ?? '',
        min_age: p?.min_age ?? '',
        max_age: p?.max_age ?? '',
        provinces: p?.provinces ?? [],
        sectors: p?.sectors ?? [],
        stages: p?.stages ?? [],
        ownership: p?.ownership ?? '',
        deadline: p?.deadline ?? '',
        always_open: p?.always_open ?? false,
        url: p?.url ?? 'https://',
        checklist: p?.checklist ?? [],
        published: p?.published ?? true,
        last_checked_on: p?.last_checked_on ?? new Date().toISOString().slice(0, 10),
    });
    const num = (k: NumberKey) => (e: ChangeEvent<HTMLInputElement>) => form.setData(k, e.target.value === '' ? '' : Number(e.target.value));
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            ownership: d.ownership || null,
            deadline: d.deadline || null,
            amount_min: d.amount_min === '' ? null : d.amount_min,
            amount_max: d.amount_max === '' ? null : d.amount_max,
            min_age: d.min_age === '' ? null : d.min_age,
            max_age: d.max_age === '' ? null : d.max_age,
        }));
        if (p) form.put(route('ecosystem.admin.funding.update', p.slug));
        else form.post(route('ecosystem.admin.funding.store'));
    };
    const numbers: [NumberKey, string][] = [
        ['amount_min', 'Min amount (R)'],
        ['amount_max', 'Max amount (R)'],
        ['min_age', 'Min age'],
        ['max_age', 'Max age'],
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Funding Hub', href: '/admin/funding' },
                { title: p?.name ?? 'New programme', href: '#' },
            ]}
        >
            <Head title={p?.name ?? 'New programme'} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Funding Hub" title={p?.name ?? 'New programme'} />
                <form onSubmit={submit} className="bg-card space-y-5 rounded-xl border p-4 md:p-6">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="name">Name</Label>
                            <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="provider">Provider</Label>
                            <Input id="provider" value={form.data.provider} onChange={(e) => form.setData('provider', e.target.value)} />
                            <InputError message={form.errors.provider} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="type">Type</Label>
                            <select id="type" className={selectClass} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                                {types.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="url">Official link</Label>
                            <Input id="url" type="url" value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} />
                            <InputError message={form.errors.url} />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="summary">One-line summary</Label>
                        <Input id="summary" maxLength={300} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                        <InputError message={form.errors.summary} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="description">Description</Label>
                        <Textarea
                            id="description"
                            rows={4}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-4">
                        {numbers.map(([key, label]) => (
                            <div key={key} className="grid gap-1.5">
                                <Label htmlFor={key}>{label}</Label>
                                <Input id={key} type="number" value={form.data[key]} onChange={num(key)} />
                                <InputError message={form.errors[key]} />
                            </div>
                        ))}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="deadline">Deadline</Label>
                            <Input id="deadline" type="date" value={form.data.deadline} onChange={(e) => form.setData('deadline', e.target.value)} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ownership">Ownership requirement</Label>
                            <select
                                id="ownership"
                                className={selectClass}
                                value={form.data.ownership}
                                onChange={(e) => form.setData('ownership', e.target.value)}
                            >
                                <option value="">None</option>
                                <option value="black_owned">Black-owned</option>
                                <option value="women_owned">Women-owned</option>
                                <option value="youth_owned">Youth-owned</option>
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="last_checked_on">Last checked</Label>
                            <Input
                                id="last_checked_on"
                                type="date"
                                value={form.data.last_checked_on}
                                onChange={(e) => form.setData('last_checked_on', e.target.value)}
                            />
                            <InputError message={form.errors.last_checked_on} />
                        </div>
                    </div>
                    <label className="flex min-h-11 items-center gap-3 text-sm">
                        <Checkbox
                            checked={form.data.always_open}
                            onCheckedChange={(v) => form.setData('always_open', v === true)}
                            aria-label="Always open"
                        />
                        Always open (no closing date)
                    </label>
                    <div className="grid gap-1.5">
                        <Label>Provinces (leave empty for national)</Label>
                        <ChipPicker
                            name="Provinces"
                            options={provinces.map((x) => x.value)}
                            labelFor={(v) => provinces.find((x) => x.value === v)?.label ?? v}
                            value={form.data.provinces}
                            onChange={(v) => form.setData('provinces', v)}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label>Sectors (leave empty for all)</Label>
                        <ChipPicker
                            name="Sectors"
                            options={sectors}
                            labelFor={pretty}
                            value={form.data.sectors}
                            onChange={(v) => form.setData('sectors', v)}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label>Stages (leave empty for all)</Label>
                        <ChipPicker
                            name="Stages"
                            options={stages}
                            labelFor={pretty}
                            value={form.data.stages}
                            onChange={(v) => form.setData('stages', v)}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="checklist">Document checklist</Label>
                        <TagInput
                            id="checklist"
                            placeholder="Type a document and press Enter"
                            value={form.data.checklist}
                            onChange={(v) => form.setData('checklist', v)}
                        />
                    </div>
                    <label className="flex min-h-11 items-center gap-3 text-sm">
                        <Checkbox
                            checked={form.data.published}
                            onCheckedChange={(v) => form.setData('published', v === true)}
                            aria-label="Published"
                        />
                        Published in the Funding Hub
                    </label>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={form.processing}>
                            Save programme
                        </Button>
                        {p && (
                            <Button type="button" variant="outline" onClick={() => router.delete(route('ecosystem.admin.funding.destroy', p.slug))}>
                                Hide from Funding Hub
                            </Button>
                        )}
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
