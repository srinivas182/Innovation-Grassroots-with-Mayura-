import { Head, useForm, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { DataStatement, type StatementPart } from '@/components/privacy/data-statement';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Textarea } from '@/components/ui/textarea';
import AuthLayout from '@/layouts/auth-layout';

interface Props {
    statement: StatementPart[];
    version: string;
    renewal: boolean;
    deletionRequestedOn: string | null;
}

/** S24 POPIA: permission to hold your personal information, asked on its own before you use the platform. */
export default function DataConsentPage({ statement, version, renewal, deletionRequestedOn }: Props) {
    const agree = useForm({ agree: false as boolean });
    const decline = useForm({ confirm: false as boolean, reason: '' });
    const [declining, setDeclining] = useState(false);
    const { auth } = usePage<{ auth: { user: { name: string } | null } }>().props;

    return (
        <AuthLayout
            title={renewal ? 'We have updated how we use your information' : 'Your information, your permission'}
            description={`${auth?.user?.name ? `${auth.user.name.split(' ')[0]}, before` : 'Before'} you continue, please read what we hold about you and why. South Africa's Protection of Personal Information Act (POPIA) requires your permission.`}
        >
            <Head title="Permission to hold your information" />
            <div className="space-y-5">
                {deletionRequestedOn && (
                    <p className="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        You asked us to close your account on {deletionRequestedOn}. Our team will finish this within 30 days and let you know. If you
                        changed your mind, give permission below and nothing will be deleted.
                    </p>
                )}
                <div className="bg-muted/40 rounded-xl border p-4">
                    <DataStatement parts={statement} />
                    <p className="text-muted-foreground mt-3 text-xs">
                        Full details in our{' '}
                        <a href="/privacy" target="_blank" className="text-primary underline">
                            privacy notice
                        </a>
                        . Version {version}.
                    </p>
                </div>

                <form
                    className="space-y-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        agree.post(route('identity.data-consent.store'));
                    }}
                >
                    <label className="flex cursor-pointer items-start gap-3 text-sm">
                        <Checkbox className="mt-0.5" checked={agree.data.agree} onCheckedChange={(v) => agree.setData('agree', v === true)} />
                        <span>I give Grassroots Enterprise permission to hold and use my personal information as described above.</span>
                    </label>
                    <InputError message={agree.errors.agree} />
                    <Button type="submit" className="w-full" disabled={agree.processing}>
                        <ShieldCheck className="size-4" aria-hidden /> Give permission and continue
                    </Button>
                </form>

                {!deletionRequestedOn &&
                    (declining ? (
                        <form
                            className="space-y-3 rounded-xl border p-4 text-sm"
                            onSubmit={(e) => {
                                e.preventDefault();
                                decline.post(route('identity.data-consent.withdraw'));
                            }}
                        >
                            <p>
                                Without this permission we cannot run your account. We will open a request to close it and delete your information,
                                apart from records the law requires us to keep.
                            </p>
                            <label className="block space-y-1">
                                <span>Anything you want us to know? (optional)</span>
                                <Textarea rows={2} value={decline.data.reason} onChange={(e) => decline.setData('reason', e.target.value)} />
                            </label>
                            <label className="flex cursor-pointer items-start gap-3">
                                <Checkbox
                                    className="mt-0.5"
                                    checked={decline.data.confirm}
                                    onCheckedChange={(v) => decline.setData('confirm', v === true)}
                                />
                                <span>I understand my account will be closed.</span>
                            </label>
                            <InputError message={decline.errors.confirm} />
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" variant="destructive" disabled={decline.processing}>
                                    Ask to close my account
                                </Button>
                                <Button type="button" variant="ghost" onClick={() => setDeclining(false)}>
                                    Cancel
                                </Button>
                            </div>
                        </form>
                    ) : (
                        <button
                            type="button"
                            className="text-muted-foreground w-full text-center text-sm underline"
                            onClick={() => setDeclining(true)}
                        >
                            I do not agree
                        </button>
                    ))}
            </div>
        </AuthLayout>
    );
}
