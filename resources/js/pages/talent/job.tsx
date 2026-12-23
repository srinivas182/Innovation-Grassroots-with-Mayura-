import { Head, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { ReportButton } from '@/components/operations/report-button';
import { JobCard, type JobCardData } from '@/components/talent/job-card';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

/** S6-B2 One post, with the application form. */
export default function Job({
    job,
    applied,
    canApply,
}: {
    job: JobCardData & { id: number; description: string; open: boolean };
    applied: boolean;
    canApply: boolean;
}) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ note: string; cv: File | null }>({ note: '', cv: null });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Jobs', href: '/jobs' },
                { title: job.title, href: `/jobs/${job.slug}` },
            ]}
        >
            <Head title={job.title} />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <JobCard job={job} link={false} />
                <p className="text-sm whitespace-pre-line">{job.description}</p>
                {job.skills.length > 0 && <p className="text-muted-foreground text-sm">Skills: {job.skills.join(', ')}</p>}
                <ReportButton type="job" id={job.id} label="Report this post" />
                {applied || flash?.status === 'job-applied' ? (
                    <p className="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        You applied. The venture will update you here and by notification.
                    </p>
                ) : !canApply ? (
                    <p className="rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        Posts here are for people aged 18 and over.
                    </p>
                ) : job.open ? (
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Apply</h2>
                        <label className="block space-y-1">
                            <span>Why do you want this, and what can you do?</span>
                            <Textarea rows={5} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                            <InputError message={form.errors.note} />
                        </label>
                        <label className="block space-y-1">
                            <span>CV (PDF or Word, optional)</span>
                            <input
                                type="file"
                                accept=".pdf,.doc,.docx"
                                className="block"
                                onChange={(e) => form.setData('cv', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={form.errors.cv} />
                        </label>
                        <Button
                            disabled={form.processing}
                            onClick={() => form.post(route('mentorship.jobs.apply', job.slug), { forceFormData: true })}
                        >
                            Send application
                        </Button>
                    </section>
                ) : (
                    <p className="text-muted-foreground text-sm">This post is closed.</p>
                )}
            </div>
        </AppLayout>
    );
}
