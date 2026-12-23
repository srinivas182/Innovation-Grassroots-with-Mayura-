import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Row {
    id: number;
    slug: string;
    name: string;
    provider: string;
    type: string;
    deadline: string | null;
    alwaysOpen: boolean;
    published: boolean;
    lastChecked: string | null;
    stale: boolean;
    tracked: number;
}

export default function FundingAdmin({ programmes }: { programmes: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Funding Hub', href: '/admin/funding' }]}>
            <Head title="Funding Hub directory" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Funding Hub directory"
                    description="Check each programme against its official site at least every 90 days."
                    actions={
                        <Button asChild>
                            <Link href={route('ecosystem.admin.funding.create')}>
                                <Plus className="size-4" /> Add programme
                            </Link>
                        </Button>
                    }
                />
                <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                {['Programme', 'Type', 'Deadline', 'Tracked by', 'Last checked', 'Status'].map((h) => (
                                    <th key={h} className="p-3 font-medium">
                                        {h}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {programmes.map((p) => (
                                <tr key={p.id}>
                                    <td className="p-3">
                                        <Link
                                            className="text-primary font-medium hover:underline"
                                            href={route('ecosystem.admin.funding.edit', p.slug)}
                                        >
                                            {p.name}
                                        </Link>
                                        <div className="text-muted-foreground text-xs">{p.provider}</div>
                                    </td>
                                    <td className="p-3">{p.type}</td>
                                    <td className="p-3">{p.deadline ?? (p.alwaysOpen ? 'Always open' : 'Varies')}</td>
                                    <td className="p-3">{p.tracked}</td>
                                    <td className={p.stale ? 'p-3 font-medium text-amber-700 dark:text-amber-300' : 'p-3'}>
                                        {p.lastChecked ?? 'Never'}
                                    </td>
                                    <td className="p-3">
                                        {p.published ? <Badge variant="success">Published</Badge> : <Badge variant="neutral">Hidden</Badge>}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
