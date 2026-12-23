import { Head, Link } from '@inertiajs/react';

import { type ChallengeOptions, ChallengeFormFields, emptyChallenge } from '@/components/challenges/challenge-form';
import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';

type Row = { slug: string; title: string; phase: string; closes: string; submissions: number };

export default function ChallengeAdmin({
    organisation,
    challenges,
    options,
}: {
    organisation: { slug: string; name: string; verified: boolean };
    challenges: Row[];
    options: ChallengeOptions;
}) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}` },
                { title: 'Challenges', href: `/organisations/${organisation.slug}/challenges` },
            ]}
        >
            <Head title="Challenges" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={organisation.name}
                    title="Challenges"
                    description="Ask young innovators to solve a real problem. Winners go on to mentoring, a pilot or investors."
                />
                {!organisation.verified && (
                    <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        You can prepare challenges now. They go public once our team verifies your organisation.
                    </p>
                )}
                {challenges.length > 0 && (
                    <ul className="divide-y rounded-xl border text-sm">
                        {challenges.map((c) => (
                            <li key={c.slug} className="flex flex-wrap items-center gap-2 p-3">
                                <Link href={`/challenges/${c.slug}/manage`} className="flex-1 font-medium hover:underline">
                                    {c.title}
                                </Link>
                                <span className="text-muted-foreground text-xs">
                                    {plural(c.submissions, 'entry', 'entries')} · closes {c.closes}
                                </span>
                                <Badge variant={c.phase === 'open' ? 'success' : c.phase === 'draft' ? 'neutral' : 'info'}>{c.phase}</Badge>
                                <Link href={`/challenges/${c.slug}/edit`} className="text-xs underline">
                                    Edit
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <h2 className="font-semibold">New challenge</h2>
                <ChallengeFormFields
                    initial={emptyChallenge}
                    options={options}
                    submitLabel="Create draft"
                    onSubmit={(form) => form.post(route('ecosystem.challenges.store', organisation.slug))}
                />
            </div>
        </AppLayout>
    );
}
