import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

/** S7-D1 Stories, podcasts and articles in the back office. */
export default function StoriesAdmin({
    stories,
}: {
    stories: { id: number; title: string; kind: string; slug: string; venture: string | null; published: boolean; url: string }[];
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Stories', href: '/admin/stories' }]}>
            <Head title="Stories" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Stories, podcasts and articles"
                    description="Link each one to a live venture so readers can visit its public page."
                    actions={
                        <Button asChild>
                            <Link href={route('ecosystem.admin.stories.create')}>
                                <Plus className="size-4" /> New
                            </Link>
                        </Button>
                    }
                />
                <ul className="divide-y rounded-xl border text-sm">
                    {stories.length === 0 && <li className="text-muted-foreground p-3">Nothing yet.</li>}
                    {stories.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center gap-3 p-3">
                            <Link className="flex-1 font-medium" href={route('ecosystem.admin.stories.edit', s.id)}>
                                {s.title}
                            </Link>
                            <span className="text-muted-foreground">{s.kind}</span>
                            {s.venture && <span>{s.venture}</span>}
                            <Badge variant={s.published ? 'success' : 'neutral'}>{s.published ? 'Published' : 'Draft'}</Badge>
                            <a className="-my-2.5 inline-block py-2.5 underline" href={s.url}>
                                View
                            </a>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
