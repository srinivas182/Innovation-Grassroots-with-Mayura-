import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Props {
    document: {
        id: number;
        title: string;
        body: string;
        status: string;
        version: number;
        reviewed: boolean;
        fingerprint: string;
        pdf: string | null;
    };
    signatures: { name: string; role: string; at: string }[];
    parties: { role: string; signed: boolean }[];
    canSign: boolean;
    mobile: string | null;
    codeSent: { channel: string; at: string } | null;
}

/** S6-C2 A deal document, signed in the app with a WhatsApp or SMS code. */
export default function LegalDocumentPage({ document: d, signatures, parties, canSign, mobile, codeSent }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [agree, setAgree] = useState(false);
    const [code, setCode] = useState('');
    const send = (channel: 'whatsapp' | 'sms') => router.post(route('investing.sign-code'), { channel }, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: d.title, href: `/documents/legal/${d.id}` }]}>
            <Head title={d.title} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow={`Template version ${d.version} · fingerprint ${d.fingerprint}`} title={d.title} />
                {!d.reviewed && (
                    <p className="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        This document comes from a starting template that a lawyer has not reviewed yet.
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    {parties.map((p, i) => (
                        <Badge key={i} variant={p.signed ? 'success' : 'warning'}>
                            {p.role}: {p.signed ? 'signed' : 'not signed yet'}
                        </Badge>
                    ))}
                    {d.status === 'void' && <Badge variant="neutral">Withdrawn</Badge>}
                </div>
                <div className="bg-card rounded-xl border p-4 text-sm whitespace-pre-line">{d.body}</div>
                {signatures.length > 0 && (
                    <ul className="text-muted-foreground text-xs">
                        {signatures.map((s) => (
                            <li key={`${s.name}-${s.at}`}>
                                Signed by {s.name} ({s.role}) on {s.at}
                            </li>
                        ))}
                    </ul>
                )}
                {d.pdf && (
                    <Button asChild variant="outline">
                        <a href={d.pdf}>Download the signed PDF</a>
                    </Button>
                )}
                {canSign && (
                    <section className="space-y-3 rounded-xl border p-4 text-sm">
                        <label className="flex items-start gap-2">
                            <Checkbox className="mt-0.5" checked={agree} onCheckedChange={(v) => setAgree(v === true)} aria-label="I agree" />I have
                            read this document and sign it.
                        </label>
                        <InputError message={errors.agree} />
                        {mobile === null ? (
                            <p className="text-amber-800 dark:text-amber-300">Add and verify a mobile number to receive the signing code.</p>
                        ) : (
                            <>
                                <p>
                                    We send a code to {mobile}.
                                    {codeSent && ` Sent by ${codeSent.channel === 'sms' ? 'SMS' : 'WhatsApp'} at ${codeSent.at}.`}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <Button size="sm" variant="outline" onClick={() => send('whatsapp')}>
                                        Send code by WhatsApp
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => send('sms')}>
                                        Send by SMS
                                    </Button>
                                </div>
                                <label className="block max-w-48 space-y-1">
                                    <span>6-digit code</span>
                                    <Input
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        maxLength={6}
                                        value={code}
                                        onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))}
                                    />
                                </label>
                                <InputError message={errors.code} />
                            </>
                        )}
                        <Button
                            disabled={!agree || code.length !== 6}
                            onClick={() => router.post(route('platform.legal.sign', d.id), { agree: true, code }, { preserveScroll: true })}
                        >
                            Sign
                        </Button>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
