import { Head } from '@inertiajs/react';
import { Download } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';

interface Props {
    version: string;
    totals: { people: number; current: number; older: number; withdrawn: number; openRequests: number };
    notYet: { id: number; name: string; joined: string | null }[];
    events: { name: string; userId: number | null; what: string; version: string; how: string; at: string; ip: string }[];
}

/** S24 POPIA consent register: who gave permission to hold their information, when, which version and how. */
export default function ConsentRegister({ version, totals, notYet, events }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Consent register', href: '/admin/consents' }]}>
            <Head title="Consent register" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Consent register"
                    description={`Proof of permission to hold each person's information under POPIA. Current statement: version ${version}. People who have not given permission for this version are asked when they next sign in.`}
                    actions={
                        <Button asChild variant="outline">
                            <a href="/admin/consents.csv">
                                <Download className="size-4" aria-hidden /> Download CSV
                            </a>
                        </Button>
                    }
                />
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <StatTile label="People" value={String(totals.people)} />
                    <StatTile label={`Permission given (v${version})`} value={String(totals.current)} />
                    <StatTile label="On an older version" value={String(totals.older)} hint="Asked again on next sign-in" />
                    <StatTile label="Withdrawn" value={String(totals.withdrawn)} />
                    <StatTile label="Open deletion requests" value={String(totals.openRequests)} hint="POPIA cases" />
                </div>

                <section className="space-y-2">
                    <h2 className="font-semibold">Not given for this version yet</h2>
                    {notYet.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Everyone has given permission for the current version.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {notYet.map((u) => (
                                <li key={u.id} className="flex flex-wrap justify-between gap-2 p-3">
                                    <span>{u.name}</span>
                                    <span className="text-muted-foreground text-xs">Joined {u.joined}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-2">
                    <h2 className="font-semibold">Recent consent events</h2>
                    {events.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Nothing recorded yet.</p>
                    ) : (
                        <div tabIndex={0} role="region" aria-label="Consent events" className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left text-xs">
                                    <tr>
                                        <th className="p-2">Person</th>
                                        <th className="p-2">What</th>
                                        <th className="p-2">Version</th>
                                        <th className="p-2">How</th>
                                        <th className="p-2">When</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {events.map((e, i) => (
                                        <tr key={i} className="border-t">
                                            <td className="p-2">{e.name}</td>
                                            <td className="p-2">{e.what}</td>
                                            <td className="p-2">{e.version}</td>
                                            <td className="p-2">{e.how}</td>
                                            <td className="p-2 whitespace-nowrap">{e.at}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
