import { Head, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { rand } from '@/components/investing/update-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    venture: { slug: string; name: string };
    rounds: {
        id: number;
        closedOn: string;
        verified: boolean;
        raised: number;
        pricePerShare: number;
        rows: { name: string; before: number; new: number; total: number; percent: number }[];
    }[];
    exits: { id: number; kind: string; on: string; value: number | null; status: string; note: string | null }[];
    kinds: Record<string, string>;
    funded: boolean;
    advisors?: { mentor: string; percent: number; months: number }[];
}

const num = (n: number) => new Intl.NumberFormat('en-ZA').format(n);

/** S7-C1 and S7-C2 Founders: the cap table from each closed round, and recording an exit (FO-14). */
export default function CapTable({ venture, rounds, exits, kinds, funded, advisors = [] }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ kind: 'acquisition', exit_on: '', value: '', details: '' });
    const open = exits.some((e) => e.status !== 'rejected');

    return (
        <AppLayout breadcrumbs={[{ title: `${venture.name}: cap table`, href: `/ventures/${venture.slug}/cap-table` }]}>
            <Head title="Cap table" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <VentureTabs slug={venture.slug} current="cap-table" />
                <PageHeader
                    eyebrow="Ownership"
                    title="Cap table"
                    description="Built from each round you closed. Our team checks every round before it counts."
                />
                {rounds.length === 0 && <p className="text-muted-foreground text-sm">No rounds closed yet.</p>}
                {rounds.map((r) => (
                    <section key={r.id} className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <h2 className="flex-1 font-semibold">Round closed {r.closedOn}</h2>
                            <span>
                                {rand(r.raised)} raised at R{r.pricePerShare} a share
                            </span>
                            <Badge variant={r.verified ? 'success' : 'warning'}>{r.verified ? 'Checked' : 'Waiting for our check'}</Badge>
                        </div>
                        <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-surface text-muted-foreground text-xs">
                                    <tr>
                                        {['Holder', 'Before', 'New shares', 'Total', '%'].map((h) => (
                                            <th key={h} className="p-2">
                                                {h}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {r.rows.map((row) => (
                                        <tr key={row.name} className="border-t">
                                            <td className="p-2">{row.name}</td>
                                            <td className="p-2">{num(row.before)}</td>
                                            <td className="p-2">{num(row.new)}</td>
                                            <td className="p-2">{num(row.total)}</td>
                                            <td className="p-2">{row.percent}%</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ))}
                {advisors.length > 0 && (
                    <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Advisory shares agreed with mentors</h2>
                        <ul className="space-y-1">
                            {advisors.map((a, i) => (
                                <li key={i}>
                                    {a.mentor}: {a.percent}% vesting over {a.months} months (signed advisor agreement)
                                </li>
                            ))}
                        </ul>
                        <p className="text-muted-foreground text-xs">Add these holders to the next round's cap table as their shares vest.</p>
                    </section>
                )}
                {exits.length > 0 && (
                    <section className="space-y-2 text-sm">
                        <h2 className="font-semibold">Exit</h2>
                        {exits.map((e) => (
                            <div key={e.id} className="bg-card flex flex-wrap items-center gap-2 rounded-xl border p-3">
                                <span className="flex-1">
                                    {e.kind} on {e.on} {e.value !== null && `· ${rand(e.value)}`}
                                </span>
                                <Badge variant={e.status === 'checked' ? 'success' : e.status === 'rejected' ? 'danger' : 'warning'}>
                                    {e.status === 'checked' ? 'Confirmed' : e.status === 'rejected' ? 'Not confirmed' : 'Waiting for our check'}
                                </Badge>
                                {e.note && <p className="text-muted-foreground w-full">{e.note}</p>}
                            </div>
                        ))}
                    </section>
                )}
                {funded && !open && (
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Record an exit</h2>
                        <p className="text-muted-foreground">Our team checks it with you before it shows on investors&apos; portfolios.</p>
                        {flash?.status === 'exit-recorded' && <p className="text-green-700 dark:text-green-300">Recorded. We will be in touch.</p>}
                        <div className="grid gap-3 sm:grid-cols-3">
                            <label className="space-y-1">
                                <span>What happened</span>
                                <select
                                    className="border-input bg-background h-11 w-full rounded-md border px-3"
                                    value={form.data.kind}
                                    onChange={(e) => form.setData('kind', e.target.value)}
                                >
                                    {Object.entries(kinds).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="space-y-1">
                                <span>Date</span>
                                <DateInput value={form.data.exit_on} onValue={(v) => form.setData('exit_on', v)} />
                                <InputError message={form.errors.exit_on} />
                            </label>
                            <label className="space-y-1">
                                <span>Value (R, optional)</span>
                                <Input type="number" value={form.data.value} onChange={(e) => form.setData('value', e.target.value)} />
                            </label>
                        </div>
                        <label className="block space-y-1">
                            <span>Details and who can confirm it</span>
                            <Textarea rows={3} value={form.data.details} onChange={(e) => form.setData('details', e.target.value)} />
                            <InputError message={form.errors.details ?? form.errors.kind} />
                        </label>
                        <Button
                            disabled={form.processing}
                            onClick={() => form.post(route('investing.exit.store', venture.slug), { preserveScroll: true })}
                        >
                            Record the exit
                        </Button>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
