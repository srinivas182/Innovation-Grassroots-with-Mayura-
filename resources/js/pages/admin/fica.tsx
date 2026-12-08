import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Check {
    id: number;
    investor: string;
    email: string;
    identityVerified: boolean;
    status: string;
    source: string;
    details: string;
    partner: string | null;
    reference: string | null;
    note: string | null;
    overdue: boolean;
    submitted: string;
    expires: string | null;
}

function Row({ c, statuses }: { c: Check; statuses: Record<string, string> }) {
    const [reference, setReference] = useState('');
    const [note, setNote] = useState('');
    const decide = (decision: string) =>
        router.post(route('investing.admin.fica.decide', c.id), { decision, partner_reference: reference, note }, { preserveScroll: true });
    const open = c.status === 'submitted' || c.status === 'more_info';

    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <strong className="flex-1">
                    {c.investor} <span className="text-muted-foreground font-normal">{c.email}</span>
                </strong>
                {!c.identityVerified && <Badge variant="warning">Identity not approved</Badge>}
                {c.overdue && <Badge variant="danger">Over 2 working days</Badge>}
                <Badge variant={c.status === 'verified' ? 'success' : open ? 'info' : 'neutral'}>{statuses[c.status]}</Badge>
            </div>
            <p>
                <span className="text-muted-foreground">Source of funds:</span> {c.source}. {c.details}
            </p>
            <p className="text-muted-foreground text-xs">
                Submitted {c.submitted}
                {c.partner && <> · {c.partner}</>}
                {c.reference && <> · reference {c.reference}</>}
                {c.expires && <> · valid until {c.expires}</>} ·{' '}
                <a className="text-primary underline" href={route('investing.admin.fica.proof', c.id)}>
                    Proof of address
                </a>
            </p>
            {c.note && <p className="text-xs">Note: {c.note}</p>}
            {open && (
                <div className="flex flex-wrap items-center gap-2">
                    <Input
                        className="h-9 max-w-56"
                        aria-label={`FICA partner reference for ${c.investor}`}
                        placeholder="Partner's reference"
                        value={reference}
                        onChange={(e) => setReference(e.target.value)}
                    />
                    <Input
                        className="h-9 max-w-72"
                        aria-label={`Note to ${c.investor}`}
                        placeholder="Note to the investor"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <Button size="sm" onClick={() => decide('verified')}>
                        Verified
                    </Button>
                    <Button size="sm" variant="outline" onClick={() => decide('more_info')}>
                        Ask for more
                    </Button>
                    <Button size="sm" variant="destructive" onClick={() => decide('failed')}>
                        Not approved
                    </Button>
                </div>
            )}
        </li>
    );
}

/** S12.3 FICA checks waiting for a decision (target 2 working days), with the FICA partner's reference. */
export default function AdminFica({ checks, statuses, partner }: { checks: Check[]; statuses: Record<string, string>; partner: string | null }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'FICA checks', href: '/admin/fica' }]}>
            <Head title="FICA checks" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Phase 2"
                    title="FICA checks"
                    description={`${partner ? `${partner} is the FICA partner. ` : 'No FICA partner is active yet (Admin → Investment partners). '}Record its reference with every verification. A check lasts 12 months.`}
                />
                {checks.length === 0 && <p className="text-muted-foreground text-sm">No FICA checks yet.</p>}
                <ul className="divide-y rounded-xl border">
                    {checks.map((c) => (
                        <Row key={c.id} c={c} statuses={statuses} />
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
