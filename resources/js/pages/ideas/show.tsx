import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { ProtectionNotice } from '@/components/ideas/idea-bank-extras';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

import { IdeaForm, type IdeaFields } from './form';

interface Props {
    idea: {
        slug: string;
        title: string;
        teaser: string;
        body: string;
        sector: string;
        deal: string;
        asking_price: number | null;
        fingerprint: string | null;
        status: string;
        statusLabel: string;
        registeredAt: string | null;
    };
    offers: { id: number; buyer: string; deal: string; amount: number; status: string; yourTurn: boolean }[];
    unlocks: number;
    sectors: string[];
    deals: Record<string, string>;
    verifyUrl: string | null;
    readiness: { level: string; interviews: number; levels: Record<string, string>; guidance: Record<string, [number, number]> };
    interests: { id: number; name: string; role: string; message: string; status: string; email: string | null }[];
    protection: string;
    commissionPercent: number;
}

/** S19.4 How far the idea has gone; the guidance price grows with each level. */
function Readiness({ slug, readiness }: { slug: string; readiness: Props['readiness'] }) {
    const form = useForm({ readiness: readiness.level, interviews: String(readiness.interviews) });
    const range = readiness.guidance[form.data.readiness] ?? [0, 0];
    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <h2 className="font-semibold">How far is the idea?</h2>
            <div className="grid gap-3 sm:grid-cols-2">
                <select
                    aria-label="Readiness"
                    className="border-input bg-background h-10 rounded-md border px-3"
                    value={form.data.readiness}
                    onChange={(e) => form.setData('readiness', e.target.value)}
                >
                    {Object.entries(readiness.levels).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
                <Input
                    aria-label="Customer interviews"
                    type="number"
                    min={0}
                    value={form.data.interviews}
                    onChange={(e) => form.setData('interviews', e.target.value)}
                    placeholder="Customer interviews"
                />
            </div>
            <InputError message={form.errors.interviews} />
            <p className="text-muted-foreground">
                Guidance price at this level: {rand(range[0])} to {rand(range[1])}. Buyers see the level you declare and how many customers you spoke
                to.
            </p>
            <Button
                size="sm"
                variant="outline"
                disabled={form.processing}
                onClick={() => form.put(route('ventures.ideas.readiness', slug), { preserveScroll: true })}
            >
                Save
            </Button>
        </section>
    );
}

const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** S8-C1 One of my ideas: edit the draft, register it, follow the offers. */
export default function IdeaShow({ idea, offers, unlocks, sectors, deals, readiness, interests, protection, commissionPercent }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<IdeaFields>({
        title: idea.title,
        teaser: idea.teaser,
        body: idea.body,
        sector: idea.sector,
        deal: idea.deal,
        asking_price: idea.asking_price === null ? '' : String(idea.asking_price),
    });
    const registered = idea.fingerprint !== null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'My ideas', href: '/ideas' },
                { title: idea.title, href: `/ideas/${idea.slug}` },
            ]}
        >
            <Head title={idea.title} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Idea Bank" title={idea.title} description={`${idea.statusLabel} · ${unlocks} buyers signed the NDA`} />
                {flash?.status === 'idea-registered' && (
                    <p className="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Registered and listed for buyers.
                    </p>
                )}
                {registered ? (
                    <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Registration</h2>
                        <p>Registered {idea.registeredAt} (South African time). The text can no longer change.</p>
                        <p className="font-mono text-xs break-all">SHA-256 {idea.fingerprint}</p>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link href={`/ideas/${idea.slug}/certificate`}>Certificate of registration</Link>
                            </Button>
                            {idea.status === 'listed' && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.post(route('ventures.ideas.withdraw', idea.slug), {}, { preserveScroll: true })}
                                >
                                    Withdraw from the Idea Bank
                                </Button>
                            )}
                        </div>
                    </section>
                ) : (
                    <section className="bg-card space-y-3 rounded-xl border p-4">
                        <IdeaForm data={form.data} setData={(k, v) => form.setData(k, v)} errors={form.errors} sectors={sectors} deals={deals} />
                        {flash?.status === 'idea-saved' && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                disabled={form.processing}
                                onClick={() => form.put(route('ventures.ideas.update', idea.slug), { preserveScroll: true })}
                            >
                                Save draft
                            </Button>
                            <Button onClick={() => router.post(route('ventures.ideas.register', idea.slug), {}, { preserveScroll: true })}>
                                Register and list
                            </Button>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Registering records a SHA-256 fingerprint and the time. After that the text is fixed.
                        </p>
                    </section>
                )}
                <Readiness slug={idea.slug} readiness={readiness} />
                {idea.deal === 'team' && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">People who want to build it with you</h2>
                        {interests.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                No one yet. Co-founders and mentors see your teaser under Ideas looking for a team.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-xl border text-sm">
                                {interests.map((i) => (
                                    <li key={i.id} className="space-y-1 p-3">
                                        <p className="font-medium">
                                            {i.name} · {i.role} <Badge variant="neutral">{i.status}</Badge>
                                        </p>
                                        <p>{i.message}</p>
                                        {i.email && <p className="text-muted-foreground text-xs">Email: {i.email}</p>}
                                        {i.status === 'open' && (
                                            <div className="flex gap-2">
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(
                                                            route('ventures.idea-teams.respond', i.id),
                                                            { decision: 'accept' },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    Accept
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            route('ventures.idea-teams.respond', i.id),
                                                            { decision: 'decline' },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    Decline
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}
                <p className="text-muted-foreground text-xs">
                    No fee to list. On a completed sale or licence the buyer pays a {commissionPercent}% commission and the price goes through escrow
                    to you.
                </p>
                <ProtectionNotice text={protection} />
                <section className="space-y-2">
                    <h2 className="font-semibold">Offers</h2>
                    {offers.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No offers yet.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {offers.map((o) => (
                                <li key={o.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <Link className="flex-1 font-medium underline" href={`/idea-offers/${o.id}`}>
                                        {o.buyer}: {o.deal} for {rand(o.amount)}
                                    </Link>
                                    {o.yourTurn && <Badge variant="warning">Your turn</Badge>}
                                    <span className="text-muted-foreground text-xs">{o.status}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
