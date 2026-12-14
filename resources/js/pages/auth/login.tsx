import { Head, useForm } from '@inertiajs/react';
import { ArrowRight, LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import { FormStatus } from '@/components/auth/form-status';
import { SocialButtons } from '@/components/auth/social-buttons';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import AuthLayout from '@/layouts/auth-layout';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title="Welcome back" description="Log in to continue to your dashboard.">
            <Head title="Log in" />

            <FormStatus message={status} tone={status && status.startsWith('An account') ? 'info' : 'success'} />

            <div className="grid gap-6">
                <SocialButtons />

                <form className="grid gap-5" onSubmit={submit}>
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            autoFocus
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="you@example.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <div className="flex items-center">
                            <Label htmlFor="password">Password</Label>
                            {canResetPassword && (
                                <TextLink href={route('password.request')} className="ml-auto text-sm">
                                    Forgot password?
                                </TextLink>
                            )}
                        </div>
                        <PasswordInput
                            id="password"
                            required
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder="Your password"
                        />
                        <InputError message={errors.password} />
                    </div>

                    <label className="flex w-fit cursor-pointer items-center gap-3 text-sm">
                        <Checkbox id="remember" checked={data.remember} onCheckedChange={(v) => setData('remember', v === true)} />
                        Keep me logged in on this device
                    </label>

                    <Button type="submit" size="lg" className="mt-1 h-11 w-full text-base" disabled={processing}>
                        {processing ? <LoaderCircle className="size-4 animate-spin" /> : null}
                        Log in
                        {!processing && <ArrowRight className="size-4" aria-hidden />}
                    </Button>
                </form>

                <p className="text-muted-foreground text-center text-sm">
                    New to Grassroots Enterprise?{' '}
                    <TextLink href={route('register')} className="font-semibold">
                        Create a free account
                    </TextLink>
                </p>
            </div>
        </AuthLayout>
    );
}
