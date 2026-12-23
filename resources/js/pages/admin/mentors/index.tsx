import { Head, Link, router } from '@inertiajs/react';
import { BellRing, UserCheck } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';

interface Row {
    id: number;
    name: string;
    sectors: string[];
    years: number;
    waiting: string;
    waitingDays: number;
    passed: number;
    total: number;
}

interface NotApplied {
    id: number;
    name: string;
    joined: string | null;
    days: number;
    sectors: string[];
    country: string | null;
    reminded: string | null;
}

/** Mentor vetting: sent applications (oldest first) and, below, mentors who signed up but have not applied yet (S25 Part D). */
export default function MentorQueue({ queue, notApplied = [] }: { queue: Row[]; notApplied?: NotApplied[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Mentor vetting', href: '/admin/mentors' }]}>
            <Head title="Mentor vetting" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Mentor vetting"
                    description="Every mentor is checked before students can apply to them: identity, code of conduct, two references and a criminal record check. Oldest first; approve only when every step has passed."
                />
                <h2 className="font-semibold">Waiting for review ({queue.length})</h2>
                {queue.length === 0 ? (
                    <EmptyState icon={UserCheck} title="No applications waiting" description="New mentor applications appear here." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {queue.map((r) => (
                            <li key={r.id}>
                                <Link
                                    href={route('mentorship.admin.show', r.id)}
                                    className="hover:bg-muted flex flex-wrap items-center gap-3 p-4 text-sm"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{r.name}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {r.years} years · {r.sectors.join(', ')}
                                        </span>
                                    </span>
                                    <span className="font-medium">
                                        {r.passed}/{r.total} steps
                                    </span>
                                    <span className={r.waitingDays >= 7 ? 'font-medium text-red-700 dark:text-red-300' : 'text-muted-foreground'}>
                                        Waiting {r.waiting}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                <section aria-labelledby="not-applied-h" className="space-y-2">
                    <h2 id="not-applied-h" className="font-semibold">
                        Signed up, not applied yet ({notApplied.length})
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        These people chose Mentor at sign-up but have not sent the short application, so there is nothing to vet yet. Send a reminder;
                        they land straight on the application.
                    </p>
                    {notApplied.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Everyone who signed up as a mentor has applied.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {notApplied.map((m) => (
                                <li key={m.id} className="flex flex-wrap items-center gap-3 p-4 text-sm">
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{m.name}</span>
                                        <span className="text-muted-foreground text-xs">
                                            Joined {m.joined}
                                            {m.country ? ` · lives in ${m.country}` : ''}
                                            {m.sectors.length > 0 ? ` · ${m.sectors.map((x) => label(x)).join(', ')}` : ''}
                                            {m.reminded ? ` · reminded ${m.reminded}` : ''}
                                        </span>
                                    </span>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('mentorship.admin.remind', m.id), {}, { preserveScroll: true })}
                                    >
                                        <BellRing className="size-4" aria-hidden /> Remind
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
