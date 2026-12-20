import { Head, Link, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { BriefCard, type BriefCardData, pretty } from '@/components/pilots/brief-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';

interface Props {
    organisation: { slug: string; name: string; verified: boolean };
    briefs: (BriefCardData & { published: boolean; applications: number })[];
    pilots: { id: number; title: string; name: string; status: string; statusLabel: string }[];
    options: { sectors: string[]; provinces: { value: string; label: string }[] };
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S5-D1 An organisation's pilot briefs and running pilots. */
export default function OrganisationPilots({ organisation, briefs, pilots, options }: Props) {
    const form = useForm<{
        title: string;
        problem: string;
        success: string;
        budget: string;
        duration_weeks: string;
        sector: string;
        province: string;
        closes_at: string;
        publish: boolean;
    }>({
        title: '',
        problem: '',
        success: '',
        budget: '',
        duration_weeks: '12',
        sector: '',
        province: '',
        closes_at: '',
        publish: true,
    });
    const field = (key: 'title' | 'budget' | 'duration_weeks' | 'closes_at', label: string, type = 'text') => (
        <label className="block space-y-1 text-sm">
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
                { title: 'Pilots', href: `/organisations/${organisation.slug}/pilots` },
            ]}
        >
            <Head title={`Pilots · ${organisation.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow={organisation.name}
                    title="Pilots"
                    description="Post a problem you will pay to test a solution for, choose a venture, and sign off its milestones."
                    actions={
                        <Button asChild variant="outline">
                            <Link href={`/organisations/${organisation.slug}/suppliers`}>Find suppliers</Link>
                        </Button>
                    }
                />
                {pilots.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Pilots</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {pilots.map((p) => (
                                <li key={p.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <Link href={`/pilots/${p.id}`} className="flex-1 font-medium hover:underline">
                                        {p.title}
                                    </Link>
                                    <span className="text-muted-foreground">{p.name}</span>
                                    <Badge variant="neutral">{p.statusLabel}</Badge>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                <section className="space-y-3">
                    <h2 className="font-semibold">Briefs</h2>
                    {briefs.length === 0 && <p className="text-muted-foreground text-sm">No briefs yet.</p>}
                    <div className="grid gap-4 sm:grid-cols-2">
                        {briefs.map((b) => (
                            <BriefCard
                                key={b.slug}
                                brief={b}
                                extra={
                                    <p className="text-muted-foreground text-xs">
                                        {b.published ? plural(b.applications, 'application') : 'Draft: not visible to ventures'}
                                    </p>
                                }
                            />
                        ))}
                    </div>
                </section>
                <section className="bg-card space-y-3 rounded-xl border p-4">
                    <h2 className="font-semibold">New brief</h2>
                    {field('title', 'Title')}
                    <label className="block space-y-1 text-sm">
                        <span>The problem</span>
                        <Textarea rows={4} value={form.data.problem} onChange={(e) => form.setData('problem', e.target.value)} />
                        <InputError message={form.errors.problem} />
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>What success looks like</span>
                        <Textarea rows={3} value={form.data.success} onChange={(e) => form.setData('success', e.target.value)} />
                        <InputError message={form.errors.success} />
                    </label>
                    <div className="grid gap-3 sm:grid-cols-3">
                        {field('budget', 'Budget in rand (optional)', 'number')}
                        {field('duration_weeks', 'Duration in weeks', 'number')}
                        {field('closes_at', 'Applications close', 'date')}
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="block space-y-1 text-sm">
                            <span>Sector (optional)</span>
                            <select className={selectClass} value={form.data.sector} onChange={(e) => form.setData('sector', e.target.value)}>
                                <option value="">Any</option>
                                {options.sectors.map((s) => (
                                    <option key={s} value={s}>
                                        {pretty(s)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="block space-y-1 text-sm">
                            <span>Province (optional)</span>
                            <select className={selectClass} value={form.data.province} onChange={(e) => form.setData('province', e.target.value)}>
                                <option value="">Any</option>
                                {options.provinces.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.publish} onCheckedChange={(v) => form.setData('publish', v === true)} aria-label="Publish now" />
                        Publish now
                    </label>
                    <Button disabled={form.processing} onClick={() => form.post(route('ecosystem.pilots.briefs.store', organisation.slug))}>
                        Save brief
                    </Button>
                </section>
            </div>
        </AppLayout>
    );
}
