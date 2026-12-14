import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle, Mail } from 'lucide-react';
import { FormEventHandler } from 'react';

import { FormStatus } from '@/components/auth/form-status';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

export default function ForgotPassword({ status }: { status?: string }) {
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('password.email'));
    };

    return (
        <AuthLayout
            title="Reset your password"
            description="Enter the email you signed up with and we'll send you a secure link to choose a new password."
        >
            <Head title="Forgot password" />

            <FormStatus message={status} />

            <form onSubmit={submit} className="grid gap-5">
                <div className="grid gap-2">
                    <Label htmlFor="email">Email address</Label>
                    <div className="relative">
                        <Mail className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden />
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            autoComplete="email"
                            value={data.email}
                            autoFocus
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="you@example.com"
                            className="pl-9"
                        />
                    </div>
                    <InputError message={errors.email} />
                </div>

                <Button size="lg" className="h-11 w-full text-base" disabled={processing}>
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    Send reset link
                </Button>
            </form>

            <p className="mt-8 text-center text-sm">
                <TextLink href={route('login')} className="inline-flex items-center gap-1.5 font-semibold">
                    <ArrowLeft className="size-4" aria-hidden /> Back to log in
                </TextLink>
            </p>
        </AuthLayout>
    );
}
