import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

export default function PagesAdmin({
    pages,
}: {
    pages: { id: number; title: string; slug: string; url: string; published: boolean; updatedAt: string | null }[];
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Pages', href: '/admin/pages' }]}>
            <Head title="Pages" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Pages"
                    description="Publish and edit public pages without a developer."
                    actions={
                        <Button asChild>
                            <Link href={route('ecosystem.admin.pages.create')}>
                                <Plus className="size-4" /> New page
                            </Link>
                        </Button>
                    }
                />
                <ul className="divide-y rounded-xl border">
                    {pages.map((p) => (
                        <li key={p.id} className="flex flex-wrap items-center gap-3 p-4 text-sm">
                            <Link
                                href={route('ecosystem.admin.pages.edit', p.id)}
                                className="text-primary min-w-0 flex-1 font-medium hover:underline"
                            >
                                {p.title}
                                <span className="text-muted-foreground block text-xs font-normal">{p.url}</span>
                            </Link>
                            <span className="text-muted-foreground text-xs">Updated {p.updatedAt}</span>
                            {p.published ? <Badge variant="success">Published</Badge> : <Badge variant="neutral">Draft</Badge>}
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
