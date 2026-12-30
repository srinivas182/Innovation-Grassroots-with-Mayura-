import { Head, Link, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Referral {
    id: number;
    venture: string;
    slug: string;
    kind: string;
    need: string;
    status: string;
    statusLabel: string;
    partner: string | null;
    contact: string | null;
    hqNote: string | null;
    outcome: string | null;
    asked: string;
}

/** S60 HQ's referral desk: refer each venture to a partner, and see whether it helped. */
export default function VentureReferrals({ referrals }: { referrals: Referral[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Venture referrals', href: '/admin/venture-referrals' }]}>
            <Head title="Venture referrals" />
            <div className="mx-auto w-full max-w-4xl space-y-4 p-4 md:p-6">
                <PageHeader
                    title="Venture referrals"
                    description="Approved ventures ask for help from a bank, lawyer, accountant, IP firm, SETA or DFI. Refer each to a partner; the founder says whether it helped."
                />
                {referrals.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No referrals asked yet.</p>
                ) : (
                    <ul className="space-y-3">
                        {referrals.map((r) => (
                            <Row key={r.id} r={r} />
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}

function Row({ r }: { r: Referral }) {
    const form = useForm({ action: 'refer', partner_name: r.partner ?? '', partner_contact: r.contact ?? '', hq_note: '' });
    const send = (action: string) => {
        form.transform((d) => ({ ...d, action }));
        form.post(route('ventures.admin.referrals.act', r.id), { preserveScroll: true });
    };
    return (
        <li className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-baseline gap-2">
                <Link href={`/ventures/${r.slug}/preview`} className="flex-1 font-semibold underline">
                    {r.venture}
                </Link>
                <Badge variant={r.status === 'requested' ? 'warning' : r.status === 'helped' ? 'success' : 'neutral'}>{r.statusLabel}</Badge>
            </div>
            <p>
                <strong>{r.kind}.</strong> {r.need}
            </p>
            <p className="text-muted-foreground text-xs">Asked {r.asked}</p>
            {r.partner && (
                <p className="text-xs">
                    Referred to {r.partner}
                    {r.contact ? ` (${r.contact})` : ''}
                    {r.outcome ? ` · Outcome: ${r.outcome}` : ''}
                </p>
            )}
            {(r.status === 'requested' || r.status === 'closed') && (
                <div className="grid gap-2 sm:grid-cols-3">
                    <div>
                        <Input
                            aria-label="Partner"
                            placeholder="Partner, e.g. FNB Business Hub"
                            value={form.data.partner_name}
                            onChange={(e) => form.setData('partner_name', e.target.value)}
                        />
                        <InputError message={form.errors.partner_name} />
                    </div>
                    <Input
                        aria-label="Contact"
                        placeholder="Contact person, phone or email"
                        value={form.data.partner_contact}
                        onChange={(e) => form.setData('partner_contact', e.target.value)}
                    />
                    <Input
                        aria-label="Note for the founder"
                        placeholder="Note for the founder"
                        value={form.data.hq_note}
                        onChange={(e) => form.setData('hq_note', e.target.value)}
                    />
                    <div className="flex gap-2 sm:col-span-3">
                        <Button size="sm" disabled={form.processing} onClick={() => send('refer')}>
                            Refer
                        </Button>
                        {r.status === 'requested' && (
                            <Button size="sm" variant="ghost" disabled={form.processing} onClick={() => send('close')}>
                                Close request
                            </Button>
                        )}
                    </div>
                </div>
            )}
        </li>
    );
}
