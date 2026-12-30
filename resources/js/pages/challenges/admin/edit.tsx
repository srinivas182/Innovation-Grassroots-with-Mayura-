import { Head, Link, router, usePage } from '@inertiajs/react';

import { type ChallengeForm, type ChallengeOptions, type Criterion, ChallengeFormFields } from '@/components/challenges/challenge-form';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    challenge: {
        slug: string;
        title: string;
        summary: string;
        brief: string;
        sector: string | null;
        prize_description: string;
        prize_value: number | null;
        sponsor_organisation_id: number | null;
        criteria: Criterion[];
        pathways: string[];
        nda_required: boolean;
        nda_text: string | null;
        opens_at: string;
        closes_at: string;
        phase: string;
    };
    organisation: { slug: string; name: string; verified: boolean };
    options: ChallengeOptions;
}

export default function EditChallenge({ challenge: c, organisation, options }: Props) {
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const initial: ChallengeForm = {
        title: c.title,
        summary: c.summary,
        brief: c.brief,
        sector: c.sector ?? '',
        prize_description: c.prize_description,
        prize_value: c.prize_value === null ? '' : String(c.prize_value),
        criteria: c.criteria,
        pathways: c.pathways,
        nda_required: c.nda_required,
        nda_text: c.nda_text ?? '',
        opens_at: c.opens_at,
        closes_at: c.closes_at,
        sponsor_organisation_id: c.sponsor_organisation_id === null ? '' : String(c.sponsor_organisation_id),
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}/challenges` },
                { title: c.title, href: `/challenges/${c.slug}/edit` },
            ]}
        >
            <Head title={c.title} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Challenge"
                    title={c.title}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={`/challenges/${c.slug}`}>View page</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={`/challenges/${c.slug}/manage`}>Entries and judging</Link>
                            </Button>
                            {c.phase === 'draft' && (
                                <Button onClick={() => router.post(route('ecosystem.challenges.publish', c.slug))}>Publish</Button>
                            )}
                        </div>
                    }
                />
                <Badge variant={c.phase === 'draft' ? 'neutral' : 'success'}>{c.phase}</Badge>
                <InputError message={errors.publish} />
                {flash?.status === 'challenge-published' && (
                    <p className="text-sm text-green-700 dark:text-green-300">Published on the public site.</p>
                )}
                {flash?.status === 'challenge-saved' && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                <ChallengeFormFields
                    initial={initial}
                    options={options}
                    submitLabel="Save"
                    lockedCriteria={c.phase !== 'draft' && c.phase !== 'upcoming'}
                    onSubmit={(form) => form.put(route('ecosystem.challenges.update', c.slug), { preserveScroll: true })}
                />
            </div>
        </AppLayout>
    );
}
