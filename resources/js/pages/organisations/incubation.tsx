import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { type Listing, ListingCard } from '@/components/ventures/listing-card';
import AppLayout from '@/layouts/app-layout';

interface Application {
    id: number;
    venture: string;
    tagline: string | null;
    motivation: string;
    status: string;
    statusLabel: string;
    applied: string;
    note: string | null;
    passport: Listing;
}

interface Intake {
    id: number;
    title: string;
    description: string;
    status: 'open' | 'closed';
    closes: string | null;
    seats: number | null;
    cohort: string | null;
    accepted: number;
    applications: Application[];
}

interface Props {
    organisation: { slug: string; name: string };
    sectors: Record<string, string>;
    cohorts: { id: number; name: string }[];
    intakes: Intake[];
}

/** S60 An incubator opens intakes, reads applications with the venture passport, and accepts or declines. */
export default function Incubation({ organisation, sectors, cohorts, intakes }: Props) {
    const form = useForm<{ title: string; description: string; sectors: string[]; seats: string; closes_on: string; cohort_id: string }>({
        title: '',
        description: '',
        sectors: [],
        seats: '',
        closes_on: '',
        cohort_id: '',
    });
    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}` },
                { title: 'Incubation', href: `/organisations/${organisation.slug}/incubation` },
            ]}
        >
            <Head title={`Incubation · ${organisation.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Incubation intakes"
                    description="Open an intake; ventures approved by HQ apply with their passport. Accept or decline each one with a reason."
                />
                <form
                    className="bg-card space-y-3 rounded-2xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('ventures.incubation.store', organisation.slug), { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                >
                    <h2 className="font-semibold">Open a new intake</h2>
                    <label className="block space-y-1 text-sm">
                        <span>Programme name</span>
                        <Input
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                            placeholder="e.g. Agri-tech incubator, March intake"
                        />
                        <InputError message={form.errors.title} />
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>What it offers, for how long, and who it is for</span>
                        <Textarea rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        <InputError message={form.errors.description} />
                    </label>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <label className="space-y-1 text-sm">
                            <span>Places (optional)</span>
                            <Input type="number" min={1} value={form.data.seats} onChange={(e) => form.setData('seats', e.target.value)} />
                            <InputError message={form.errors.seats} />
                        </label>
                        <label className="space-y-1 text-sm">
                            <span>Closes on (optional)</span>
                            <Input type="date" value={form.data.closes_on} onChange={(e) => form.setData('closes_on', e.target.value)} />
                            <InputError message={form.errors.closes_on} />
                        </label>
                        <label className="space-y-1 text-sm">
                            <span>Add accepted teams to a cohort</span>
                            <select
                                className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                value={form.data.cohort_id}
                                onChange={(e) => form.setData('cohort_id', e.target.value)}
                            >
                                <option value="">No cohort</option>
                                {cohorts.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                    <fieldset className="space-y-1 text-sm">
                        <legend className="mb-1">Sectors (leave empty for all)</legend>
                        <div className="flex flex-wrap gap-1.5">
                            {Object.entries(sectors).map(([k, v]) => {
                                const on = form.data.sectors.includes(k);
                                return (
                                    <button
                                        key={k}
                                        type="button"
                                        aria-pressed={on}
                                        onClick={() =>
                                            form.setData('sectors', on ? form.data.sectors.filter((s) => s !== k) : [...form.data.sectors, k])
                                        }
                                        className={
                                            on ? 'rounded-full bg-[#0B5F46] px-3 py-1 text-xs text-white' : 'rounded-full border px-3 py-1 text-xs'
                                        }
                                    >
                                        {v}
                                    </button>
                                );
                            })}
                        </div>
                    </fieldset>
                    <Button type="submit" disabled={form.processing}>
                        Open the intake
                    </Button>
                </form>

                {intakes.length === 0 && <p className="text-muted-foreground text-sm">No intakes yet.</p>}
                {intakes.map((i) => (
                    <section key={i.id} className="bg-card space-y-3 rounded-2xl border p-4" aria-labelledby={`intake-${i.id}`}>
                        <div className="flex flex-wrap items-baseline gap-2">
                            <h2 id={`intake-${i.id}`} className="flex-1 font-semibold">
                                {i.title}
                            </h2>
                            <Badge variant={i.status === 'open' ? 'success' : 'neutral'}>{i.status === 'open' ? 'Open' : 'Closed'}</Badge>
                            {i.status === 'open' && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.post(route('ventures.incubation.close', i.id), {}, { preserveScroll: true })}
                                >
                                    Close intake
                                </Button>
                            )}
                        </div>
                        <p className="text-muted-foreground text-xs">
                            {i.applications.length} applications · {i.accepted} accepted{i.seats ? ` of ${i.seats} places` : ''}
                            {i.closes ? ` · closes ${i.closes}` : ''}
                            {i.cohort ? ` · cohort ${i.cohort}` : ''}
                        </p>
                        {i.applications.length === 0 ? (
                            <p className="text-sm">No applications yet.</p>
                        ) : (
                            <ul className="space-y-3">
                                {i.applications.map((a) => (
                                    <ApplicationRow key={a.id} a={a} />
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}

function ApplicationRow({ a }: { a: Application }) {
    const [passport, setPassport] = useState(false);
    const form = useForm({ decision: '', note: '' });
    const decide = (decision: string) => {
        form.transform((d) => ({ ...d, decision }));
        form.post(route('ventures.incubation.decide', a.id), { preserveScroll: true });
    };
    return (
        <li className="space-y-2 rounded-xl border p-3 text-sm">
            <div className="flex flex-wrap items-baseline gap-2">
                <strong className="flex-1">{a.venture}</strong>
                <Badge variant={a.status === 'accepted' ? 'success' : a.status === 'declined' ? 'danger' : 'info'}>{a.statusLabel}</Badge>
            </div>
            <p className="text-muted-foreground text-xs">
                {a.tagline} · applied {a.applied}
            </p>
            <p>“{a.motivation}”</p>
            {a.note && <p className="text-muted-foreground text-xs">Your note: {a.note}</p>}
            <Button size="sm" variant="outline" onClick={() => setPassport(!passport)}>
                {passport ? 'Hide the venture passport' : 'Read the venture passport'}
            </Button>
            {passport && (
                <div className="rounded-xl border p-3">
                    <ListingCard listing={a.passport} />
                </div>
            )}
            {a.status === 'applied' && (
                <div className="space-y-2">
                    <Input placeholder="Reason (needed to decline)" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                    <InputError message={form.errors.note} />
                    <div className="flex gap-2">
                        <Button size="sm" disabled={form.processing} onClick={() => decide('accepted')}>
                            Accept
                        </Button>
                        <Button size="sm" variant="outline" disabled={form.processing} onClick={() => decide('declined')}>
                            Decline
                        </Button>
                    </div>
                </div>
            )}
        </li>
    );
}
