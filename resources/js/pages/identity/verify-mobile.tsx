import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, MessageCircle, Smartphone } from 'lucide-react';
import { FormEventHandler, useRef } from 'react';

import { FormStatus } from '@/components/auth/form-status';
import { ResendCode } from '@/components/auth/resend-code';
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
    const Icon = channel === 'sms' ? Smartphone : MessageCircle;

    // One submission at a time: the code can submit itself on the last digit and the button can be pressed too.
    const busy = useRef(false);
    // The code is passed in when the boxes submit themselves, because the form state may not have caught up yet.
    const verify = (code?: string) => {
        if (busy.current) return;
        busy.current = true;
        form.transform((data) => ({ ...data, code: code ?? data.code }));
        form.post(route('identity.mobile.verify'), {
            onError: () => form.reset('code'),
            onFinish: () => {
                busy.current = false;
            },
        });
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        verify();
    };

    const sendBy = (next: 'whatsapp' | 'sms', done: () => void) => {
        resend.transform(() => ({ channel: next }));
        resend.post(route('identity.mobile.send'), { preserveScroll: true, onSuccess: done });
    };

    return (
        <AuthLayout title="Verify your mobile" description="One last step: confirm your number so we can keep your account safe.">
            <Head title="Verify mobile" />

            <div className="bg-muted/60 mb-6 flex items-center gap-3 rounded-xl border px-4 py-3 text-sm">
                <span className="bg-primary/10 text-primary flex size-9 shrink-0 items-center justify-center rounded-lg">
                    <Icon className="size-[18px]" aria-hidden />
                </span>
                <span>
                    We sent a six-digit code by <strong>{channel === 'sms' ? 'SMS' : 'WhatsApp'}</strong> to{' '}
                    <strong className="whitespace-nowrap">{maskedMobile ?? 'your phone'}</strong>.
                </span>
            </div>

            <FormStatus message={status === 'code-sent' ? 'A new code is on its way.' : null} />

            <form onSubmit={submit} className="grid gap-5">
                <CodeInput
                    value={form.data.code}
                    onChange={(v) => form.setData('code', v)}
                    onComplete={(code) => verify(code)}
                    disabled={form.processing}
                    invalid={Boolean(form.errors.code)}
                />
                <InputError message={form.errors.code} className="text-center" />
                <Button type="submit" size="lg" className="h-11 w-full text-base" disabled={form.processing || form.data.code.length !== 6}>
                    {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                    Verify my number
                </Button>
            </form>

            <div className="mt-6 grid gap-3">
                <ResendCode
                    processing={resend.processing}
                    channel={channel}
                    onResend={(done) => sendBy(channel, done)}
                    onSwitchChannel={(next, done) => sendBy(next, done)}
                />
                <InputError message={resend.errors.code} className="text-center" />
                <p className="text-center text-sm">
                    <TextLink href={route('logout')} method="post" as="button">
                        Log out
                    </TextLink>
                </p>
            </div>
        </AuthLayout>
    );
}
