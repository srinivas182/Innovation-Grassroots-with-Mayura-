import { Head, router, usePage } from '@inertiajs/react';
import { CalendarClock, CheckCircle2, ExternalLink, HandCoins, Trash2 } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';
import { type SharedData } from '@/types';

type Option = { value: string; label: string };
interface Programme {
    slug: string;
    name: string;
    provider: string;
    typeLabel: string;
    summary: string;
    amountMin: number | null;
    amountMax: number | null;
    ages: [number | null, number | null] | null;
    ownership: string | null;
    deadline: string | null;
    daysLeft: number | null;
    alwaysOpen: boolean;
    url: string;
    lastChecked: string | null;
    fits: boolean;
    tracked: boolean;
}
interface Application {
    id: number;
    status: string;
    notes: string | null;
    checklistDone: string[];
    ventureId: number | null;
    programme: { slug: string; name: string; deadline: string | null; checklist: string[]; url: string };
}
interface Props {
    programmes: Programme[];
    applications: Application[];
    filters: { type: string; sector: string; province: string; stage: string; eligible: boolean };
    types: Option[];
    sectors: string[];
    provinces: Option[];
    stages: string[];
    statuses: string[];
    ventures: { id: number; name: string }[];
}

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const pretty = (s: string) => label(s);
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

const amount = (p: Programme) =>
    p.amountMin && p.amountMax ? `${zar(p.amountMin)} – ${zar(p.amountMax)}` : p.amountMax ? `Up to ${zar(p.amountMax)}` : 'Amount varies';
const deadline = (p: Programme) =>
    p.deadline
        ? p.daysLeft !== null && p.daysLeft <= 14
            ? `Closes in ${p.daysLeft} days`
            : `Closes ${p.deadline}`
        : p.alwaysOpen
          ? 'Always open'
          : 'Dates vary: check the official site';

export default function FundingHub({ programmes, applications, filters, types, sectors, provinces, stages, statuses, ventures }: Props) {
    const { flash } = usePage<SharedData>().props;
    const opts = { preserveScroll: true, preserveState: true };
    const apply = (next: Partial<Props['filters']>) =>
        router.get(
            '/funding',
            Object.fromEntries(
                Object.entries({ ...filters, ...next })
                    .filter(([, v]) => v !== '' && v !== false)
                    .map(([k, v]) => [k, v === true ? 1 : v]),
            ),
            { ...opts, replace: true },
        );
    const update = (id: number, data: Record<string, string | number | null | string[]>) =>
        router.patch(route('ecosystem.funding.applications.update', id), data, opts);
    const selects: [keyof Props['filters'], string, Option[]][] = [
        ['type', 'All types', types],
        ['sector', 'All sectors', sectors.map((s) => ({ value: s, label: pretty(s) }))],
        ['province', 'All provinces', provinces],
        ['stage', 'Any stage', stages.map((s) => ({ value: s, label: pretty(s) }))],
    ];

    return (
        <AppLayout breadcrumbs={[{ title: 'Funding Hub', href: '/funding' }]}>
            <Head title="Funding Hub" />
            <div className="space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Funding Hub"
                    title="Grants, loans and investment in South Africa"
                    description="Maintained by the Grassroots Enterprise team. We remind you on WhatsApp 7 days before a programme you track closes."
                />

                {applications.length > 0 && (
                    <section className="space-y-3" aria-labelledby="tracker-h">
                        <h2 id="tracker-h" className="text-lg font-semibold">
                            My applications
                        </h2>
                        <ul className="grid gap-4 lg:grid-cols-2">
                            {applications.map((a) => (
                                <li key={a.id} className="bg-card space-y-3 rounded-xl border p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <h3 className="font-semibold">{a.programme.name}</h3>
                                            <p className="text-muted-foreground text-xs">
                                                {a.programme.deadline ? `Closes ${a.programme.deadline}` : 'No fixed deadline'}
                                            </p>
                                        </div>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label="Stop tracking"
                                            onClick={() => router.delete(route('ecosystem.funding.applications.destroy', a.id), opts)}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                    <div className="grid items-start gap-3 sm:grid-cols-2">
                                        <div className="grid gap-1.5">
                                            <Label htmlFor={`status-${a.id}`}>Status</Label>
                                            <select
                                                id={`status-${a.id}`}
                                                className={selectClass}
                                                value={a.status}
                                                onChange={(e) => update(a.id, { status: e.target.value })}
                                            >
                                                {statuses.map((s) => (
                                                    <option key={s} value={s}>
                                                        {pretty(s)}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        {ventures.length > 0 && (
                                            <div className="grid gap-1.5">
                                                <Label htmlFor={`venture-${a.id}`}>For venture</Label>
                                                <select
                                                    id={`venture-${a.id}`}
                                                    className={selectClass}
                                                    value={a.ventureId ?? ''}
                                                    onChange={(e) =>
                                                        update(a.id, { venture_id: e.target.value === '' ? null : Number(e.target.value) })
                                                    }
                                                >
                                                    <option value="">Not linked</option>
                                                    {ventures.map((v) => (
                                                        <option key={v.id} value={v.id}>
                                                            {v.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                        )}
                                    </div>
                                    {a.programme.checklist.length > 0 && (
                                        <fieldset>
                                            <legend className="mb-1 text-sm font-medium">
                                                Documents ({a.checklistDone.length}/{a.programme.checklist.length})
                                            </legend>
                                            <ul className="space-y-1">
                                                {a.programme.checklist.map((item) => (
                                                    <li key={item}>
                                                        <label className="flex min-h-9 items-center gap-2 text-sm">
                                                            <Checkbox
                                                                checked={a.checklistDone.includes(item)}
                                                                onCheckedChange={(v) =>
                                                                    update(a.id, {
                                                                        checklist_done:
                                                                            v === true
                                                                                ? [...a.checklistDone, item]
                                                                                : a.checklistDone.filter((x) => x !== item),
                                                                    })
                                                                }
                                                                aria-label={item}
                                                            />
                                                            {item}
                                                        </label>
                                                    </li>
                                                ))}
                                            </ul>
                                        </fieldset>
                                    )}
                                    <Textarea
                                        aria-label="Notes"
                                        rows={2}
                                        placeholder="Notes"
                                        defaultValue={a.notes ?? ''}
                                        onBlur={(e) => e.target.value !== (a.notes ?? '') && update(a.id, { notes: e.target.value })}
                                    />
                                    <a
                                        href={a.programme.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="text-primary inline-flex items-center gap-1 text-sm underline"
                                    >
                                        Apply on the official site <ExternalLink className="size-3.5" aria-hidden />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="space-y-4" aria-labelledby="directory-h">
                    <h2 id="directory-h" className="text-lg font-semibold">
                        Programmes
                    </h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        {selects.map(([key, any, options]) => (
                            <select
                                key={key}
                                aria-label={any}
                                className={selectClass}
                                value={String(filters[key])}
                                onChange={(e) => apply({ [key]: e.target.value })}
                            >
                                <option value="">{any}</option>
                                {options.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        ))}
                        <label className="flex min-h-11 items-center gap-2 rounded-md border px-3 text-sm">
                            <Checkbox
                                checked={filters.eligible}
                                onCheckedChange={(v) => apply({ eligible: v === true })}
                                aria-label="Eligible for me"
                            />
                            Eligible for me
                        </label>
                    </div>
                    {flash?.status === 'funding-tracked' && <p className="text-sm text-green-700 dark:text-green-300">Added to your applications.</p>}
                    {programmes.length === 0 ? (
                        <EmptyState icon={HandCoins} title="No programmes match" description="Try fewer filters." />
                    ) : (
                        <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {programmes.map((p) => (
                                <li key={p.slug} className="bg-card flex flex-col gap-3 rounded-xl border p-4">
                                    <div className="flex flex-wrap gap-2">
                                        <Badge variant="info">{p.typeLabel}</Badge>
                                        {p.ages && (
                                            <Badge variant="neutral">
                                                Ages {p.ages[0] ?? ''}–{p.ages[1] ?? ''}
                                            </Badge>
                                        )}
                                        {p.ownership && <Badge variant="neutral">{pretty(p.ownership)}</Badge>}
                                        {!p.fits && <Badge variant="warning">May not fit your profile</Badge>}
                                    </div>
                                    <div>
                                        <h3 className="font-semibold">{p.name}</h3>
                                        <p className="text-muted-foreground text-xs">{p.provider}</p>
                                    </div>
                                    <p className="text-sm">{p.summary}</p>
                                    <div className="text-muted-foreground mt-auto space-y-1 text-xs">
                                        <p className="text-foreground font-medium">{amount(p)}</p>
                                        <p
                                            className={`inline-flex items-center gap-1 ${p.daysLeft !== null && p.daysLeft <= 14 ? 'font-medium text-red-700 dark:text-red-300' : ''}`}
                                        >
                                            <CalendarClock className="size-3.5" aria-hidden /> {deadline(p)}
                                        </p>
                                        {p.lastChecked && <p>Checked by our team on {p.lastChecked}</p>}
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {p.tracked ? (
                                            <span className="inline-flex min-h-11 items-center gap-1 text-sm text-emerald-700 dark:text-emerald-300">
                                                <CheckCircle2 className="size-4" aria-hidden /> Tracking
                                            </span>
                                        ) : (
                                            <Button size="sm" onClick={() => router.post(route('ecosystem.funding.track', p.slug), {}, opts)}>
                                                Track this
                                            </Button>
                                        )}
                                        <Button asChild size="sm" variant="outline">
                                            <a href={p.url} target="_blank" rel="noopener noreferrer">
                                                Official site <ExternalLink className="size-3.5" />
                                            </a>
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
