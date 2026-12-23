import { useMoney } from '@/lib/money';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Tally {
    members: number;
    yes: number;
    no: number;
    abstain: number;
    voted: number;
    quorum: number;
    quorate: boolean;
    passing: boolean;
}

interface Props {
    club: { slug: string; name: string; description: string | null; inviteCode: string | null };
    isChair: boolean;
    members: { id: number; name: string; role: string; pledge: number | null }[];
    pledged: number;
    myPledge: { amount: number; note: string | null } | null;
    proposals: {
        id: number;
        venture: string;
        slug: string;
        amount: number;
        rationale: string;
        by: string | null;
        status: string;
        closes: string;
        note: string | null;
        tally: Tally;
        myVote: string | null;
        ventureId: number;
        syndicate: { slug: string; status: string; target: number; committed: number; inEscrow: number; backers: number } | null;
        canConvert: boolean;
    }[];
    ventures: { id: number; name: string }[];
    pooledMoney: string;
    syndicatesAvailable?: boolean;
}

/** S9-C1 One club: members, pledges, proposals and votes. */
export default function Club({ club, members, pledged, myPledge, proposals, ventures, pooledMoney, syndicatesAvailable }: Props) {
    const rand = useMoney();
    const { flash } = usePage<SharedData>().props;
    const pledge = useForm({ amount: myPledge ? String(myPledge.amount) : '', note: myPledge?.note ?? '' });
    const propose = useForm({ venture_id: '', amount: '', rationale: '', days: '7' });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Investment clubs', href: '/investor/clubs' },
                { title: club.name, href: `/investor/clubs/${club.slug}` },
            ]}
        >
            <Head title={club.name} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Investment club" title={club.name} description={club.description ?? undefined} />
                <p className="flex items-start gap-2 rounded-xl bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                    <ShieldCheck className="mt-0.5 size-4 shrink-0" aria-hidden /> {pooledMoney}
                </p>
                <div className="grid gap-3 sm:grid-cols-3">
                    <StatTile label="Members" value={`${members.length}`} />
                    <StatTile label="Pledged in total" value={rand(pledged)} hint="Intentions, not money held" />
                    <StatTile label="Open votes" value={`${proposals.filter((p) => p.status === 'open').length}`} />
                </div>
                {club.inviteCode && (
                    <p className="text-sm">
                        Invite code for new members: <strong className="font-mono">{club.inviteCode}</strong>
                    </p>
                )}
                <section className="space-y-3">
                    <h2 className="font-semibold">Proposals</h2>
                    {proposals.length === 0 && <p className="text-muted-foreground text-sm">No proposals yet.</p>}
                    {proposals.map((p) => (
                        <article key={p.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link className="flex-1 font-semibold underline" href={`/investor/pitches/${p.slug}`}>
                                    {p.venture}: {rand(p.amount)}
                                </Link>
                                <Badge variant={p.status === 'passed' ? 'success' : p.status === 'failed' ? 'danger' : 'warning'}>
                                    {p.status === 'open' ? `Open until ${p.closes}` : p.status === 'passed' ? 'Passed' : 'Did not pass'}
                                </Badge>
                            </div>
                            <p className="whitespace-pre-line">{p.rationale}</p>
                            <p className="text-muted-foreground text-xs">
                                Proposed by {p.by ?? 'a former member'} · {p.tally.yes} for, {p.tally.no} against, {p.tally.abstain} abstained ·{' '}
                                {p.tally.voted} of {p.tally.members} voted ({p.tally.quorum} needed)
                            </p>
                            {p.note && <p>{p.note}</p>}
                            {p.status === 'open' && (
                                <div className="flex flex-wrap gap-2" role="group" aria-label={`Vote on ${p.venture}`}>
                                    {(
                                        [
                                            ['yes', 'For'],
                                            ['no', 'Against'],
                                            ['abstain', 'Abstain'],
                                        ] as const
                                    ).map(([v, label]) => (
                                        <Button
                                            key={v}
                                            size="sm"
                                            variant={p.myVote === v ? 'default' : 'outline'}
                                            aria-pressed={p.myVote === v}
                                            onClick={() => router.post(route('investing.clubs.vote', p.id), { vote: v }, { preserveScroll: true })}
                                        >
                                            {label}
                                        </Button>
                                    ))}
                                </div>
                            )}
                            {p.syndicate && (
                                <p>
                                    <Link className="underline" href={`/syndicates/${p.syndicate.slug}`}>
                                        Club syndicate
                                    </Link>{' '}
                                    · {p.syndicate.status} · {rand(p.syndicate.committed)} of {rand(p.syndicate.target)} committed ·{' '}
                                    {p.syndicate.backers} backers
                                </p>
                            )}
                            {p.canConvert && (
                                <Button asChild size="sm">
                                    <Link
                                        href={`/investor/syndicates/new?club_proposal_id=${p.id}&venture_id=${p.ventureId}&target=${p.amount}&name=${encodeURIComponent(`${club.name} in ${p.venture}`)}`}
                                    >
                                        Turn into a syndicate
                                    </Link>
                                </Button>
                            )}
                            {p.status === 'passed' && !p.syndicate && !p.canConvert && (
                                <Link className="underline" href={`/investor/pitches/${p.slug}/workspace`}>
                                    {syndicatesAvailable
                                        ? 'Waiting for the proposer to open a syndicate, or commit in your own name'
                                        : 'Commit in your own name in the investor workspace'}
                                </Link>
                            )}
                        </article>
                    ))}
                </section>
                <div className="grid gap-4 md:grid-cols-2">
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Your pledge</h2>
                        <p className="text-muted-foreground">What you intend to put towards club investments. A record only; nothing is collected.</p>
                        <label className="block space-y-1">
                            <span>Amount (R)</span>
                            <Input type="number" min={0} value={pledge.data.amount} onChange={(e) => pledge.setData('amount', e.target.value)} />
                            <InputError message={pledge.errors.amount} />
                        </label>
                        <label className="block space-y-1">
                            <span>Note (optional)</span>
                            <Input value={pledge.data.note} onChange={(e) => pledge.setData('note', e.target.value)} />
                        </label>
                        {flash?.status === 'pledge-saved' && <p className="text-green-700 dark:text-green-300">Saved.</p>}
                        <Button variant="outline" onClick={() => pledge.post(route('investing.clubs.pledge', club.slug), { preserveScroll: true })}>
                            Save my pledge
                        </Button>
                    </section>
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Propose a venture</h2>
                        <label className="block space-y-1">
                            <span>Listed venture</span>
                            <select
                                className="border-input bg-background h-11 w-full rounded-md border px-3"
                                value={propose.data.venture_id}
                                onChange={(e) => propose.setData('venture_id', e.target.value)}
                            >
                                <option value="">Choose</option>
                                {ventures.map((v) => (
                                    <option key={v.id} value={v.id}>
                                        {v.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={propose.errors.venture_id} />
                        </label>
                        <div className="grid grid-cols-2 gap-3">
                            <label className="space-y-1">
                                <span>Club amount (R)</span>
                                <Input type="number" value={propose.data.amount} onChange={(e) => propose.setData('amount', e.target.value)} />
                                <InputError message={propose.errors.amount} />
                            </label>
                            <label className="space-y-1">
                                <span>Vote open for (days)</span>
                                <Input
                                    type="number"
                                    min={3}
                                    max={14}
                                    value={propose.data.days}
                                    onChange={(e) => propose.setData('days', e.target.value)}
                                />
                            </label>
                        </div>
                        <label className="block space-y-1">
                            <span>Why</span>
                            <Textarea rows={3} value={propose.data.rationale} onChange={(e) => propose.setData('rationale', e.target.value)} />
                            <InputError message={propose.errors.rationale} />
                        </label>
                        <p className="text-muted-foreground text-xs">Passes with more votes for than against, if at least half the members vote.</p>
                        <Button
                            onClick={() =>
                                propose.post(route('investing.clubs.propose', club.slug), { preserveScroll: true, onSuccess: () => propose.reset() })
                            }
                        >
                            Put it to a vote
                        </Button>
                    </section>
                </div>
                <section className="space-y-2 text-sm">
                    <h2 className="font-semibold">Members</h2>
                    <ul className="divide-y rounded-xl border">
                        {members.map((m) => (
                            <li key={m.id} className="flex items-center gap-3 p-3">
                                <span className="flex-1">{m.name}</span>
                                {m.role === 'chair' && <Badge variant="neutral">Chair</Badge>}
                                <span className="text-muted-foreground">{m.pledge === null ? 'No pledge' : rand(m.pledge)}</span>
                            </li>
                        ))}
                    </ul>
                    <Button size="sm" variant="ghost" onClick={() => router.post(route('investing.clubs.leave', club.slug))}>
                        Leave the club
                    </Button>
                </section>
            </div>
        </AppLayout>
    );
}
