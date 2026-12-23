import { Head } from '@inertiajs/react';
import { Award, Gift } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';

interface Props {
    link: string;
    counts: { signedUp: number; verified: number; waiting: number; flagged: number };
    points: number;
    badges: string[];
    alumni: boolean;
    reward: { at: number; coupon: { code: string; used: boolean; expires: string | undefined } | null };
    leaderboard: { name: string; verified: number; points: number }[];
}

/** S8-D1 Your referral link, points, badges, reward and this month's leaderboard. */
export default function Referrals({ link, counts, points, badges, alumni, reward, leaderboard }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Invite people', href: '/referrals' }]}>
            <Head title="Invite people" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Referrals"
                    title="Invite people to Grassroots Enterprise"
                    description={`People count once they verify their mobile number. When ${reward.at} people you invited are verified, you get a free month of any monthly plan.`}
                />
                <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                    <label htmlFor="referral-link" className="font-semibold">
                        Your link
                    </label>
                    <Input id="referral-link" readOnly value={link} onFocus={(e) => e.currentTarget.select()} />
                </section>
                <div className="grid gap-3 sm:grid-cols-4">
                    <StatTile label="Signed up" value={`${counts.signedUp}`} />
                    <StatTile label="Verified" value={`${counts.verified}`} hint="These count" />
                    <StatTile label="Waiting to verify" value={`${counts.waiting}`} />
                    <StatTile label="Points" value={`${points}`} />
                </div>
                {counts.flagged > 0 && (
                    <p className="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        {counts.flagged} sign-up{counts.flagged === 1 ? '' : 's'} did not pass our checks and do not count unless our team clears
                        them.
                    </p>
                )}
                {(badges.length > 0 || alumni) && (
                    <div className="flex flex-wrap gap-2">
                        {alumni && <Badge variant="success">Alumni founder</Badge>}
                        {badges.map((b) => (
                            <Badge key={b} variant="success">
                                <Award className="size-3" aria-hidden /> {b}
                            </Badge>
                        ))}
                    </div>
                )}
                {reward.coupon && (
                    <section className="flex items-start gap-3 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <Gift className="mt-0.5 size-5 shrink-0" aria-hidden />
                        <p>
                            {reward.coupon.used ? (
                                'You used your free month. Thank you!'
                            ) : (
                                <>
                                    Your free month: use code <strong className="font-mono">{reward.coupon.code}</strong> at checkout before{' '}
                                    {reward.coupon.expires}.
                                </>
                            )}
                        </p>
                    </section>
                )}
                <section className="space-y-2">
                    <h2 className="font-semibold">This month&apos;s top inviters</h2>
                    {leaderboard.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Nobody yet this month.</p>
                    ) : (
                        <ol className="divide-y rounded-xl border text-sm">
                            {leaderboard.map((r, i) => (
                                <li key={`${r.name}-${i}`} className="flex items-center gap-3 p-3">
                                    <span className="w-6 font-semibold">{i + 1}</span>
                                    <span className="flex-1">{r.name}</span>
                                    <span className="text-muted-foreground">{r.verified} verified</span>
                                    <span className="font-semibold">{r.points} pts</span>
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
