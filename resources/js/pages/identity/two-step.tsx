import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import { CodeInput } from '@/components/code-input';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

export default function TwoStep({ maskedMobile, channel }: { maskedMobile: string; channel: 'whatsapp' | 'sms' }) {
    const form = useForm({ code: '' });
    const resend = useForm<{ code?: string }>({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('identity.two-step.verify'), { onError: () => form.reset('code') });
    };

    return (
        <AuthLayout
            title="Enter your login code"
            description={`For your security we sent a code to ${maskedMobile} by ${channel === 'sms' ? 'SMS' : 'WhatsApp'}.`}
        >
            <Head title="Login code" />
            <form onSubmit={submit} className="grid gap-4">
                <CodeInput value={form.data.code} onChange={(v) => form.setData('code', v)} disabled={form.processing} />
                <InputError message={form.errors.code} className="text-center" />
                <Button type="submit" disabled={form.processing || form.data.code.length !== 6}>
                    {form.processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Log in
                </Button>
            </form>
            <div className="text-muted-foreground flex flex-col items-center gap-2 text-sm">
                <Button variant="ghost" size="sm" disabled={resend.processing} onClick={() => resend.post(route('identity.two-step.resend'))}>
                    Send a new code
                </Button>
                <InputError message={resend.errors.code} />
                <TextLink href={route('login')}>Use a different account</TextLink>
            </div>
        </AuthLayout>
    );
}
