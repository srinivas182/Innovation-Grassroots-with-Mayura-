import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Membership {
    id: number;
    organisation: string;
    status: 'invited' | 'active';
    home: boolean;
}

/** S19.3 The organisations a mentor belongs to: accept invitations, join with a code, choose a home organisation. */
export default function MentorOrganisations({ memberships, isMentor }: { memberships: Membership[]; isMentor: boolean }) {
    const join = useForm({ code: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        join.post(route('mentorship.organisations.join'), { preserveScroll: true, onSuccess: () => join.reset() });
    };
    const act = (id: number, action: string) => router.post(route('mentorship.organisations.respond', id), { action }, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Organisations', href: '/mentor/organisations' }]}>
            <Head title="My organisations" />
            <div className="mx-auto max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title="My organisations"
                    description="Support organisations run mentor communities. Your home organisation is shown on your profile; you can still mentor any team on the platform."
                />
                {!isMentor && (
                    <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        Apply to mentor first. Invitations wait for you.
                    </p>
                )}
                <ul className="divide-y rounded-xl border">
                    {memberships.length === 0 && (
                        <li className="text-muted-foreground p-4 text-sm">You are not in any organisation&apos;s community yet.</li>
                    )}
                    {memberships.map((m) => (
                        <li key={m.id} className="flex flex-wrap items-center gap-2 p-3 text-sm">
                            <span className="flex-1 font-medium">{m.organisation}</span>
                            {m.home && <Badge variant="success">Home</Badge>}
                            {m.status === 'invited' ? (
                                <>
                                    <Button size="sm" disabled={!isMentor} onClick={() => act(m.id, 'accept')}>
                                        Accept
                                    </Button>
                                    <Button size="sm" variant="outline" onClick={() => act(m.id, 'decline')}>
                                        Decline
                                    </Button>
                                </>
                            ) : (
                                <>
                                    {!m.home && (
                                        <Button size="sm" variant="outline" onClick={() => act(m.id, 'home')}>
                                            Make home
                                        </Button>
                                    )}
                                    <Button size="sm" variant="ghost" onClick={() => act(m.id, 'leave')}>
                                        Leave
                                    </Button>
                                </>
                            )}
                        </li>
                    ))}
                </ul>
                {isMentor && (
                    <form onSubmit={submit} className="bg-card space-y-2 rounded-xl border p-4">
                        <Label htmlFor="org-code">Join with a mentor code</Label>
                        <div className="flex gap-2">
                            <Input id="org-code" value={join.data.code} onChange={(e) => join.setData('code', e.target.value)} />
                            <Button type="submit" disabled={join.processing}>
                                Join
                            </Button>
                        </div>
                        <InputError message={join.errors.code} />
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
