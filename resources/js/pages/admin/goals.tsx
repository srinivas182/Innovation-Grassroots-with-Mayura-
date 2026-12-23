import { Head } from '@inertiajs/react';

import { GoalRollup, type Rollup } from '@/components/goals/goal-rollup';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

export default function Goals({ platform, cohorts }: { platform: Rollup; cohorts: (Rollup & { id: number; name: string })[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Goals', href: '/admin/goals' }]}>
            <Head title="Goals" />
            <div className="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Goals across the platform"
                    description="Every team goal, rolled up. Goals that will miss at their current pace are listed first after overdue ones."
                />
                <GoalRollup rollup={platform} title={`All teams (${platform.total} goals)`} />
                {cohorts.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">By cohort</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {cohorts.map((c) => (
                                <li key={c.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <span className="flex-1">{c.name}</span>
                                    <span className="text-green-700 dark:text-green-300">{c.green} on track</span>
                                    <span className="text-amber-700 dark:text-amber-300">{c.amber} at risk</span>
                                    <span className="text-red-700 dark:text-red-300">{c.red} overdue</span>
                                    <span className="text-muted-foreground">{c.done} done</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
