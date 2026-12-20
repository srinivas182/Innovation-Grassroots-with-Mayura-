import { Head, router, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { JobCard, type JobCardData } from '@/components/talent/job-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';

interface Applicant {
    id: number;
    name: string;
    note: string;
    stage: string;
    appliedOn: string | null;
    cv: string | null;
    confirmedByVenture: boolean;
    confirmedByPerson: boolean;
}

interface Props {
    venture: { slug: string; name: string; province: string | null };
    jobs: (JobCardData & { status: string; applications: Applicant[] })[];
    hires: number;
    options: {
        kinds: Record<string, string>;
        periods: Record<string, string>;
        stages: Record<string, string>;
        provinces: { value: string; label: string }[];
    };
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S6-B2 Hire talent (FO-16): post jobs and move applicants through the stages. */
export default function ManageJobs({ venture, jobs, hires, options }: Props) {
    const form = useForm<{
        title: string;
        kind: string;
        description: string;
        pay_amount: string;
        pay_period: string;
        province: string;
        remote: boolean;
        skills: string;
        seta: string;
        closes_on: string;
    }>({
        title: '',
        kind: 'internship',
        description: '',
        pay_amount: '',
        pay_period: 'month',
        province: venture.province ?? '',
        remote: false,
        skills: '',
        seta: '',
        closes_on: '',
    });
    const post = () => {
        form.transform((d) => ({
            ...d,
            skills: d.skills
                ? d.skills
                      .split(',')
                      .map((s) => s.trim())
                      .filter(Boolean)
                : [],
        }));
        form.post(route('mentorship.jobs.store', venture.slug), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: venture.name, href: `/ventures/${venture.slug}/pitch` },
                { title: 'Hiring', href: `/ventures/${venture.slug}/jobs` },
            ]}
        >
            <Head title={`Hiring · ${venture.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <VentureTabs slug={venture.slug} current="jobs" />
                <PageHeader
                    eyebrow="Hire talent"
                    title="Jobs, internships and learnerships"
                    description="A hire counts as a job created in your impact figures once the person confirms it too."
                />
                <StatTile
                    label="Hires through Grassroots"
                    value={String(hires)}
                    hint="Confirmed on jobs posted here; total jobs come from your monthly update"
                />
                {jobs.map((j) => (
                    <section key={j.slug} className="space-y-2">
                        <JobCard job={j} />
                        <div className="flex gap-2">
                            {j.status === 'open' && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.post(route('mentorship.jobs.close', j.slug), {}, { preserveScroll: true })}
                                >
                                    Close this post
                                </Button>
                            )}
                        </div>
                        <ul className="divide-y rounded-xl border text-sm">
                            {j.applications.length === 0 && <li className="text-muted-foreground p-3">No applications yet.</li>}
                            {j.applications.map((a) => (
                                <li key={a.id} className="space-y-2 p-3">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="flex-1 font-medium">{a.name}</span>
                                        {a.cv && (
                                            <a className="text-xs underline" href={a.cv}>
                                                CV
                                            </a>
                                        )}
                                        <select
                                            className={`${selectClass} w-40`}
                                            value={a.stage}
                                            aria-label={`Stage for ${a.name}`}
                                            onChange={(e) =>
                                                router.post(route('mentorship.jobs.stage', a.id), { stage: e.target.value }, { preserveScroll: true })
                                            }
                                        >
                                            {Object.entries(options.stages).map(([k, v]) => (
                                                <option key={k} value={k}>
                                                    {v}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <p className="text-muted-foreground whitespace-pre-line">{a.note}</p>
                                    {a.stage === 'hired' && (
                                        <Badge variant={a.confirmedByPerson ? 'success' : 'warning'}>
                                            {a.confirmedByPerson ? 'Hire confirmed by both' : 'Waiting for the person to confirm'}
                                        </Badge>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">New post</h2>
                    <label className="block space-y-1">
                        <span>Title</span>
                        <Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        <InputError message={form.errors.title} />
                    </label>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <label className="space-y-1">
                            <span>Type</span>
                            <select className={selectClass} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                                {Object.entries(options.kinds).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="space-y-1">
                            <span>Pay in rand</span>
                            <Input type="number" min={1} value={form.data.pay_amount} onChange={(e) => form.setData('pay_amount', e.target.value)} />
                            <InputError message={form.errors.pay_amount} />
                        </label>
                        <label className="space-y-1">
                            <span>Paid</span>
                            <select className={selectClass} value={form.data.pay_period} onChange={(e) => form.setData('pay_period', e.target.value)}>
                                {Object.entries(options.periods).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                    {form.data.kind === 'learnership' && (
                        <label className="block space-y-1">
                            <span>SETA the learnership is registered with</span>
                            <Input
                                value={form.data.seta}
                                onChange={(e) => form.setData('seta', e.target.value)}
                                placeholder="For example Services SETA"
                            />
                            <InputError message={form.errors.seta} />
                        </label>
                    )}
                    <label className="block space-y-1">
                        <span>What the person will do and learn</span>
                        <Textarea rows={5} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        <InputError message={form.errors.description} />
                    </label>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <label className="space-y-1">
                            <span>Province</span>
                            <select className={selectClass} value={form.data.province} onChange={(e) => form.setData('province', e.target.value)}>
                                <option value="">Not set</option>
                                {options.provinces.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="space-y-1">
                            <span>Applications close</span>
                            <DateInput value={form.data.closes_on} onValue={(v) => form.setData('closes_on', v)} />
                            <InputError message={form.errors.closes_on} />
                        </label>
                        <label className="flex items-end gap-2 pb-3">
                            <Checkbox checked={form.data.remote} onCheckedChange={(v) => form.setData('remote', v === true)} aria-label="Remote" />
                            Can be done remotely
                        </label>
                    </div>
                    <label className="block space-y-1">
                        <span>Skills (comma separated)</span>
                        <Input value={form.data.skills} onChange={(e) => form.setData('skills', e.target.value)} />
                    </label>
                    <Button disabled={form.processing} onClick={post}>
                        Post
                    </Button>
                </section>
            </div>
        </AppLayout>
    );
}
