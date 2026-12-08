import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { InvestorCheckNotice, LargeCommitmentWarning } from '@/components/investing/investor-protection';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';
import { type SharedData } from '@/types';

import { type SyndicateCard } from './syndicates';

interface Props {
    syndicate: SyndicateCard & {
        terms: string | null;
        nominee: string | null;
        nomineeReference: string | null;
        escrow: string | null;
        cancelReason: string | null;
        leadRecord: {
            verifiedInvestments: number;
            syndicatesLed: number;
            academy: boolean;
            leadAmount: number | null;
            leadStake: number;
            conflicts: string | null;
            followers: number;
        };
    };
    isLead: boolean;
    leadId: number;
    following: boolean;
    exit: {
        value: number;
        percent: number;
        gross: number;
        capital: number;
        carry: number;
        net: number;
        mine: { capital: number; gross: number; carry: number; net: number } | null;
    } | null;
    ficaCurrent: boolean;
    suggested: number;
    mine: { id: number; amount: number; status: string; active: boolean; document: number | null } | null;
    backers: { name: string; amount: number; status: string }[];
    checkNeeded: boolean;
    warnAbove: number | null;
    updates: { title: string; body: string; at: string }[];
}

/** S14.1 and S14.3 A syndicate: terms, carry, nominee and lead record before anyone commits; backing through escrow. */
export default function SyndicateShow({
    syndicate: s,
    isLead,
    leadId,
    following,
    exit,
    ficaCurrent,
    checkNeeded,
    warnAbove,
    suggested,
    mine,
    backers,
    updates,
}: Props) {
    const money = useMoney();
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const form = useForm<{ amount: string; risks: boolean; large_ack: boolean }>({ amount: String(suggested), risks: false, large_ack: false });
    const [reason, setReason] = useState('');
    const update = useForm({ title: '', body: '' });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Syndicates', href: '/investor/syndicates' },
                { title: s.name, href: `/syndicates/${s.slug}` },
            ]}
        >
            <Head title={s.name} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow={`Syndicate · ${s.statusLabel}`} title={s.name} description={`Investing in ${s.venture}, led by ${s.lead}.`} />
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <ProgressBar
                        value={s.target > 0 ? Math.min(100, Math.round((s.committed / s.target) * 100)) : 0}
                        label={`${money(s.committed)} of ${money(s.target)} committed`}
                    />
                    <dl className="grid gap-2 sm:grid-cols-2">
                        <div>
                            <dt className="text-muted-foreground">Lead's carry</dt>
                            <dd className="font-medium">{s.carry} of the profit, only from gains when sold. No management fee.</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Smallest backing</dt>
                            <dd className="font-medium">{money(s.minimum)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Money held by</dt>
                            <dd className="font-medium">{s.escrow ?? 'the escrow partner'} until the round is verified</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Shares held by</dt>
                            <dd className="font-medium">
                                {s.nominee ?? 'the nominee partner'}
                                {s.nomineeReference && <> · reference {s.nomineeReference}</>}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Lead's record</dt>
                            <dd className="font-medium">
                                {s.leadRecord.verifiedInvestments} verified investment{s.leadRecord.verifiedInvestments === 1 ? '' : 's'},{' '}
                                {s.leadRecord.syndicatesLed} syndicate{s.leadRecord.syndicatesLed === 1 ? '' : 's'} invested
                                {s.leadRecord.academy && ', Angel Investor Academy'}
                                {' · '}
                                {s.leadRecord.followers} follower{s.leadRecord.followers === 1 ? '' : 's'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Lead's own money</dt>
                            <dd className="font-medium">
                                {s.leadRecord.leadAmount !== null ? `${money(s.leadRecord.leadAmount)} promised` : 'Not stated'} ·{' '}
                                {money(s.leadRecord.leadStake)} committed so far
                            </dd>
                        </div>
                        <div className="sm:col-span-2">
                            <dt className="text-muted-foreground">Lead's conflicts of interest</dt>
                            <dd className="font-medium whitespace-pre-line">
                                {s.leadRecord.conflicts ?? 'Not declared (opened before declarations were required)'}
                            </dd>
                        </div>
                        {s.closesAt && (
                            <div>
                                <dt className="text-muted-foreground">Closes</dt>
                                <dd className="font-medium">{s.closesAt}</dd>
                            </div>
                        )}
                    </dl>
                    {s.terms && <p className="whitespace-pre-line">{s.terms}</p>}
                    <p>
                        <Link className="underline" href={`/investor/pitches/${s.ventureSlug}`}>
                            Read {s.venture}'s pitch
                        </Link>
                    </p>
                    {s.cancelReason && <p className="text-destructive">Cancelled: {s.cancelReason}</p>}
                    {!isLead && (
                        <Button
                            size="sm"
                            variant={following ? 'default' : 'outline'}
                            onClick={() => router.post(route('investing.syndicates.follow', leadId), {}, { preserveScroll: true })}
                        >
                            {following ? `Following ${s.lead}` : `Follow ${s.lead} for future syndicates`}
                        </Button>
                    )}
                </section>

                {exit && (
                    <section className="space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Exit</h2>
                        <p>
                            The company was valued at {money(exit.value)}; the syndicate's {exit.percent}% is worth {money(exit.gross)} before carry.
                            Carry is paid only on profit, what comes back above the {money(exit.capital)} backers put in: {money(exit.carry)} in
                            total.
                        </p>
                        {exit.mine && (
                            <p className="font-medium">
                                Your line: put in {money(exit.mine.capital)}, share {money(exit.mine.gross)}, carry {money(exit.mine.carry)}, you
                                receive {money(exit.mine.net)}.
                            </p>
                        )}
                    </section>
                )}

                {mine ? (
                    <section className="rounded-xl border p-4 text-sm">
                        You are backing {money(mine.amount)} · <Badge variant="info">{mine.status}</Badge>{' '}
                        {mine.document && (
                            <Link className="underline" href={`/documents/legal/${mine.document}`}>
                                Agreement
                            </Link>
                        )}
                    </section>
                ) : (
                    s.status === 'open' &&
                    (!isLead || s.leadRecord.leadStake < s.minimum) && (
                        <form
                            className="space-y-3 rounded-xl border p-4 text-sm"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(route('investing.syndicates.back', s.slug));
                            }}
                        >
                            <h2 className="font-semibold">{isLead ? 'Put in your own money' : 'Back this syndicate'}</h2>
                            {isLead && (
                                <p>Back your own syndicate with at least the smallest backing before you close it. Backers see what you put in.</p>
                            )}
                            {checkNeeded && <InvestorCheckNotice back={`/syndicates/${s.slug}`} />}
                            {!ficaCurrent && (
                                <p>
                                    Complete <Link href="/investor/fica">FICA for investing</Link> first.
                                </p>
                            )}
                            <Input
                                aria-label="Amount in rand"
                                type="number"
                                value={form.data.amount}
                                onChange={(e) => form.setData('amount', e.target.value)}
                            />
                            <InputError message={form.errors.amount ?? errors.amount} />
                            <label className="flex min-h-11 items-start gap-2">
                                <Checkbox
                                    checked={form.data.risks}
                                    onCheckedChange={(v) => form.setData('risks', v === true)}
                                    aria-label="I understand the risks"
                                />
                                <span>I understand early-stage investments can lose all their value and are hard to sell.</span>
                            </label>
                            <InputError message={form.errors.risks} />
                            <LargeCommitmentWarning
                                amount={Number(form.data.amount)}
                                warnAbove={warnAbove}
                                checked={form.data.large_ack}
                                onChange={(v) => form.setData('large_ack', v)}
                                error={form.errors.large_ack}
                            />
                            <Button type="submit" disabled={form.processing || !ficaCurrent || checkNeeded}>
                                Prepare my agreement
                            </Button>
                        </form>
                    )
                )}

                {(isLead || mine) && (
                    <section className="space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Updates from the lead</h2>
                        {updates.length === 0 && <p className="text-muted-foreground">No updates yet.</p>}
                        {updates.map((u, i) => (
                            <article key={i} className="space-y-1">
                                <p className="font-medium">
                                    {u.title} <span className="text-muted-foreground text-xs font-normal">{u.at}</span>
                                </p>
                                <p className="whitespace-pre-line">{u.body}</p>
                            </article>
                        ))}
                        {isLead && (
                            <form
                                className="space-y-2 border-t pt-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    update.post(route('investing.syndicates.updates', s.slug), {
                                        preserveScroll: true,
                                        onSuccess: () => update.reset(),
                                    });
                                }}
                            >
                                <Input
                                    aria-label="Update title"
                                    placeholder="Title"
                                    value={update.data.title}
                                    onChange={(e) => update.setData('title', e.target.value)}
                                />
                                <InputError message={update.errors.title} />
                                <textarea
                                    aria-label="Update for backers"
                                    className="border-input bg-background min-h-24 w-full rounded-md border p-3"
                                    value={update.data.body}
                                    onChange={(e) => update.setData('body', e.target.value)}
                                />
                                <InputError message={update.errors.body} />
                                <Button type="submit" size="sm" disabled={update.processing}>
                                    Send to backers
                                </Button>
                            </form>
                        )}
                    </section>
                )}

                {isLead && (
                    <section className="space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Your backers</h2>
                        {backers.length === 0 && <p className="text-muted-foreground">No backers yet.</p>}
                        <ul className="divide-y">
                            {backers.map((b, i) => (
                                <li key={i} className="flex justify-between py-2">
                                    <span>{b.name}</span>
                                    <span>
                                        {money(b.amount)} · {b.status}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <InputError message={errors.syndicate} />
                        {s.status === 'open' && (
                            <Button
                                variant="outline"
                                onClick={() => router.post(route('investing.syndicates.close', s.slug), {}, { preserveScroll: true })}
                            >
                                Close to new backers
                            </Button>
                        )}
                        {['open', 'closed'].includes(s.status) && (
                            <div className="flex flex-wrap items-center gap-2">
                                <Input
                                    className="max-w-80"
                                    aria-label="Reason for cancelling"
                                    placeholder="Reason (sent to backers)"
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                />
                                <Button
                                    variant="destructive"
                                    onClick={() => router.post(route('investing.syndicates.cancel', s.slug), { reason }, { preserveScroll: true })}
                                >
                                    Cancel the syndicate
                                </Button>
                            </div>
                        )}
                        <InputError message={errors.reason} />
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
