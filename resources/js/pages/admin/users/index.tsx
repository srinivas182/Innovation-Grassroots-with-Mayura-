import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { pretty } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Pager, type Paginated } from '@/components/ui/pager';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Row = { id: number; name: string; email: string; mobile: string | null; roles: string[]; status: string; verified: boolean };
type Grant = { id: number; user: string; userId: number; role: string; requestedBy: string; mine: boolean };
type Filters = { q: string | null; role: string | null; status: string | null };
const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';

export default function Users({
    users,
    filters,
    roles,
    statuses,
    pending,
}: {
    users: Paginated<Row>;
    filters: Filters;
    roles: string[];
    statuses: string[];
    pending: Grant[];
}) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [q, setQ] = useState(filters.q ?? '');
    const go = (next: Partial<Filters>) => router.get('/admin/users', { ...filters, q, ...next }, { preserveState: true, replace: true });
    const search: FormEventHandler = (e) => {
        e.preventDefault();
        go({ q });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Users', href: '/admin/users' }]}>
            <Head title="Users" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Administrators" title="Users, roles and permissions" description="Every change is written to the audit log." />
                {pending.length > 0 && (
                    <section className="space-y-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-300">
                        <h2 className="font-semibold">Waiting for a second administrator</h2>
                        {pending.map((g) => (
                            <div key={g.id} className="flex flex-wrap items-center gap-2">
                                <span className="flex-1">
                                    Make{' '}
                                    <Link href={`/admin/users/${g.userId}`} className="font-medium underline">
                                        {g.user}
                                    </Link>{' '}
                                    {pretty(g.role)} · asked by {g.requestedBy}
                                </span>
                                {g.mine ? (
                                    <span className="text-muted-foreground text-xs">You asked; another administrator must decide.</span>
                                ) : (
                                    <>
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                router.post(
                                                    route('identity.admin.users.grants.decide', g.id),
                                                    { decision: 'approve' },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Approve
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    route('identity.admin.users.grants.decide', g.id),
                                                    { decision: 'decline' },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Decline
                                        </Button>
                                    </>
                                )}
                            </div>
                        ))}
                        <InputError message={errors.grant} />
                    </section>
                )}
                <form onSubmit={search} className="flex flex-wrap gap-2">
                    <Input
                        aria-label="Search"
                        className="max-w-xs"
                        placeholder="Name, email or mobile"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                    />
                    <select
                        aria-label="Role"
                        className={selectClass}
                        value={filters.role ?? ''}
                        onChange={(e) => go({ role: e.target.value || null })}
                    >
                        <option value="">Any role</option>
                        {roles.map((r) => (
                            <option key={r} value={r}>
                                {pretty(r)}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Status"
                        className={selectClass}
                        value={filters.status ?? ''}
                        onChange={(e) => go({ status: e.target.value || null })}
                    >
                        <option value="">Any status</option>
                        {statuses.map((s) => (
                            <option key={s} value={s}>
                                {pretty(s)}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                </form>
                <ul className="divide-y rounded-xl border text-sm">
                    {users.data.map((u) => (
                        <li key={u.id} className="flex flex-wrap items-center gap-2 p-3">
                            <div className="min-w-48 flex-1">
                                <Link href={`/admin/users/${u.id}`} className="font-medium hover:underline">
                                    {u.name}
                                </Link>
                                <p className="text-muted-foreground text-xs">
                                    {u.email}
                                    {u.mobile && ` · ${u.mobile}`}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {u.roles.map((r) => (
                                    <Badge key={r} variant="neutral">
                                        {pretty(r)}
                                    </Badge>
                                ))}
                                {u.verified && <Badge variant="success">Verified</Badge>}
                                {u.status !== 'active' && <Badge variant="danger">{pretty(u.status)}</Badge>}
                            </div>
                        </li>
                    ))}
                    {users.data.length === 0 && <li className="text-muted-foreground p-4">No one matches.</li>}
                </ul>
                <Pager page={users} />
            </div>
        </AppLayout>
    );
}
