import { Head, Link, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Row = { slug: string; name: string; type: string; registration: string | null; licence: string; verified: boolean; created: string | null };

/** Staff check the CIPC or NPO number, then verify so the branded page goes public. */
export default function OrganisationVerification({ organisations }: { organisations: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Organisations', href: '/admin/organisations' }]}>
            <Head title="Organisations" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Organisations"
                    description="Check the CIPC number on BizPortal or the NPO number on the NPO register before verifying."
                />
                {organisations.length === 0 && <p className="text-muted-foreground text-sm">No organisations yet.</p>}
                <ul className="divide-y rounded-xl border">
                    {organisations.map((o) => (
                        <li key={o.slug} className="flex flex-wrap items-center gap-3 p-4 text-sm">
                            <div className="min-w-48 flex-1">
                                <Link href={`/organisations/${o.slug}`} className="font-medium hover:underline">
                                    {o.name}
                                </Link>
                                <p className="text-muted-foreground text-xs">
                                    {o.type} · {o.registration ?? 'no number'} · {o.licence} licence · registered {o.created}
                                </p>
                            </div>
                            {o.verified ? (
                                <Badge variant="success">Verified</Badge>
                            ) : (
                                <Button
                                    size="sm"
                                    onClick={() => router.post(route('ecosystem.admin.organisations.verify', o.slug), {}, { preserveScroll: true })}
                                >
                                    Verify
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
