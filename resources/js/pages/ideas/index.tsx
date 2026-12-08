import { Head, Link, useForm } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

import { IdeaForm, type IdeaFields } from './form';

interface Props {
    ideas: { slug: string; title: string; status: string; statusLabel: string; registeredOn: string | null; unlocks: number; offers: number }[];
    sectors: string[];
    deals: Record<string, string>;
}

/** S8-C1 My ideas in the Idea Bank, and registering a new one. */
export default function Ideas({ ideas, sectors, deals }: Props) {
    const form = useForm<IdeaFields>({ title: '', teaser: '', body: '', sector: '', deal: 'either', asking_price: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'My ideas', href: '/ideas' }]}>
            <Head title="My ideas" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Idea Bank"
                    title="My ideas"
                    description="Register an idea to get a time-stamped fingerprint, then list it for buyers. They see the teaser; the full idea only after signing an NDA."
                />
                {ideas.length > 0 && (
                    <ul className="divide-y rounded-xl border text-sm">
                        {ideas.map((i) => (
                            <li key={i.slug} className="flex flex-wrap items-center gap-3 p-3">
                                <Link className="flex-1 font-medium underline" href={`/ideas/${i.slug}`}>
                                    {i.title}
                                </Link>
                                <Badge variant={i.status === 'listed' ? 'success' : 'neutral'}>{i.statusLabel}</Badge>
                                <span className="text-muted-foreground text-xs">
                                    {i.unlocks} NDAs · {i.offers} live offers
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                <section className="bg-card space-y-3 rounded-xl border p-4">
                    <h2 className="font-semibold">New idea</h2>
                    <IdeaForm data={form.data} setData={(k, v) => form.setData(k, v)} errors={form.errors} sectors={sectors} deals={deals} />
                    <Button disabled={form.processing} onClick={() => form.post(route('ventures.ideas.store'))}>
                        Save as a draft
                    </Button>
                </section>
            </div>
        </AppLayout>
    );
}
