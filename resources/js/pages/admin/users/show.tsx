import { Head, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { pretty } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Person {
    id: number;
    name: string;
    email: string;
    mobile: string | null;
    roles: string[];
    status: string;
    verified: boolean;
    joined: string | null;
    suspensionReason: string | null;
    isSelf: boolean;
}
type Event = {
    id: number;
    action: string;
    actor: string | null;
    at: string;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
};

export default function UserShow({
    person,
    roles,
    pendingRoles,
    history,
}: {
    person: Person;
    roles: string[];
    pendingRoles: string[];
    history: Event[];
}) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ roles: string[] }>({ roles: person.roles });
    const suspend = useForm({ reason: '' });
    const toggle = (r: string, on: boolean) => form.setData('roles', on ? [...form.data.roles, r] : form.data.roles.filter((x) => x !== r));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Users', href: '/admin/users' },
                { title: person.name, href: `/admin/users/${person.id}` },
            ]}
        >
            <Head title={person.name} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title={person.name}
                    description={`${person.email}${person.mobile ? ` · ${person.mobile}` : ''} · joined ${person.joined}`}
                />
                <div className="flex flex-wrap gap-2">
                    <Badge variant={person.status === 'active' ? 'success' : 'danger'}>{pretty(person.status)}</Badge>
                    {person.verified && <Badge variant="success">Identity verified</Badge>}
                </div>
                {flash?.status === 'roles-awaiting-approval' && (
                    <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        Saved. The administrator role waits for a second administrator to approve.
                    </p>
                )}
                <form
                    className="bg-card space-y-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(route('identity.admin.users.roles', person.id), { preserveScroll: true });
                    }}
                >
                    <h2 className="font-semibold">Roles</h2>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        {roles.map((r) => (
                            <label key={r} className="flex min-h-11 items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.data.roles.includes(r)}
                                    onCheckedChange={(v) => toggle(r, v === true)}
                                    aria-label={pretty(r)}
                                />
                                {pretty(r)}
                                {pendingRoles.includes(r) && <Badge variant="warning">Waiting</Badge>}
                            </label>
                        ))}
                    </div>
                    <InputError message={form.errors.roles} />
                    <Button type="submit" disabled={form.processing}>
                        Save roles
                    </Button>
                </form>
                {!person.isSelf && (
                    <section className="bg-card space-y-3 rounded-xl border p-4">
                        <h2 className="font-semibold">Access</h2>
                        {person.status === 'suspended' ? (
                            <>
                                {person.suspensionReason && <p className="text-sm">Reason: {person.suspensionReason}</p>}
                                <Button onClick={() => router.post(route('identity.admin.users.restore', person.id), {}, { preserveScroll: true })}>
                                    Restore account
                                </Button>
                            </>
                        ) : (
                            <form
                                className="space-y-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    suspend.post(route('identity.admin.users.suspend', person.id), { preserveScroll: true });
                                }}
                            >
                                <Textarea
                                    rows={2}
                                    aria-label="Reason"
                                    placeholder="Reason (kept in the audit log)"
                                    value={suspend.data.reason}
                                    onChange={(e) => suspend.setData('reason', e.target.value)}
                                />
                                <InputError message={suspend.errors.reason} />
                                <Button type="submit" variant="destructive" disabled={suspend.data.reason.length < 5}>
                                    Suspend account
                                </Button>
                            </form>
                        )}
                    </section>
                )}
                <section className="space-y-2">
                    <h2 className="font-semibold">Audit history</h2>
                    {history.length === 0 && <p className="text-muted-foreground text-sm">Nothing yet.</p>}
                    <ol className="space-y-2 text-sm">
                        {history.map((e) => (
                            <li key={e.id} className="border-l-2 pl-3">
                                <p className="font-medium">{e.action}</p>
                                <p className="text-muted-foreground text-xs">
                                    {e.at} · by {e.actor ?? 'system'}
                                </p>
                                {(e.before || e.after) && (
                                    <p className="text-muted-foreground font-mono text-xs break-all">
                                        {e.before && `before ${JSON.stringify(e.before)}`} {e.after && `after ${JSON.stringify(e.after)}`}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
        </AppLayout>
    );
}
