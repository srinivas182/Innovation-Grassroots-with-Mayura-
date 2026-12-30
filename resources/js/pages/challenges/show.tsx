import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Fingerprint, Trophy } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';

interface Props {
    challenge: {
        slug: string;
        title: string;
        summary: string;
        brief: string;
        sector: string | null;
        prize_description: string;
        prize_value: number | null;
        criteria: { name: string; weight: number }[];
        nda_required: boolean;
        organisation: { name: string; slug: string; logoUrl: string | null };
        sponsor?: string | null;
        phase: string;
        opens: string;
        closes: string;
        pathways: string[];
    };
    winners: { title: string; team: string | null; summary: string }[];
    mine: { title: string; submitted: string; fingerprint: string; status: string } | null;
    teams: { id: number; name: string }[];
    canManage: boolean;
    isJudge: boolean;
}
const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

export default function ChallengePage({ challenge: c, winners, mine, teams, canManage, isJudge }: Props) {
    const { auth, flash } = usePage<SharedData>().props;
    const total = c.criteria.reduce((s, x) => s + x.weight, 0) || 1;
    const form = useForm<{ title: string; summary: string; details: string; link: string; team_id: string; nda: boolean }>({
        title: '',
        summary: '',
        details: '',
        link: '',
        team_id: '',
        nda: false,
    });

    return (
        <PublicLayout appShell={{ title: 'Challenges', href: '/challenges' }}>
            <Head title={c.title} />
            <article className="mx-auto max-w-3xl space-y-8 px-4 py-10 md:py-14">
                <Link href="/challenges" className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm">
                    <ArrowLeft className="size-4" aria-hidden /> All challenges
                </Link>
                {(canManage || isJudge) && (
                    <div className="flex flex-wrap gap-2">
                        {c.phase === 'draft' && <Badge variant="warning">Draft: only your organisation sees this</Badge>}
                        {canManage && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={`/challenges/${c.slug}/manage`}>Manage entries</Link>
                            </Button>
                        )}
                        {isJudge && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={`/judging/${c.slug}`}>Judge entries</Link>
                            </Button>
                        )}
                    </div>
                )}
                <header className="space-y-3">
                    <div className="flex items-center gap-3">
                        {c.organisation.logoUrl && (
                            <img src={c.organisation.logoUrl} alt="" className="size-12 rounded-lg border bg-white object-contain p-1" />
                        )}
                        <Link href={`/o/${c.organisation.slug}`} className="text-muted-foreground text-sm hover:underline">
                            {c.organisation.name}
                        </Link>
                    </div>
                    <h1 className="font-display text-4xl font-semibold">{c.title}</h1>
                    <p className="text-lg">{c.summary}</p>
                    <div className="flex flex-wrap gap-2 text-sm">
                        <Badge variant={c.phase === 'open' ? 'success' : 'info'}>
                            {c.phase === 'open'
                                ? `Open until ${c.closes}`
                                : c.phase === 'upcoming'
                                  ? `Opens ${c.opens}`
                                  : c.phase === 'judging'
                                    ? 'Entries closed: judging'
                                    : c.phase}
                        </Badge>
                    </div>
                </header>
                <section className="bg-surface flex gap-3 rounded-xl border p-4">
                    <Trophy className="text-amber size-6 shrink-0" />
                    <div className="text-sm">
                        <p className="font-semibold">
                            {c.prize_description}
                            {/* QA E2E-14, WEB-005 The amount is added only when the description does not already say it. */}
                            {c.prize_value && !c.prize_description.replace(/[\s\u00a0,]/g, '').includes(String(c.prize_value))
                                ? ` (${zar(c.prize_value)})`
                                : ''}
                        </p>
                        {c.sponsor && <p className="text-muted-foreground">Prize sponsored by {c.sponsor}.</p>}
                        {c.pathways.length > 0 && (
                            <p className="text-muted-foreground">Winners can also get: {c.pathways.join(', ').toLowerCase()}.</p>
                        )}
                    </div>
                </section>
                <section className="space-y-2">
                    <h2 className="font-display text-2xl font-semibold">The challenge</h2>
                    <p className="leading-relaxed whitespace-pre-line">{c.brief}</p>
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">How entries are judged</h2>
                    <ul className="space-y-1 text-sm">
                        {c.criteria.map((x) => (
                            <li key={x.name} className="flex justify-between border-b py-1">
                                <span>{x.name}</span>
                                <span className="text-muted-foreground">{Math.round((x.weight / total) * 100)}%</span>
                            </li>
                        ))}
                    </ul>
                    <p className="text-muted-foreground text-xs">Each judge scores on their own. We average the scores.</p>
                </section>
                {winners.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-display text-2xl font-semibold">Winners</h2>
                        {winners.map((w) => (
                            <div
                                key={w.title}
                                className="rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-300"
                            >
                                <p className="font-semibold">
                                    {w.title}
                                    {w.team && ` · ${w.team}`}
                                </p>
                                <p>{w.summary}</p>
                            </div>
                        ))}
                    </section>
                )}
                {mine ? (
                    <section className="bg-card space-y-1 rounded-xl border p-4 text-sm">
                        <p className="font-semibold">Your entry: {mine.title}</p>
                        <p className="text-muted-foreground">Time-stamped {mine.submitted}</p>
                        <p className="text-muted-foreground flex items-center gap-1 font-mono text-xs break-all">
                            <Fingerprint className="size-3.5 shrink-0" /> {mine.fingerprint}
                        </p>
                        {c.phase === 'closed' && <p>Result: {mine.status.replace('_', ' ')}</p>}
                    </section>
                ) : (
                    c.phase === 'open' &&
                    (auth.user ? (
                        <form
                            className="bg-card space-y-3 rounded-xl border p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(route('ecosystem.challenges.submit', c.slug), { preserveScroll: true });
                            }}
                        >
                            <h2 className="font-semibold">Enter this challenge</h2>
                            {flash?.status === 'entry-received' && <p className="text-sm text-green-700 dark:text-green-300">Entry received.</p>}
                            <div className="grid gap-1.5">
                                <Label htmlFor="title">Name of your solution</Label>
                                <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                                <InputError message={form.errors.title} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="summary">One-paragraph summary (shown to judges first)</Label>
                                <Textarea id="summary" rows={2} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                                <InputError message={form.errors.summary} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="details">How it works and why it will work</Label>
                                <Textarea id="details" rows={6} value={form.data.details} onChange={(e) => form.setData('details', e.target.value)} />
                                <InputError message={form.errors.details} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="link">Link to a video, prototype or document (optional)</Label>
                                <Input
                                    id="link"
                                    type="url"
                                    placeholder="https://"
                                    value={form.data.link}
                                    onChange={(e) => form.setData('link', e.target.value)}
                                />
                                <InputError message={form.errors.link} />
                            </div>
                            {teams.length > 0 && (
                                <select
                                    aria-label="Team"
                                    className="border-input bg-background h-11 w-full rounded-md border px-3 text-sm"
                                    value={form.data.team_id}
                                    onChange={(e) => form.setData('team_id', e.target.value)}
                                >
                                    <option value="">Entering on my own</option>
                                    {teams.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            Entering with {t.name}
                                        </option>
                                    ))}
                                </select>
                            )}
                            {c.nda_required && (
                                <label className="flex min-h-11 items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={form.data.nda}
                                        onCheckedChange={(v) => form.setData('nda', v === true)}
                                        aria-label="Confidentiality"
                                    />
                                    I understand judges sign a confidentiality agreement and my entry is shared only with them and the organisation.
                                </label>
                            )}
                            <InputError message={form.errors.nda} />
                            <p className="text-muted-foreground text-xs">
                                Your entry is time-stamped with a digital fingerprint, so you can prove what you sent and when.
                            </p>
                            <Button type="submit" disabled={form.processing}>
                                Submit entry
                            </Button>
                        </form>
                    ) : (
                        <Button asChild size="lg">
                            <Link href="/register">Sign up free to enter</Link>
                        </Button>
                    ))
                )}
            </article>
        </PublicLayout>
    );
}
