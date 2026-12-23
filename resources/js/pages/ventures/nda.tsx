import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Props {
    venture: { slug: string; name: string };
    ndaText: string;
    version: string;
    accepted: boolean;
    mobile: string | null;
    codeSent: { channel: string; at: string } | null;
    back: string | null;
}

/** NDA signed in the app and confirmed with a one-time code by WhatsApp or SMS (S5-C2, decision 3). */
export default function Nda({ venture, ndaText, version, accepted, mobile, codeSent, back }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [agree, setAgree] = useState(false);
    const [code, setCode] = useState('');
    const send = (channel: 'whatsapp' | 'sms') => router.post(route('ventures.nda.code', venture.slug), { channel }, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: venture.name, href: `/ventures/${venture.slug}/nda` }]}>
            <Head title={`NDA · ${venture.name}`} />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Confidentiality"
                    title={`${venture.name} data room`}
                    description="The founders ask you to accept this agreement before opening their documents."
                />
                <div className="bg-card rounded-xl border p-4 text-sm whitespace-pre-line">{ndaText}</div>
                <p className="text-muted-foreground text-xs">Version {version}</p>
                {accepted ? (
                    <p className="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        You have accepted this NDA. Go back and open the document again.
                    </p>
                ) : (
                    <div className="space-y-4">
                        <label className="flex items-start gap-3 text-sm">
                            <Checkbox className="mt-0.5" checked={agree} onCheckedChange={(v) => setAgree(v === true)} aria-label="I accept" />I have
                            read and accept this confidentiality agreement.
                        </label>
                        <InputError message={errors.agree} />
                        {mobile === null ? (
                            <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                                Add a mobile number in your settings to receive the signing code.
                            </p>
                        ) : (
                            <div className="space-y-3 rounded-xl border p-4">
                                <p className="text-sm">
                                    To sign, we send a code to {mobile}.
                                    {codeSent && ` A code was sent by ${codeSent.channel === 'sms' ? 'SMS' : 'WhatsApp'} at ${codeSent.at}.`}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <Button size="sm" variant="outline" onClick={() => send('whatsapp')}>
                                        {codeSent ? 'Send again by WhatsApp' : 'Send code by WhatsApp'}
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => send('sms')}>
                                        Send by SMS instead
                                    </Button>
                                </div>
                                <InputError message={errors.mobile} />
                                <label className="block max-w-48 space-y-1 text-sm">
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
                            </div>
                        )}
                        <Button
                            disabled={!agree || code.length !== 6}
                            onClick={() => router.post(route('ventures.nda.accept', venture.slug), { agree: true, code, back })}
                        >
                            Sign and continue
                        </Button>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
