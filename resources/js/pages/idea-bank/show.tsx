import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { Fingerprint } from '@/components/fingerprint';
import { ProtectionNotice } from '@/components/ideas/idea-bank-extras';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';

interface Props {
    idea: {
        slug: string;
        title: string;
        teaser: string;
        sector: string;
        deal: string;
        dealLabel: string;
        askingPrice: number | null;
        status: string;
        registeredOn: string | null;
        fingerprint: string | null;
        body: string | null;
        readiness?: string;
        interviews?: number;
        guidance?: [number, number];
        problem?: string | null;
        kind?: string;
        prototypeChecked?: boolean;
        certified?: boolean;
        featured?: boolean;
    };
    unlockPrice?: { cents: number; covered: boolean; reason: string | null };
    verified?: boolean;
    mentorsSeller?: boolean;
    organisation?: string;
    protection?: string;
    isOwner: boolean;
    unlock: { signed: boolean; document: number | null } | null;
    unlocksLeft: number;
    offers: { id: number; amount: number; status: string }[];
    commissionPercent: number;
}

const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** S8-C2 Teaser (IB-04), unlock with NDA (IB-05), full idea (IB-06) and making an offer (IB-07). */
export default function IdeaBankShow({
    idea,
    isOwner,
    unlock,
    unlocksLeft,
    offers,
    commissionPercent,
    protection,
    unlockPrice,
    verified = true,
    mentorsSeller = false,
    organisation = '',
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm<{
        deal: string;
        amount: string;
        terms: string;
        commission_seen: boolean;
        royalty_percent: string;
        royalty_years: string;
        organisation: string;
        mentor_declared: boolean;
    }>({
        organisation,
        mentor_declared: false,
        deal: idea.deal === 'either' ? 'sale' : idea.deal,
        amount: idea.askingPrice === null ? (idea.deal === 'royalty' ? '0' : '') : String(idea.askingPrice),
        terms: '',
        commission_seen: false,
        royalty_percent: '',
        royalty_years: '',
    });
    const amount = Number(form.data.amount) || 0;
    const commission = Math.round((amount * commissionPercent) / 100);
    const live = offers.find((o) => !['Declined', 'Withdrawn'].includes(o.status));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Idea Bank', href: '/idea-bank' },
                { title: idea.title, href: `/idea-bank/${idea.slug}` },
            ]}
        >
            <Head title={idea.title} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow={`${label(idea.sector)} · ${idea.dealLabel}`} title={idea.title} description={idea.teaser} />
                {/* S55 shelf and badges */}
                <div className="flex flex-wrap gap-1.5 text-xs font-medium">
                    <span
                        className={
                            idea.kind === 'prototype' ? 'rounded-full bg-[#0b5f46] px-2.5 py-1 text-white' : 'bg-muted rounded-full px-2.5 py-1'
                        }
                    >
                        {idea.kind === 'prototype' ? 'Prototype' : 'Idea'}
                    </span>
                    {idea.prototypeChecked && (
                        <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                            Prototype checked by HQ
                        </span>
                    )}
                    {idea.certified && (
                        <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                            Seller is Venture Builder certified
                        </span>
                    )}
                    {idea.featured && <span className="rounded-full bg-amber-400 px-2.5 py-1 text-amber-950">Featured</span>}
                </div>
                {idea.problem && (
                    <div className="space-y-1 text-sm">
                        <h2 className="font-semibold">The problem it solves</h2>
                        <p className="text-muted-foreground">{idea.problem}</p>
                    </div>
                )}
                <p className="text-muted-foreground text-xs">
                    Registered {idea.registeredOn}
                    {idea.askingPrice !== null && ` · asking ${rand(idea.askingPrice)}`}
                    {idea.fingerprint && (
                        <>
                            {' '}
                            · Registration fingerprint <Fingerprint value={idea.fingerprint} />
                        </>
                    )}
                </p>
                {idea.readiness && (
                    <p className="text-sm">
                        <strong>{idea.readiness}</strong>
                        {idea.interviews ? ` · ${idea.interviews} customer interviews` : ''} (declared by the innovator)
                        {idea.guidance && ` · guidance price ${rand(idea.guidance[0])} to ${rand(idea.guidance[1])}`}
                    </p>
                )}
                {protection && <ProtectionNotice text={protection} />}
                {idea.body !== null ? (
                    <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">The full idea</h2>
                        <p className="whitespace-pre-line">{idea.body}</p>
                    </section>
                ) : (
                    !isOwner && (
                        <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <h2 className="font-semibold">See the full idea</h2>
                            <p>
                                Sign a non-disclosure agreement with a one-time code.{' '}
                                {unlocksLeft > 0
                                    ? `It uses one of your ${unlocksLeft} ${unlocksLeft === 1 ? 'unlock' : 'unlocks'}.`
                                    : `You have no unlocks left. Buy one for ${rand((unlockPrice?.cents ?? 0) / 100)}.`}
                            </p>
                            {/* S56 Unlocking and offering are legally binding: buyers need a checked ID first. */}
                            {!verified && !unlock ? (
                                <div className="space-y-2 rounded-xl bg-amber-50 p-3 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                                    <p>
                                        Get verified first. Unlocking an idea and making an offer are legally binding, so buyers need a checked ID. It
                                        takes a few minutes.
                                    </p>
                                    <Button asChild size="sm">
                                        <Link href="/trust-check">Get verified</Link>
                                    </Button>
                                </div>
                            ) : unlock && !unlock.signed && unlock.document ? (
                                <Button asChild>
                                    <Link href={`/documents/legal/${unlock.document}`}>Sign the NDA</Link>
                                </Button>
                            ) : (
                                <div className="flex flex-wrap gap-2">
                                    <Button disabled={unlocksLeft < 1} onClick={() => router.post(route('ventures.idea-bank.unlock', idea.slug))}>
                                        Unlock with an NDA
                                    </Button>
                                    {unlocksLeft < 1 && (
                                        <Button variant="outline" onClick={() => router.post('/idea-bank/unlocks', { quantity: 1 })}>
                                            Buy an unlock
                                        </Button>
                                    )}
                                </div>
                            )}
                            {errors.unlock && <p className="text-red-700 dark:text-red-300">{errors.unlock}</p>}
                        </section>
                    )
                )}
                {live && (
                    <p className="text-sm">
                        Your offer: {rand(live.amount)}, {live.status.toLowerCase()}.{' '}
                        <Link className="underline" href={`/idea-offers/${live.id}`}>
                            Open the negotiation
                        </Link>
                    </p>
                )}
                {idea.body !== null && !isOwner && !live && idea.status === 'listed' && (
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Make an offer</h2>
                        <label className="block space-y-1">
                            <span>Buying for an organisation? (leave blank to buy in your own name)</span>
                            <Input
                                value={form.data.organisation}
                                maxLength={150}
                                onChange={(e) => form.setData('organisation', e.target.value)}
                                placeholder="Company, fund or organisation name"
                            />
                            <span className="text-muted-foreground block text-xs">
                                This name goes on the offer, the NDA wording and the deal agreement.
                            </span>
                            <InputError message={form.errors.organisation} />
                        </label>
                        {mentorsSeller && (
                            <div className="space-y-1 rounded-xl border border-amber-300 bg-amber-50 p-3 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                                <label className="flex items-start gap-2">
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={form.data.mentor_declared}
                                        onCheckedChange={(v) => form.setData('mentor_declared', v === true)}
                                        aria-label="I mentor this innovator"
                                    />
                                    <span>
                                        <span className="font-medium">I mentor this innovator.</span> I may have seen this idea in our workspace. The
                                        innovator and HQ will see this on my offer.
                                    </span>
                                </label>
                                <InputError message={form.errors.mentor_declared} />
                            </div>
                        )}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {idea.deal === 'either' && (
                                <label className="space-y-1">
                                    <span>Sale or licence</span>
                                    <select
                                        className="border-input bg-background h-11 w-full rounded-md border px-3"
                                        value={form.data.deal}
                                        onChange={(e) => form.setData('deal', e.target.value)}
                                    >
                                        <option value="sale">Buy the idea</option>
                                        <option value="licence">Licence the idea</option>
                                    </select>
                                </label>
                            )}
                            <label className="space-y-1">
                                <span>{idea.deal === 'royalty' ? 'Upfront payment (R, may be 0)' : 'Your offer (R)'}</span>
                                <Input type="number" min={0} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                                <InputError message={form.errors.amount} />
                            </label>
                            {idea.deal === 'royalty' && (
                                <>
                                    <label className="space-y-1">
                                        <span>Royalty (% of revenue)</span>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={form.data.royalty_percent}
                                            onChange={(e) => form.setData('royalty_percent', e.target.value)}
                                        />
                                        <InputError message={form.errors.royalty_percent} />
                                    </label>
                                    <label className="space-y-1">
                                        <span>For how many years</span>
                                        <Input
                                            type="number"
                                            value={form.data.royalty_years}
                                            onChange={(e) => form.setData('royalty_years', e.target.value)}
                                        />
                                        <InputError message={form.errors.royalty_years} />
                                    </label>
                                </>
                            )}
                        </div>
                        <label className="block space-y-1">
                            <span>Terms (optional)</span>
                            <Textarea rows={3} value={form.data.terms} onChange={(e) => form.setData('terms', e.target.value)} />
                        </label>
                        <div className="rounded-lg bg-sky-50 p-3 text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                            Platform commission: {commissionPercent}% of the agreed price, paid by you. On this offer that is{' '}
                            <strong>{rand(commission)}</strong>, on top of {rand(amount)} to the innovator. Once both sign, you pay both into escrow;
                            the idea is transferred, and the innovator paid, when the funds arrive.
                        </div>
                        <label className="flex items-start gap-2">
                            <Checkbox
                                className="mt-0.5"
                                checked={form.data.commission_seen}
                                onCheckedChange={(v) => form.setData('commission_seen', v === true)}
                                aria-label="Commission understood"
                            />
                            I understand the {commissionPercent}% commission.
                        </label>
                        <InputError message={form.errors.commission_seen} />
                        <Button disabled={form.processing} onClick={() => form.post(route('ventures.idea-bank.offer', idea.slug))}>
                            Send the offer
                        </Button>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
