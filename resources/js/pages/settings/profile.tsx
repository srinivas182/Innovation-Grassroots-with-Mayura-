import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import DeleteUser from '@/components/delete-user';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { VerifiedBadge } from '@/components/verified-badge';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Profile settings',
        href: '/settings/profile',
    },
];

type CertificateRow = { code: string; course: string; issuedAt: string };

export default function Profile({
    mustVerifyEmail,
    status,
    certificates = [],
}: {
    mustVerifyEmail: boolean;
    status?: string;
    certificates?: CertificateRow[];
}) {
    const { auth } = usePage<SharedData>().props;

    const { data, setData, patch, errors, processing, recentlySuccessful } = useForm({
        name: auth.user.name,
        email: auth.user.email,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        patch(route('profile.update'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Profile settings" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Profile information" description="Update your name and email address" />
                    {auth.user.verified_at && <VerifiedBadge />}

                    <form onSubmit={submit} className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>

                            <Input
                                id="name"
                                className="mt-1 block w-full"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                required
                                autoComplete="name"
                                placeholder="Full name"
                            />

                            <InputError className="mt-2" message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">Email address</Label>

                            <Input
                                id="email"
                                type="email"
                                className="mt-1 block w-full"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                required
                                autoComplete="username"
                                placeholder="Email address"
                            />

                            <InputError className="mt-2" message={errors.email} />
                        </div>

                        {mustVerifyEmail && auth.user.email_verified_at === null && (
                            <div>
                                <p className="mt-2 text-sm text-neutral-800 dark:text-slate-200">
                                    Your email address is unverified.
                                    <Link
                                        href={route('verification.send')}
                                        method="post"
                                        as="button"
                                        className="rounded-md text-sm text-neutral-600 underline hover:text-neutral-900 focus:ring-2 focus:ring-offset-2 focus:outline-hidden dark:text-slate-200"
                                    >
                                        Click here to re-send the verification email.
                                    </Link>
                                </p>

                                {status === 'verification-link-sent' && (
                                    <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-300">
                                        A new verification link has been sent to your email address.
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="flex items-center gap-4">
                            <Button disabled={processing}>Save</Button>

                            <Transition
                                show={recentlySuccessful}
                                enter="transition ease-in-out"
                                enterFrom="opacity-0"
                                leave="transition ease-in-out"
                                leaveTo="opacity-0"
                            >
                                <p className="text-sm text-neutral-600 dark:text-slate-200">Saved</p>
                            </Transition>
                        </div>
                    </form>
                </div>

                <div className="space-y-4">
                    <HeadingSmall title="Certificates" description="Courses you have completed. Anyone can check a certificate with its code." />
                    {certificates.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            None yet.{' '}
                            <Link href="/learn" className="text-primary underline">
                                Start the Foundation track
                            </Link>
                            .
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {certificates.map((c) => (
                                <li key={c.code} className="flex items-center gap-3 p-3 text-sm">
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">{c.course}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {c.issuedAt} · {c.code}
                                        </span>
                                    </span>
                                    <a
                                        href={`/certificates/${c.code}`}
                                        className="text-primary inline-flex min-h-11 items-center text-sm font-medium"
                                    >
                                        View
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>

                <DeleteUser />
            </SettingsLayout>
        </AppLayout>
    );
}
