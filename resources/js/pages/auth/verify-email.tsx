// Components
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import { FormStatus } from '@/components/auth/form-status';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

export default function VerifyEmail({ status }: { status?: string }) {
    const { post, processing } = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('verification.send'));
    };

    return (
        <AuthLayout title="Check your inbox" description="We emailed you a link. Click it to confirm your email address, then come back here.">
            <Head title="Email verification" />

            {status === 'verification-link-sent' && <FormStatus message="A new link is on its way to the email you signed up with." />}

            <form onSubmit={submit} className="grid gap-4 text-center">
                <Button disabled={processing} variant="outline" size="lg" className="h-11 w-full">
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Resend verification email
                </Button>

                <TextLink href={route('logout')} method="post" className="mx-auto block text-sm">
                    Log out
                </TextLink>
            </form>
        </AuthLayout>
    );
}
