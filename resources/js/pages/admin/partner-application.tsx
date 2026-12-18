import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, XCircle } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

type Check = { key: string; label: string; passed: boolean | null; note: string | null; by: string | null; at: string | null };
interface Props {
    application: {
        id: number;
        company: string;
        registration: string;
        regulator: string | null;
        licence: string | null;
        roles: string[];
        integration: string;
        fees: string | null;
        website: string | null;
        contact: string;
        email: string;
        mobile: string | null;
        technical: string | null;
        message: string | null;
        status: string;
        statusLabel: string;
        received: string;
        contract: { name: string; url: string } | null;
        contractSignedOn: string | null;
        contractExpiresOn: string | null;
        submittedBy: string | null;
        decisionNote: string | null;
        partnerId: number | null;
    };
    checks: Check[];
    missing: string[];
    canApprove: boolean;
    isAdmin: boolean;
}

function CheckRow({ id, check, editable }: { id: number; check: Check; editable: boolean }) {
    const form = useForm({ passed: check.passed ?? true, note: check.note ?? '' });
    const Icon = check.passed === true ? CheckCircle2 : check.passed === false ? XCircle : Circle;

    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex items-start gap-2">
                <Icon
                    className={`mt-0.5 size-4 shrink-0 ${check.passed === true ? 'text-emerald-600' : check.passed === false ? 'text-destructive' : 'text-muted-foreground'}`}
                    aria-hidden
                />
                <div className="flex-1">
                    <p className="font-medium">{check.label}</p>
                    {check.by && (
                        <p className="text-muted-foreground text-xs">
                            {check.passed ? 'Passed' : 'Failed'}, {check.by}, {check.at}
                            {check.note ? `: ${check.note}` : ''}
                        </p>
                    )}
                </div>
            </div>
            {editable && (
                <div className="flex flex-wrap items-end gap-2 pl-6">
                    <label className="min-w-56 flex-1 space-y-1">
                        <span className="text-xs">What you checked (reference or link)</span>
                        <Input value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                    </label>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                            form.transform((d) => ({ ...d, passed: true }));
                            form.put(route('investing.admin.partner-applications.check', [id, check.key]), { preserveScroll: true });
                        }}
                    >
                        Passed
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                            form.transform((d) => ({ ...d, passed: false }));
                            form.put(route('investing.admin.partner-applications.check', [id, check.key]), { preserveScroll: true });
                        }}
                    >
                        Failed
                    </Button>
                    <InputError message={form.errors.note} className="w-full" />
                </div>
            )}
        </li>
    );
}

/** S22.3 One partner application: checks, the signed contract, sending for approval and the second person's decision. */
export default function PartnerApplicationPage({ application: a, checks, missing, canApprove, isAdmin }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const open = !['approved', 'rejected'].includes(a.status);
    const contract = useForm<{ file: File | null; signed_on: string; expires_on: string }>({
        file: null,
        signed_on: a.contractSignedOn ?? '',
        expires_on: a.contractExpiresOn ?? '',
    });
    const [note, setNote] = useState('');
    const detail = (label: string, value: string | null) =>
        value ? (
            <div className="grid grid-cols-3 gap-2 py-1">
                <dt className="text-muted-foreground">{label}</dt>
                <dd className="col-span-2 break-words">{value}</dd>
            </div>
        ) : null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Partner applications', href: '/admin/partner-applications' },
                { title: a.company, href: `/admin/partner-applications/${a.id}` },
            ]}
        >
            <Head title={a.company} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow={`Application received ${a.received}`} title={a.company} description={a.roles.join(' · ')} />
                <Badge variant={a.status === 'approved' ? 'success' : a.status === 'rejected' ? 'neutral' : 'warning'}>{a.statusLabel}</Badge>
                {a.decisionNote && <p className="rounded-lg border p-3 text-sm">{a.decisionNote}</p>}
                <section className="rounded-xl border p-4 text-sm">
                    <dl className="divide-y">
                        {detail('CIPC number', a.registration)}
                        {detail('Regulator', a.regulator)}
                        {detail('Licence number', a.licence)}
                        {detail('Works', a.integration)}
                        {detail('Fees', a.fees)}
                        {detail('Website', a.website)}
                        {detail('Contact', `${a.contact} · ${a.email}${a.mobile ? ` · ${a.mobile}` : ''}`)}
                        {detail('Technical contact', a.technical)}
                        {detail('Message', a.message)}
                    </dl>
                </section>
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Checks</h2>
                    <ul className="divide-y rounded-xl border">
                        {checks.map((c) => (
                            <CheckRow key={c.key} id={a.id} check={c} editable={isAdmin && open && a.status !== 'awaiting_approval'} />
                        ))}
                    </ul>
                </section>
                <section className="space-y-2 rounded-xl border p-4 text-sm">
                    <h2 className="text-lg font-semibold">Signed contract</h2>
                    {a.contract ? (
                        <p>
                            <a className="text-primary underline" href={a.contract.url}>
                                {a.contract.name}
                            </a>{' '}
                            · signed {a.contractSignedOn} · ends {a.contractExpiresOn}
                        </p>
                    ) : (
                        <p className="text-muted-foreground">Not uploaded yet.</p>
                    )}
                    {isAdmin && open && a.status !== 'awaiting_approval' && (
                        <div className="flex flex-wrap items-end gap-2">
                            <input
                                type="file"
                                accept="application/pdf"
                                aria-label="Signed contract (PDF)"
                                onChange={(e) => contract.setData('file', e.target.files?.[0] ?? null)}
                            />
                            <label className="space-y-1">
                                <span className="block text-xs">Signed on</span>
                                <Input type="date" value={contract.data.signed_on} onChange={(e) => contract.setData('signed_on', e.target.value)} />
                            </label>
                            <label className="space-y-1">
                                <span className="block text-xs">Ends on</span>
                                <Input
                                    type="date"
                                    value={contract.data.expires_on}
                                    onChange={(e) => contract.setData('expires_on', e.target.value)}
                                />
                            </label>
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={!contract.data.file || contract.processing}
                                onClick={() =>
                                    contract.post(route('investing.admin.partner-applications.contract', a.id), {
                                        forceFormData: true,
                                        preserveScroll: true,
                                    })
                                }
                            >
                                Upload
                            </Button>
                            <InputError
                                message={contract.errors.file ?? contract.errors.signed_on ?? contract.errors.expires_on}
                                className="w-full"
                            />
                        </div>
                    )}
                </section>
                {isAdmin && open && (
                    <section className="space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="text-lg font-semibold">Decision</h2>
                        {a.status !== 'awaiting_approval' ? (
                            <>
                                {missing.length > 0 && (
                                    <ul className="list-disc pl-5">
                                        {missing.map((m) => (
                                            <li key={m}>{m}</li>
                                        ))}
                                    </ul>
                                )}
                                <Button
                                    disabled={missing.length > 0}
                                    onClick={() =>
                                        router.post(route('investing.admin.partner-applications.submit', a.id), {}, { preserveScroll: true })
                                    }
                                >
                                    Send for approval
                                </Button>
                            </>
                        ) : (
                            <p>
                                Sent for approval by {a.submittedBy}.{' '}
                                {canApprove
                                    ? 'Approve to add the partner (switched off until you assign its roles).'
                                    : 'A different administrator must approve it.'}
                            </p>
                        )}
                        <label className="block space-y-1">
                            <span>Note (needed to reject; shared with the applicant)</span>
                            <Textarea rows={2} value={note} onChange={(e) => setNote(e.target.value)} />
                        </label>
                        <div className="flex flex-wrap gap-2">
                            {canApprove && (
                                <Button
                                    onClick={() =>
                                        router.post(route('investing.admin.partner-applications.decide', a.id), { decision: 'approve', note })
                                    }
                                >
                                    Approve and add the partner
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        route('investing.admin.partner-applications.decide', a.id),
                                        { decision: 'reject', note },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Reject
                            </Button>
                        </div>
                        <InputError message={errors.application ?? errors.note} />
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
