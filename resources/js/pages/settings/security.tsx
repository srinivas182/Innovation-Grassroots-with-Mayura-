import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Monitor } from 'lucide-react';
import { FormEventHandler } from 'react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type SharedData } from '@/types';

interface SessionRow {
    id: string;
    ip: string | null;
    agent: string;
    lastActive: string;
    current: boolean;
}

export default function Security({ twoStep, sessions }: { twoStep: { enabled: boolean; required: boolean }; sessions: SessionRow[] }) {
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const form = useForm({ password: '' });

    const endOthers: FormEventHandler = (e) => {
        e.preventDefault();
        form.delete(route('identity.settings.sessions.destroy'), { preserveScroll: true, onFinish: () => form.reset('password') });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Security', href: '/settings/security' }]}>
            <Head title="Security" />
            <SettingsLayout>
                <div className="space-y-10">
                    <section className="space-y-4">
                        <HeadingSmall title="Two-step login" description="After your password we send a code to your verified mobile number." />
                        <label className="flex min-h-11 items-center gap-3 text-sm">
                            <Checkbox
                                checked={twoStep.enabled}
                                disabled={twoStep.required}
                                onCheckedChange={(v) =>
                                    router.patch(route('identity.settings.two-step'), { enabled: v === true }, { preserveScroll: true })
                                }
                                aria-label="Two-step login"
                            />
                            Ask for a code every time I log in
                            {twoStep.required && <Badge variant="info">Required for your role</Badge>}
                        </label>
                        <InputError message={errors.enabled} />
                    </section>

                    <section className="space-y-4">
                        <HeadingSmall title="Signed-in devices" description="Where your account is signed in right now." />
                        {sessions.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Device list is available when sessions are stored in the database.</p>
                        ) : (
                            <ul className="divide-y rounded-lg border">
                                {sessions.map((s) => (
                                    <li key={s.id} className="flex items-center gap-3 p-3 text-sm">
                                        <Monitor className="text-muted-foreground size-5" aria-hidden />
                                        <div className="flex-1">
                                            <div className="font-medium">{s.agent}</div>
                                            <div className="text-muted-foreground text-xs">
                                                {s.ip ?? 'Unknown address'} · {s.lastActive}
                                            </div>
                                        </div>
                                        {s.current && <Badge variant="success">This device</Badge>}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <form onSubmit={endOthers} className="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                            <div className="grid gap-2">
                                <Label htmlFor="password">Confirm with your password</Label>
                                <Input
                                    id="password"
                                    type="password"
                                    autoComplete="current-password"
                                    value={form.data.password}
                                    onChange={(e) => form.setData('password', e.target.value)}
                                />
                            </div>
                            <Button type="submit" variant="outline" disabled={form.processing || form.data.password === ''}>
                                Sign out other devices
                            </Button>
                            <InputError message={form.errors.password} className="sm:col-span-2" />
                            {flash?.status === 'sessions-ended' && (
                                <p className="text-sm text-green-700 sm:col-span-2">Other devices have been signed out.</p>
                            )}
                        </form>
                    </section>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
