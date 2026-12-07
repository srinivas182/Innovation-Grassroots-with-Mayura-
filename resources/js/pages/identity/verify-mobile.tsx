import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import { CodeInput } from '@/components/code-input';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

interface Props {
    maskedMobile: string | null;
    channel: 'whatsapp' | 'sms';
    status?: string;
}

export default function VerifyMobile({ maskedMobile, channel, status }: Props) {
    const form = useForm({ code: '' });
    const resend = useForm<{ channel: 'whatsapp' | 'sms'; code?: string }>({ channel });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('identity.mobile.verify'), { onError: () => form.reset('code') });
    };

    const sendBy = (next: 'whatsapp' | 'sms') => {
        resend.transform(() => ({ channel: next }));
        resend.post(route('identity.mobile.send'), { preserveScroll: true });
    };

    return (
        <AuthLayout
            title="Verify your mobile number"
            description={`We sent a six-digit code to ${maskedMobile ?? 'your phone'} by ${channel === 'sms' ? 'SMS' : 'WhatsApp'}.`}
        >
            <Head title="Verify mobile" />
            {status === 'code-sent' && (
                <p className="text-center text-sm font-medium text-green-700" role="status">
                    A new code is on its way.
                </p>
            )}
            <form onSubmit={submit} className="grid gap-4">
                <CodeInput value={form.data.code} onChange={(v) => form.setData('code', v)} disabled={form.processing} />
                <InputError message={form.errors.code} className="text-center" />
                <Button type="submit" disabled={form.processing || form.data.code.length !== 6}>
                    {form.processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Verify
                </Button>
            </form>
            <div className="text-muted-foreground grid gap-2 text-center text-sm">
                <span>Didn't get it?</span>
                <div className="flex justify-center gap-2">
                    <Button variant="outline" size="sm" disabled={resend.processing} onClick={() => sendBy('whatsapp')}>
                        Resend by WhatsApp
                    </Button>
                    <Button variant="outline" size="sm" disabled={resend.processing} onClick={() => sendBy('sms')}>
                        Send by SMS
                    </Button>
                </div>
                <InputError message={resend.errors.code} />
                <TextLink href={route('logout')} method="post" as="button" className="mx-auto">
                    Log out
                </TextLink>
            </div>
        </AuthLayout>
    );
}
