import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle, Mail, MessageCircle, Smartphone } from 'lucide-react';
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
    mobileDone?: boolean;
    emailDone?: boolean;
    maskedEmail?: string;
}

const STATUS: Record<string, string> = {
    'code-sent': 'A new phone code is on its way.',
    'email-code-sent': 'A new email code is on its way.',
    'mobile-verified': 'Your phone is confirmed. Now the email code.',
    'email-verified': 'Your email is confirmed. Now the phone code.',
};

/** S26 Part A Confirm the phone and the email on one screen; each has its own six-digit code. */
export default function VerifyMobile({ maskedMobile, channel, status, mobileDone = false, emailDone = true, maskedEmail = '' }: Props) {
    const form = useForm({ code: '' });
    const email = useForm({ email_code: '' });
    const resend = useForm<{ channel: 'whatsapp' | 'sms'; code?: string }>({ channel });
    const resendEmail = useForm<{ email_code?: string }>({});
    const Icon = channel === 'sms' ? Smartphone : MessageCircle;

    // One submission at a time: the code can submit itself on the last digit and the button can be pressed too.
    const busy = useRef(false);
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
    const verifyEmail = (code?: string) => {
        if (busy.current) return;
        busy.current = true;
        email.transform((data) => ({ ...data, email_code: code ?? data.email_code }));
        email.post(route('identity.email-code.verify'), {
            onError: () => email.reset('email_code'),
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

    const Done = ({ text }: { text: string }) => (
        <p className="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
            <CheckCircle2 className="size-5" aria-hidden /> {text}
        </p>
    );

    return (
        <AuthLayout
            title="Confirm your phone and email"
            description="We sent a six-digit code to each. This keeps your account safe and makes sure messages reach you."
        >
            <Head title="Confirm phone and email" />
            <FormStatus message={status ? (STATUS[status] ?? null) : null} />

            <section aria-labelledby="phone-h" className="grid gap-4">
                <h2 id="phone-h" className="font-semibold">
                    1. Your phone
                </h2>
                {mobileDone ? (
                    <Done text="Phone confirmed" />
                ) : (
                    <>
                        <div className="bg-muted/60 flex items-center gap-3 rounded-xl border px-4 py-3 text-sm">
                            <span className="bg-primary/10 flex size-9 shrink-0 items-center justify-center rounded-lg text-[#0b5f46] dark:text-emerald-200">
                                <Icon className="size-[18px]" aria-hidden />
                            </span>
                            <span>
                                Code sent by <strong>{channel === 'sms' ? 'SMS' : 'WhatsApp'}</strong> to{' '}
                                <strong className="whitespace-nowrap">{maskedMobile ?? 'your phone'}</strong>.
                            </span>
                        </div>
                        <form onSubmit={submit} className="grid gap-4">
                            <CodeInput
                                value={form.data.code}
                                onChange={(v) => form.setData('code', v)}
                                onComplete={(code) => verify(code)}
                                disabled={form.processing}
                                invalid={Boolean(form.errors.code)}
                            />
                            <InputError message={form.errors.code} className="text-center" />
                            <Button
                                type="submit"
                                size="lg"
                                className="h-11 w-full text-base"
                                disabled={form.processing || form.data.code.length !== 6}
                            >
                                {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                                Confirm my phone
                            </Button>
                        </form>
                        <ResendCode
                            processing={resend.processing}
                            channel={channel}
                            onResend={(done) => sendBy(channel, done)}
                            onSwitchChannel={(next, done) => sendBy(next, done)}
                        />
                        <InputError message={resend.errors.code} className="text-center" />
                    </>
                )}
            </section>

            <section aria-labelledby="email-h" className="mt-8 grid gap-4">
                <h2 id="email-h" className="font-semibold">
                    2. Your email
                </h2>
                {emailDone ? (
                    <Done text="Email confirmed" />
                ) : (
                    <>
                        <div className="bg-muted/60 flex items-center gap-3 rounded-xl border px-4 py-3 text-sm">
                            <span className="bg-primary/10 flex size-9 shrink-0 items-center justify-center rounded-lg text-[#0b5f46] dark:text-emerald-200">
                                <Mail className="size-[18px]" aria-hidden />
                            </span>
                            <span>
                                Code sent to <strong className="break-all">{maskedEmail}</strong>. Check your spam folder if it is not there.
                            </span>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                verifyEmail();
                            }}
                            className="grid gap-4"
                        >
                            {/* QA 23 Dec: phone first, then email. The email boxes wait (and take the cursor) once the phone is confirmed. */}
                            {!mobileDone && <p className="text-muted-foreground text-center text-sm">Confirm your phone first.</p>}
                            <CodeInput
                                value={email.data.email_code}
                                onChange={(v) => email.setData('email_code', v)}
                                onComplete={(code) => verifyEmail(code)}
                                disabled={email.processing || !mobileDone}
                                autoFocus={mobileDone}
                                invalid={Boolean(email.errors.email_code)}
                            />
                            <InputError message={email.errors.email_code} className="text-center" />
                            <Button
                                type="submit"
                                size="lg"
                                variant={mobileDone ? 'default' : 'outline'}
                                className="h-11 w-full text-base"
                                disabled={email.processing || !mobileDone || email.data.email_code.length !== 6}
                            >
                                {email.processing && <LoaderCircle className="size-4 animate-spin" />}
                                Confirm my email
                            </Button>
                        </form>
                        <p className="text-center text-sm">
                            <button
                                type="button"
                                className="text-primary font-medium underline-offset-4 hover:underline disabled:opacity-50"
                                disabled={resendEmail.processing}
                                onClick={() => resendEmail.post(route('identity.email-code.send'), { preserveScroll: true })}
                            >
                                Send a new email code
                            </button>
                        </p>
                        <InputError message={resendEmail.errors.email_code} className="text-center" />
                    </>
                )}
            </section>

            <p className="mt-8 text-center text-sm">
                <TextLink href={route('logout')} method="post" as="button">
                    Log out
                </TextLink>
            </p>
        </AuthLayout>
    );
}
