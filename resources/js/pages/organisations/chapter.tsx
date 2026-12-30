import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Award, Coins } from 'lucide-react';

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
    entries: number;
    points: number;
    badges: string[];
}

interface Props {
    organisation: { slug: string; name: string };
    isAdmin: boolean;
    myLink: string | null;
    leaderboard: Row[];
    participation: { month: string; signups: number; verified: number; coursesCompleted: number; inTeams: number; eventsAttended: number }[];
    points: { signup: number; course: number; event: number; entry: number };
    rewards: Rewards;
    challenges: { title: string; host: string; sponsor: string | null; closes: string; prize: string; link: string }[];
}

interface Rewards {
    enabled: boolean;
    sponsor: string | null;
    linkedSponsor: boolean;
    randPerPoint: number;
    cap: number;
    methods: Record<string, string>;
    settings: {
        enabled: boolean;
        sponsor_name: string;
        sponsor_email: string;
        rand_per_point: number;
        monthly_cap: number;
        default_method: string;
    } | null;
    runs: { id: number; month: string; status: string; total: number }[];
    mine: {
        month: { signups: number; courses: number; events: number; entries: number; points: number; amount: number; capped: boolean };
        method: string;
        account: string | null;
        holder: string;
        bank: string;
        shareWithSponsor: boolean;
        statement: { month: string; points: number; amount: number; capped: boolean; method: string; status: string }[];
    } | null;
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S22.4 What an ambassador earns this month, how they are paid, and their statement. */
function MyRewards({ rewards }: { rewards: Rewards }) {
    const mine = rewards.mine!;
    const form = useForm({
        method: mine.method,
        holder: mine.holder,
        bank: mine.bank,
        account: '',
        branch: '',
        share_with_sponsor: mine.shareWithSponsor,
    });

    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex items-center gap-2">
                <Coins className="text-primary size-5" aria-hidden />
                <h2 className="flex-1 font-semibold">Your rewards</h2>
                {rewards.sponsor && <span className="text-muted-foreground text-xs">Funded by {rewards.sponsor}</span>}
            </div>
            <p>
                This month: <strong>{mine.month.points} points</strong> ({mine.month.signups} sign-ups, {mine.month.courses} courses,{' '}
                {mine.month.events} events, {mine.month.entries} challenge entries) ≈ <strong>R{mine.month.amount}</strong>
                {mine.month.capped && ` (the monthly cap is R${rewards.cap})`}. Paid early next month after our team checks it.
            </p>
            <p className="text-muted-foreground text-xs">
                R{rewards.randPerPoint} per point, up to R{rewards.cap} a month. Only verified sign-ups, finished courses, attendance and submitted
                challenge entries count.
            </p>
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="space-y-1">
                    <span>Pay me as</span>
                    <select className={selectClass} value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>
                        {Object.entries(rewards.methods).map(([k, l]) => (
                            <option key={k} value={k}>
                                {l}
                            </option>
                        ))}
                    </select>
                    <span className="text-muted-foreground text-xs">Airtime and data go to your verified mobile number.</span>
                </label>
                {form.data.method === 'eft' && (
                    <>
                        <label className="space-y-1">
                            <span>Account holder</span>
                            <Input value={form.data.holder} onChange={(e) => form.setData('holder', e.target.value)} />
                            <InputError message={form.errors.holder} />
                        </label>
                        <label className="space-y-1">
                            <span>Bank</span>
                            <Input value={form.data.bank} onChange={(e) => form.setData('bank', e.target.value)} />
                            <InputError message={form.errors.bank} />
                        </label>
                        <label className="space-y-1">
                            <span>Account number {mine.account && <span className="text-muted-foreground">(saved: {mine.account})</span>}</span>
                            <Input inputMode="numeric" value={form.data.account} onChange={(e) => form.setData('account', e.target.value)} />
                            <InputError message={form.errors.account} />
                        </label>
                        <label className="space-y-1">
                            <span>Branch code</span>
                            <Input inputMode="numeric" value={form.data.branch} onChange={(e) => form.setData('branch', e.target.value)} />
                            <InputError message={form.errors.branch} />
                        </label>
                    </>
                )}
            </div>
            {rewards.linkedSponsor && (
                <label className="flex items-start gap-2">
                    <input
                        type="checkbox"
                        className="accent-primary mt-0.5 size-4"
                        checked={form.data.share_with_sponsor}
                        onChange={(e) => form.setData('share_with_sponsor', e.target.checked)}
                    />
                    <span>
                        Share my name and results with {rewards.sponsor}
                        <span className="text-muted-foreground block text-xs">
                            Needed to be paid by the sponsor. They see your name, points and amounts paid, never your contact or bank details.
                        </span>
                    </span>
                </label>
            )}
            <Button
                size="sm"
                variant="outline"
                disabled={form.processing}
                onClick={() => form.put(route('ecosystem.ambassador.payout-details'), { preserveScroll: true })}
            >
                Save how I am paid
            </Button>
            {mine.statement.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {mine.statement.map((l) => (
                        <li key={l.month} className="flex flex-wrap gap-2 p-2">
                            <span className="flex-1">{l.month}</span>
                            <span>{l.points} pts</span>
                            <span className="font-medium">R{l.amount}</span>
                            <span className="text-muted-foreground">
                                {l.method} · {l.status}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** S22.4 The chapter's rewards: who funds them, the rate and the cap. */
function RewardSettings({ slug, rewards }: { slug: string; rewards: Rewards }) {
    const form = useForm(rewards.settings!);
    if (rewards.linkedSponsor) {
        return (
            <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                <h2 className="font-semibold">Ambassador rewards</h2>
                <p className="text-muted-foreground">
                    Funded by <strong className="text-foreground">{rewards.sponsor}</strong>: R{rewards.randPerPoint} a point, up to R{rewards.cap} an
                    ambassador a month ({rewards.enabled ? 'funding on' : 'funding off'}). The sponsor sets these in its sponsor portal.
                </p>
                <label className="block max-w-xs space-y-1">
                    <span>Default payout</span>
                    <select className={selectClass} value={form.data.default_method} onChange={(e) => form.setData('default_method', e.target.value)}>
                        {Object.entries(rewards.methods).map(([k, l]) => (
                            <option key={k} value={k}>
                                {l}
                            </option>
                        ))}
                    </select>
                </label>
                <Button
                    size="sm"
                    disabled={form.processing}
                    onClick={() => form.put(route('ecosystem.chapter.rewards', slug), { preserveScroll: true })}
                >
                    Save
                </Button>
            </section>
        );
    }

    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <h2 className="font-semibold">Ambassador rewards</h2>
            <p className="text-muted-foreground">
                Optional. Your institution or a sponsor funds them; Grassroots Enterprise never holds the money. Our team checks and approves each
                monthly payout run; airtime and data are sent to verified numbers, EFT is paid by the sponsor.
            </p>
            <label className="flex items-center gap-2">
                <input
                    type="checkbox"
                    className="accent-primary size-4"
                    checked={form.data.enabled}
                    onChange={(e) => form.setData('enabled', e.target.checked)}
                />
                Pay ambassadors for their points
            </label>
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="space-y-1">
                    <span>Funded by</span>
                    <Input value={form.data.sponsor_name} onChange={(e) => form.setData('sponsor_name', e.target.value)} />
                    <InputError message={form.errors.sponsor_name} />
                </label>
                <label className="space-y-1">
                    <span>Sponsor email (for the monthly statement)</span>
                    <Input type="email" value={form.data.sponsor_email} onChange={(e) => form.setData('sponsor_email', e.target.value)} />
                </label>
                <label className="space-y-1">
                    <span>Rand per point</span>
                    <Input
                        type="number"
                        step="0.5"
                        min={0}
                        value={form.data.rand_per_point}
                        onChange={(e) => form.setData('rand_per_point', Number(e.target.value))}
                    />
                </label>
                <label className="space-y-1">
                    <span>Cap per ambassador per month (R)</span>
                    <Input
                        type="number"
                        min={0}
                        value={form.data.monthly_cap}
                        onChange={(e) => form.setData('monthly_cap', Number(e.target.value))}
                    />
                </label>
                <label className="space-y-1">
                    <span>Default payout</span>
                    <select className={selectClass} value={form.data.default_method} onChange={(e) => form.setData('default_method', e.target.value)}>
                        {Object.entries(rewards.methods).map(([k, l]) => (
                            <option key={k} value={k}>
                                {l}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <Button size="sm" disabled={form.processing} onClick={() => form.put(route('ecosystem.chapter.rewards', slug), { preserveScroll: true })}>
                Save rewards
            </Button>
            {rewards.runs.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {rewards.runs.map((r) => (
                        <li key={r.id} className="flex flex-wrap items-center gap-2 p-2">
                            <span className="flex-1">{r.month}</span>
                            <span>R{r.total}</span>
                            <Badge variant={r.status === 'completed' ? 'success' : 'warning'}>{r.status}</Badge>
                            <a className="text-primary underline" href={`/admin/ambassador-payouts/${r.id}/statement.xlsx`}>
                                Statement
                            </a>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** S7-B1 Campus chapter: ambassadors, links, leaderboard and the participation report (CA-01 to CA-03, SO-09). */
export default function Chapter({ organisation, isAdmin, myLink, leaderboard, participation, points, rewards, challenges = [] }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ email: '' });

    return (
        <AppLayout
            breadcrumbs={[
                // QA E2E-44 Ambassadors are not organisation admins: their breadcrumb stays on the chapter page.
                { title: organisation.name, href: isAdmin ? `/organisations/${organisation.slug}` : `/organisations/${organisation.slug}/chapter` },
                { title: 'Chapter', href: `/organisations/${organisation.slug}/chapter` },
            ]}
        >
            <Head title={`${organisation.name} chapter`} />
            <div className="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Campus chapter"
                    title={organisation.name}
                    description={`Points: ${points.signup} for each verified sign-up, ${points.course} for each course they finish, ${points.event} for each chapter event they attend, ${points.entry} for each challenge entry they submit.${rewards.enabled ? ` Points earn rewards funded by ${rewards.sponsor}.` : ' Points and badges.'}`}
                    actions={
                        <Button asChild size="sm" variant="outline">
                            <Link href="/events/create">Create a chapter event</Link>
                        </Button>
                    }
                />
                {myLink && (
                    <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Your referral link</h2>
                        <Input readOnly value={myLink} onFocus={(e) => e.currentTarget.select()} aria-label="Referral link" />
                        <p className="text-muted-foreground">People who join through it count for you and the chapter.</p>
                    </section>
                )}
                {challenges.length > 0 && (
                    <section
                        className="space-y-2 rounded-xl border-2 border-[#F7B32B]/60 bg-[#FFF4DA] p-4 text-sm dark:bg-amber-950/20"
                        aria-labelledby="share-challenges"
                    >
                        <h2 id="share-challenges" className="font-semibold">
                            Share a challenge
                        </h2>
                        <p className="text-muted-foreground text-xs">
                            Each link opens the challenge and signs people up through you. Every entry they submit earns you {points.entry} points.
                        </p>
                        <ul className="space-y-2">
                            {challenges.map((c) => (
                                <li key={c.link} className="space-y-1.5 rounded-lg bg-white p-3 dark:bg-slate-900">
                                    <p className="font-medium">{c.title}</p>
                                    <p className="text-muted-foreground text-xs">
                                        {c.host}
                                        {c.sponsor ? ` · prize by ${c.sponsor}` : ''} · {c.prize} · closes {c.closes}
                                    </p>
                                    <Input readOnly value={c.link} onFocus={(e) => e.currentTarget.select()} aria-label={`Link for ${c.title}`} />
                                    <Button asChild size="sm" variant="outline">
                                        <a
                                            href={`https://wa.me/?text=${encodeURIComponent(`${c.title}: ${c.prize}. Enter here: ${c.link}`)}`}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            Share on WhatsApp
                                        </a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                {rewards.mine && rewards.enabled && <MyRewards rewards={rewards} />}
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
                                    {r.signups} sign-ups · {r.courses} courses · {r.events} events · {r.entries} entries
                                </span>
                                <span className="font-semibold">{r.points} pts</span>
                            </li>
                        ))}
                    </ol>
                </section>
                {isAdmin && (
                    <>
                        {rewards.settings && <RewardSettings slug={organisation.slug} rewards={rewards} />}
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
                            {flash?.status === 'ambassador-added' && (
                                <p className="text-green-700 dark:text-green-300">Added. They have their link.</p>
                            )}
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
