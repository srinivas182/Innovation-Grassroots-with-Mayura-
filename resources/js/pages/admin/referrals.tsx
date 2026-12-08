import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

/** S8-D1 Referrals flagged by the fraud checks. Clearing one makes it count. */
export default function AdminReferrals({
    flagged,
}: {
    flagged: { id: number; name: string; referrer: string | null; reason: string; joined: string | null; verified: boolean }[];
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Referral checks', href: '/admin/referrals' }]}>
            <Head title="Referral checks" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Back office"
                    title="Referral checks"
                    description="Flagged referrals do not count for points or rewards. Clear one only after checking it is a real, separate person."
                />
                {flagged.length === 0 && <p className="text-muted-foreground text-sm">Nothing flagged.</p>}
                <ul className="divide-y rounded-xl border text-sm">
                    {flagged.map((f) => (
                        <li key={f.id} className="flex flex-wrap items-center gap-3 p-3">
                            <span className="flex-1">
                                <strong>{f.name}</strong>, invited by {f.referrer ?? 'unknown'} · joined {f.joined}
                                <span className="text-muted-foreground block">{f.reason}</span>
                            </span>
                            <Badge variant={f.verified ? 'success' : 'neutral'}>{f.verified ? 'Verified' : 'Not verified'}</Badge>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => router.post(route('ecosystem.admin.referrals.clear', f.id), {}, { preserveScroll: true })}
                            >
                                Clear the flag
                            </Button>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
