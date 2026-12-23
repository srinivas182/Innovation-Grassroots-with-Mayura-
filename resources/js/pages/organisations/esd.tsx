import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';
import { type SharedData } from '@/types';

interface Row {
    id: number;
    date: string;
    beneficiary: string;
    cipc: string | null;
    level: string | null;
    blackOwnership: number | null;
    blackWomenOwnership: number | null;
    element: string;
    category: string;
    amount: number;
    description: string | null;
    onPlatform: boolean;
}

interface Props {
    organisation: { slug: string; name: string };
    year: number;
    endMonth: number;
    report: {
        from: string;
        to: string;
        totals: { spend: number; contributions: number; beneficiaries: number; blackOwnedSpend: number; blackWomenOwnedSpend: number };
        byElement: { label: string; amount: number }[];
        byCategory: { label: string; amount: number }[];
        outcomes: {
            linkedVentures: number;
            jobsAtBeneficiaries: number;
            hiresConfirmed: number;
            pilotsStarted: number;
            pilotsCompleted: number;
            supplierReady: number;
        };
        mentoring?: { mentors: number; teams: number; hours: number; prototypes: number };
        rows: Row[];
    };
    elements: Record<string, string>;
    categories: Record<string, string>;
    levels: string[];
    ventures: { id: number; name: string; legalName: string | null; cipc: string | null }[];
}

const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

/** S8-D2 ESD spend and outcomes per financial year, exported in the ESD layout (CO-09). */
export default function Esd({ organisation, year, endMonth, report, elements, categories, levels, ventures }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        venture_id: '',
        beneficiary: '',
        cipc_number: '',
        bbbee_level: '',
        black_ownership: '',
        black_women_ownership: '',
        element: 'enterprise_development',
        category: 'grant',
        amount: '',
        contributed_on: '',
        description: '',
    });
    const go = (next: { year?: number; end?: number }) =>
        router.get(`/organisations/${organisation.slug}/esd`, { year, end: endMonth, ...next }, { preserveScroll: true });
    const pickVenture = (id: string) => {
        const v = ventures.find((x) => String(x.id) === id);
        form.setData({
            ...form.data,
            venture_id: id,
            beneficiary: v ? (v.legalName ?? v.name) : form.data.beneficiary,
            cipc_number: v?.cipc ?? form.data.cipc_number,
        });
    };
    const field = (
        key: 'beneficiary' | 'cipc_number' | 'black_ownership' | 'black_women_ownership' | 'amount' | 'contributed_on' | 'description',
        label: string,
        type = 'text',
    ) => (
        <label className="space-y-1">
            <span>{label}</span>
            {type === 'date' ? (
                <DateInput value={String(form.data[key] ?? '')} onValue={(v) => form.setData(key, v)} />
            ) : (
                <Input type={type} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
            )}
            <InputError message={form.errors[key]} />
        </label>
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}` },
                { title: 'ESD and B-BBEE', href: `/organisations/${organisation.slug}/esd` },
            ]}
        >
            <Head title="ESD and B-BBEE report" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={organisation.name}
                    title="Enterprise and Supplier Development"
                    description={`Financial year ${report.from} to ${report.to}. Your verification agency calculates recognised values and benefit factors.`}
                    actions={
                        <Button asChild variant="outline">
                            <a href={`/organisations/${organisation.slug}/esd.xlsx?year=${year}&end=${endMonth}`}>
                                <Download className="size-4" aria-hidden /> Excel
                            </a>
                        </Button>
                    }
                />
                <div className="flex flex-wrap items-end gap-3 text-sm">
                    <label className="space-y-1">
                        <span className="block">Financial year ending in</span>
                        <Input className="w-28" type="number" value={year} onChange={(e) => go({ year: Number(e.target.value) })} />
                    </label>
                    <label className="space-y-1">
                        <span className="block">Year-end month</span>
                        <select className={selectClass} value={endMonth} onChange={(e) => go({ end: Number(e.target.value) })}>
                            {MONTHS.map((m, i) => (
                                <option key={m} value={i + 1}>
                                    {m}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    <StatTile label="ESD spend" value={rand(report.totals.spend)} />
                    <StatTile label="Beneficiaries" value={`${report.totals.beneficiaries}`} />
                    <StatTile label="51%+ black-owned" value={rand(report.totals.blackOwnedSpend)} />
                    <StatTile label="30%+ black-women-owned" value={rand(report.totals.blackWomenOwnedSpend)} />
                    <StatTile
                        label="Jobs at beneficiaries"
                        value={`${report.outcomes.jobsAtBeneficiaries}`}
                        hint={`${report.outcomes.linkedVentures} on the platform`}
                    />
                </div>
                <div className="grid gap-4 text-sm md:grid-cols-2">
                    <section className="space-y-1">
                        <h2 className="font-semibold">By element</h2>
                        {report.byElement.map((e) => (
                            <p key={e.label} className="flex justify-between">
                                <span>{e.label}</span>
                                <span>{rand(e.amount)}</span>
                            </p>
                        ))}
                    </section>
                    <section className="space-y-1">
                        <h2 className="font-semibold">Outcomes</h2>
                        <p>
                            {report.outcomes.pilotsStarted} pilots started and {report.outcomes.pilotsCompleted} completed with you;{' '}
                            {report.outcomes.hiresConfirmed} hires confirmed; {report.outcomes.supplierReady} beneficiaries supplier-ready.
                        </p>
                        {report.mentoring && report.mentoring.mentors > 0 && (
                            <p>
                                Your {plural(report.mentoring.mentors, 'mentor')} gave {plural(report.mentoring.hours, 'hour')} to{' '}
                                {plural(report.mentoring.teams, 'team')}; {report.mentoring.prototypes} reached a working prototype in the period.
                            </p>
                        )}
                    </section>
                </div>
                <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-surface text-muted-foreground text-xs">
                            <tr>
                                {['Date', 'Beneficiary', 'Level', 'Black %', 'Black women %', 'Element', 'Type', 'Amount', ''].map((h) => (
                                    <th key={h} scope="col" className="p-2">
                                        {h}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {report.rows.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="p-2">{r.date}</td>
                                    <td className="p-2">{r.beneficiary}</td>
                                    <td className="p-2">{r.level ?? '–'}</td>
                                    <td className="p-2">{r.blackOwnership ?? '–'}</td>
                                    <td className="p-2">{r.blackWomenOwnership ?? '–'}</td>
                                    <td className="p-2">{r.element}</td>
                                    <td className="p-2">{r.category}</td>
                                    <td className="p-2">{rand(r.amount)}</td>
                                    <td className="p-2">
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.delete(route('ecosystem.esd.destroy', [organisation.slug, r.id]), { preserveScroll: true })
                                            }
                                        >
                                            Remove
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                            {report.rows.length === 0 && (
                                <tr>
                                    <td colSpan={9} className="text-muted-foreground p-2">
                                        No contributions in this year.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Record a contribution</h2>
                    {flash?.status === 'esd-saved' && <p className="text-green-700 dark:text-green-300">Saved.</p>}
                    <label className="block space-y-1">
                        <span>Beneficiary venture on the platform (optional)</span>
                        <select className={selectClass} value={form.data.venture_id} onChange={(e) => pickVenture(e.target.value)}>
                            <option value="">Not on the platform</option>
                            {ventures.map((v) => (
                                <option key={v.id} value={v.id}>
                                    {v.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div className="grid gap-3 sm:grid-cols-3">
                        {field('beneficiary', 'Beneficiary')}
                        {field('cipc_number', 'CIPC number')}
                        <label className="space-y-1">
                            <span>B-BBEE level</span>
                            <select
                                className={selectClass}
                                value={form.data.bbbee_level}
                                onChange={(e) => form.setData('bbbee_level', e.target.value)}
                            >
                                <option value="">Not given</option>
                                {levels.map((l) => (
                                    <option key={l} value={l}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {field('black_ownership', 'Black ownership %', 'number')}
                        {field('black_women_ownership', 'Black women ownership %', 'number')}
                        <label className="space-y-1">
                            <span>Element</span>
                            <select className={selectClass} value={form.data.element} onChange={(e) => form.setData('element', e.target.value)}>
                                {Object.entries(elements).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="space-y-1">
                            <span>Type</span>
                            <select className={selectClass} value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                                {Object.entries(categories).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {field('amount', 'Amount (R)', 'number')}
                        {field('contributed_on', 'Date', 'date')}
                    </div>
                    {field('description', 'Description (optional)')}
                    <Button
                        disabled={form.processing}
                        onClick={() => {
                            form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])));
                            form.post(route('ecosystem.esd.store', organisation.slug), { preserveScroll: true, onSuccess: () => form.reset() });
                        }}
                    >
                        Save
                    </Button>
                </section>
            </div>
        </AppLayout>
    );
}
