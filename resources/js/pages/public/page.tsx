import { Head } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import PublicLayout from '@/layouts/public-layout';

export default function ContentPage({ page }: { page: { title: string; html: string; draft: boolean; updatedAt: string | null } }) {
    return (
        <PublicLayout>
            <Head title={page.title} />
            <article className="mx-auto max-w-3xl px-4 py-10 md:py-14">
                {page.draft && (
                    <Badge variant="warning" className="mb-4">
                        Draft: only staff can see this page
                    </Badge>
                )}
                <h1 className="font-display text-4xl font-semibold">{page.title}</h1>
                {page.updatedAt && <p className="text-muted-foreground mt-2 text-sm">Last updated {page.updatedAt}</p>}
                {/* Server-rendered from Markdown with raw HTML stripped and unsafe links removed. */}
                <div className="page-content mt-8" dangerouslySetInnerHTML={{ __html: page.html }} />
            </article>
        </PublicLayout>
    );
}
