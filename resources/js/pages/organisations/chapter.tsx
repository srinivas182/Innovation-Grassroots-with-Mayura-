import { Head, useForm, usePage } from '@inertiajs/react';
import { Award } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Row {
    name: string;
    code: string;
    signups: number;
    courses: number;
    events: number;
    points: number;
    badges: string[];
}

interface Props {
    organisation: { slug: string; name: string };
    isAdmin: boolean;
    myLink: string | null;
    leaderboard: Row[];
    participation: { month: string; signups: number; verified: number; coursesCompleted: number; inTeams: number; eventsAttended: number }[];
    points: { signup: number; course: number; event: number };
}

/** S7-B1 Campus chapter: ambassadors, links, leaderboard and the participation report (CA-01 to CA-03, SO-09). */
export default function Chapter({ organisation, isAdmin, myLink, leaderboard, participation, points }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ email: '' });

    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}` },
                { title: 'Chapter', href: `/organisations/${organisation.slug}/chapter` },
            ]}
        >
            <Head title={`${organisation.name} chapter`} />
            <div className="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Campus chapter"
                    title={organisation.name}
                    description={`Points: ${points.signup} for each verified sign-up, ${points.course} for each course they finish, ${points.event} for each chapter event they attend. Points and badges only.`}
                />
                {myLink && (
                    <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Your referral link</h2>
                        <Input readOnly value={myLink} onFocus={(e) => e.currentTarget.select()} aria-label="Referral link" />
                        <p className="text-muted-foreground">People who join through it count for you and the chapter.</p>
                    </section>
                )}
                <section className="space-y-2">
                    <h2 className="font-semibold">Leaderboard</h2>
                    <ol className="divide-y rounded-xl border text-sm">
                        {leaderboard.length === 0 && <li className="text-muted-foreground p-3">No ambassadors yet.</li>}
                        {leaderboard.map((r, i) => (
                            <li key={r.code} className="flex flex-wrap items-center gap-3 p-3">
                                <span className="w-6 font-semibold">{i + 1}</span>
                                <span className="flex-1 font-medium">{r.name}</span>
                                {r.badges.map((b) => (
                                    <Badge key={b} variant="success">
                                        <Award className="size-3" /> {b}
                                    </Badge>
                                ))}
                                <span className="text-muted-foreground text-xs">
                                    {r.signups} sign-ups · {r.courses} courses · {r.events} events
                                </span>
                                <span className="font-semibold">{r.points} pts</span>
                            </li>
                        ))}
                    </ol>
                </section>
                {isAdmin && (
                    <>
                        <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <h2 className="font-semibold">Add an ambassador</h2>
                            <div className="flex flex-wrap gap-2">
                                <Input
                                    className="max-w-80"
                                    type="email"
                                    placeholder="Their email on the platform"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                                <Button
                                    onClick={() =>
                                        form.post(route('ecosystem.chapter.ambassadors', organisation.slug), {
                                            preserveScroll: true,
                                            onSuccess: () => form.reset(),
                                        })
                                    }
                                >
                                    Add
                                </Button>
                            </div>
                            <InputError message={form.errors.email} />
                            {flash?.status === 'ambassador-added' && <p className="text-green-700">Added. They have their link.</p>}
                        </section>
                        <section className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="flex-1 font-semibold">Participation report</h2>
                                <Button asChild size="sm" variant="outline">
                                    <a href={`/organisations/${organisation.slug}/participation.csv`}>Download CSV</a>
                                </Button>
                            </div>
                            <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
                                <table className="w-full text-left text-sm">
                                    <thead className="bg-surface text-muted-foreground text-xs">
                                        <tr>
                                            {['Month', 'Sign-ups', 'Verified', 'Courses completed', 'Joined teams', 'Event attendance'].map((h) => (
                                                <th key={h} className="p-2">
                                                    {h}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {participation.map((r) => (
                                            <tr key={r.month} className="border-t">
                                                <td className="p-2">{r.month}</td>
                                                <td className="p-2">{r.signups}</td>
                                                <td className="p-2">{r.verified}</td>
                                                <td className="p-2">{r.coursesCompleted}</td>
                                                <td className="p-2">{r.inTeams}</td>
                                                <td className="p-2">{r.eventsAttended}</td>
                                            </tr>
                                        ))}
                                        {participation.length === 0 && (
                                            <tr>
                                                <td colSpan={6} className="text-muted-foreground p-2">
                                                    No activity yet.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
