import { Head, Link, router, useForm } from '@inertiajs/react';
import { Eye, EyeOff, FileUp, Plus, Unlink } from 'lucide-react';
import { useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Pager, type Paginated } from '@/components/ui/pager';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

interface CampusRow {
    id: number;
    institution: string;
    name: string;
    kind: string;
    province: string;
    town: string | null;
    active: boolean;
    campusesExpected: number | null;
    ambassador: { name: string; email: string; status: 'pending' | 'active' } | null;
    chapter: string | null;
}

interface Props {
    campuses: Paginated<CampusRow>;
    filters: { q?: string; province?: string; kind?: string; status?: string };
    totals: { all: number; withAmbassador: number; pending: number };
    provinces: { value: string; label: string }[];
    kinds: Record<string, string>;
}

const selectClass = 'border-input bg-background h-9 rounded-md border px-2 text-sm';
const STATUSES: Record<string, string> = { free: 'No ambassador', pending: 'Waiting for HQ', active: 'Has an ambassador', hidden: 'Hidden' };

/** S27 HQ's campuses: one campus ambassador a campus. */
export default function Campuses({ campuses, filters, totals, provinces, kinds }: Props) {
    const provinceLabel = Object.fromEntries(provinces.map((p) => [p.value, p.label]));
    const [adding, setAdding] = useState(false);
    const add = useForm({ institution: '', name: '', town: '', province: '', kind: 'university' });
    const upload = useForm<{ file: File | null }>({ file: null });

    const filter = (change: Record<string, string>) =>
        router.get('/admin/campuses', Object.fromEntries(Object.entries({ ...filters, ...change }).filter(([, v]) => v)), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    return (
        <AppLayout breadcrumbs={[{ title: 'Campuses', href: '/admin/campuses' }]}>
            <Head title="Campuses" />
            <div className="mx-auto max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Campuses"
                    description={`Every public university campus and TVET college that campus ambassadors choose from. One ambassador a campus. ${totals.withAmbassador} of ${totals.all} have an ambassador; ${totals.pending} waiting for HQ under Verifications.`}
                    actions={
                        <Button size="sm" onClick={() => setAdding((v) => !v)}>
                            <Plus className="size-4" /> Add a campus
                        </Button>
                    }
                />

                {adding && (
                    <form
                        className="grid gap-3 rounded-lg border p-4 sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            add.post('/admin/campuses', { preserveScroll: true, onSuccess: () => add.reset() });
                        }}
                    >
                        <div>
                            <Input
                                aria-label="University or college"
                                placeholder="University or college, for example Ekurhuleni East TVET College"
                                value={add.data.institution}
                                onChange={(e) => add.setData('institution', e.target.value)}
                            />
                            <InputError message={add.errors.institution} />
                        </div>
                        <div>
                            <Input
                                aria-label="Campus"
                                placeholder="Campus, for example Kwa-Thema Campus"
                                value={add.data.name}
                                onChange={(e) => add.setData('name', e.target.value)}
                            />
                            <InputError message={add.errors.name} />
                        </div>
                        <Input aria-label="Town" placeholder="Town" value={add.data.town} onChange={(e) => add.setData('town', e.target.value)} />
                        <div className="flex gap-2">
                            <select
                                aria-label="Province"
                                className={cn(selectClass, 'flex-1')}
                                value={add.data.province}
                                onChange={(e) => add.setData('province', e.target.value)}
                            >
                                <option value="">Province…</option>
                                {provinces.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                            <select
                                aria-label="Kind"
                                className={selectClass}
                                value={add.data.kind}
                                onChange={(e) => add.setData('kind', e.target.value)}
                            >
                                {Object.entries(kinds).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <InputError message={add.errors.province} />
                        <div className="flex flex-wrap items-center justify-between gap-2 sm:col-span-2">
                            <Button type="submit" size="sm" disabled={add.processing}>
                                Add campus
                            </Button>
                            <label className="text-muted-foreground flex cursor-pointer items-center gap-2 text-sm">
                                <FileUp className="size-4" aria-hidden />
                                <span className="underline">Or add many from a CSV</span>
                                <input
                                    type="file"
                                    accept=".csv,text/csv"
                                    className="sr-only"
                                    onChange={(e) => {
                                        const file = e.target.files?.[0] ?? null;
                                        if (file) {
                                            upload.setData('file', file);
                                            router.post('/admin/campuses/import', { file }, { forceFormData: true, preserveScroll: true });
                                        }
                                    }}
                                />
                            </label>
                        </div>
                        <p className="text-muted-foreground text-xs sm:col-span-2">
                            CSV columns: institution, campus, town, province, kind (university, tvet or private). Campuses already listed are skipped.
                        </p>
                    </form>
                )}

                <div className="flex flex-wrap gap-2">
                    <Input
                        aria-label="Search campuses"
                        placeholder="Search university, college, campus or town"
                        defaultValue={filters.q ?? ''}
                        onKeyDown={(e) => e.key === 'Enter' && filter({ q: e.currentTarget.value })}
                        className="h-9 max-w-xs"
                    />
                    <select
                        aria-label="Province"
                        className={selectClass}
                        value={filters.province ?? ''}
                        onChange={(e) => filter({ province: e.target.value })}
                    >
                        <option value="">All provinces</option>
                        {provinces.map((p) => (
                            <option key={p.value} value={p.value}>
                                {p.label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Kind" className={selectClass} value={filters.kind ?? ''} onChange={(e) => filter({ kind: e.target.value })}>
                        <option value="">Universities and colleges</option>
                        {Object.entries(kinds).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Ambassador"
                        className={selectClass}
                        value={filters.status ?? ''}
                        onChange={(e) => filter({ status: e.target.value })}
                    >
                        <option value="">Any ambassador status</option>
                        {Object.entries(STATUSES).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>

                <ul className="divide-y rounded-lg border">
                    {campuses.data.map((c) => (
                        <li key={c.id} className={cn('flex flex-wrap items-center justify-between gap-3 p-3', !c.active && 'opacity-60')}>
                            <div className="min-w-0">
                                <p className="font-medium">
                                    {c.institution} · {c.name}
                                </p>
                                <p className="text-muted-foreground text-xs">
                                    {kinds[c.kind] ?? c.kind} · {[c.town, provinceLabel[c.province]].filter(Boolean).join(', ')}
                                    {c.campusesExpected ? ` · college runs ${c.campusesExpected} campuses` : ''}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {c.ambassador ? (
                                    <>
                                        <Badge variant={c.ambassador.status === 'active' ? 'default' : 'secondary'}>
                                            {c.ambassador.status === 'active' ? 'Ambassador' : 'Waiting for HQ'}: {c.ambassador.name}
                                        </Badge>
                                        {c.chapter && (
                                            <Link href={`/organisations/${c.chapter}/chapter`} className="text-primary text-xs underline">
                                                Chapter
                                            </Link>
                                        )}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={async () =>
                                                (await askConfirm(
                                                    `Free ${c.name} so another ambassador can take it? ${c.ambassador?.name} stops being its ambassador.`,
                                                    { destructive: true },
                                                )) && router.post(`/admin/campuses/${c.id}/release`, {}, { preserveScroll: true })
                                            }
                                        >
                                            <Unlink className="size-4" /> Free campus
                                        </Button>
                                    </>
                                ) : (
                                    c.active && <span className="text-muted-foreground text-xs">No ambassador</span>
                                )}
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-label={c.active ? `Hide ${c.name}` : `Show ${c.name}`}
                                    onClick={() => router.patch(`/admin/campuses/${c.id}`, { active: !c.active }, { preserveScroll: true })}
                                >
                                    {c.active ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                </Button>
                            </div>
                        </li>
                    ))}
                    {campuses.data.length === 0 && <li className="text-muted-foreground p-4 text-sm">No campus matches these filters.</li>}
                </ul>
                <Pager page={campuses} />
            </div>
        </AppLayout>
    );
}
