import { Head, Link, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { FormSteps, StepReview } from '@/components/ux/form-steps';
import { Conversation, type ConversationData } from '@/components/ux/thread';
import AppLayout from '@/layouts/app-layout';

interface Lead {
    id: number;
    need: string;
    status: string;
    statusLabel: string;
    amount: number | null;
    note: string | null;
    validUntil: string | null;
    requestedOn: string | null;
    from: string;
    venture: string | null;
    conversation: ConversationData;
}

interface Profile {
    businessName: string;
    summary: string;
    services: string[];
    specialisms: string[];
    provinces: string[];
    remote: boolean;
    priceGuide: string;
    perk: string | null;
    website: string | null;
    professionalBody: string | null;
    membershipNumber: string | null;
    proof: { name: string; url: string } | null;
    slug: string;
    reviewNote: string | null;
}

interface Props {
    profile: Profile | null;
    status: 'new' | 'draft' | 'checking' | 'needs_plan' | 'listed';
    planUrl: string;
    planPrice: number | null;
    leads: Lead[];
    options: { specialisms: Record<string, string>; provinces: { value: string; label: string }[] };
}

const STATUS: Record<Props['status'], string> = {
    new: 'Set up your listing',
    draft: 'Draft',
    checking: 'Our team is checking your credentials',
    needs_plan: 'Credentials checked: choose the provider plan to be listed',
    listed: 'Listed',
};

/** S41c Writing a quote, one step at a time: the price, what it includes, how long it holds; then check and send. */
function QuoteForm({ lead }: { lead: Lead }) {
    const form = useForm({ amount: lead.amount ? String(lead.amount) : '', quote_note: lead.note ?? '', valid_until: '' });
    const amount = Number(form.data.amount);

    return (
        <form
            className="bg-muted/30 rounded-xl border p-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('ecosystem.quotes.quote', lead.id), { preserveScroll: true });
            }}
        >
            <FormSteps
                label="Your quote"
                errors={form.errors}
                steps={[
                    {
                        title: 'Price',
                        fields: ['amount'],
                        ready: amount > 0,
                        content: (
                            <label className="block space-y-1">
                                <span className="font-medium">Your price in rand, including VAT if you charge it</span>
                                <Input
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    placeholder="4500"
                                    value={form.data.amount}
                                    onChange={(e) => form.setData('amount', e.target.value)}
                                />
                                <InputError message={form.errors.amount} />
                            </label>
                        ),
                    },
                    {
                        title: 'What it includes',
                        fields: ['quote_note'],
                        content: (
                            <label className="block space-y-1">
                                <span className="font-medium">What the price includes, and what it does not</span>
                                <Textarea
                                    rows={4}
                                    placeholder={'Monthly bookkeeping and VAT returns\nNot included: annual financial statements'}
                                    value={form.data.quote_note}
                                    onChange={(e) => form.setData('quote_note', e.target.value)}
                                />
                                <InputError message={form.errors.quote_note} />
                            </label>
                        ),
                    },
                    {
                        title: 'Valid until',
                        fields: ['valid_until'],
                        content: (
                            <div className="space-y-1">
                                <span className="block font-medium">How long the price holds (optional)</span>
                                <DateInput value={form.data.valid_until} onValue={(v) => form.setData('valid_until', v)} aria-label="Valid until" />
                                <InputError message={form.errors.valid_until} />
                            </div>
                        ),
                    },
                ]}
                review={
                    <StepReview
                        rows={[
                            ['For', lead.need],
                            ['Price', amount > 0 ? `R${new Intl.NumberFormat('en-ZA').format(amount)}` : ''],
                            ['Includes', form.data.quote_note],
                            ['Valid until', form.data.valid_until],
                        ]}
                    />
                }
                submit={
                    <Button type="submit" disabled={form.processing}>
                        Send quote
                    </Button>
                }
            />
        </form>
    );
}

/** S6-D1 A provider's listing and leads (SP-01 to SP-06). */
export default function ProviderDashboard({ profile, status, planUrl, planPrice, leads, options }: Props) {
    const form = useForm<{
        business_name: string;
        summary: string;
        services: string;
        specialisms: string[];
        provinces: string[];
        remote: boolean;
        price_guide: string;
        perk: string;
        website: string;
        professional_body: string;
        membership_number: string;
        proof: File | null;
    }>({
        business_name: profile?.businessName ?? '',
        summary: profile?.summary ?? '',
        services: profile?.services.join(', ') ?? '',
        specialisms: profile?.specialisms ?? [],
        provinces: profile?.provinces ?? [],
        remote: profile?.remote ?? true,
        price_guide: profile?.priceGuide ?? '',
        perk: profile?.perk ?? '',
        website: profile?.website ?? '',
        professional_body: profile?.professionalBody ?? '',
        membership_number: profile?.membershipNumber ?? '',
        proof: null,
    });
    const save = () => {
        form.transform((d) => ({
            ...d,
            services: d.services
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean),
        }));
        form.post(route('ecosystem.provider.save'), { forceFormData: true, preserveScroll: true });
    };
    const toggle = (key: 'specialisms' | 'provinces', value: string) =>
        form.setData(key, form.data[key].includes(value) ? form.data[key].filter((x) => x !== value) : [...form.data[key], value]);

    return (
        <AppLayout breadcrumbs={[{ title: 'My provider listing', href: '/provider' }]}>
            <Head title="My provider listing" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Service provider"
                    title={profile?.businessName ?? 'Offer your services to founders'}
                    description={STATUS[status]}
                />
                {status === 'needs_plan' && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        <span className="flex-1">
                            The provider plan{planPrice ? ` (R${planPrice / 100} a month)` : ''} lists you in the marketplace and sends you leads.
                        </span>
                        <Button asChild size="sm">
                            <Link href={planUrl}>Choose the plan</Link>
                        </Button>
                    </div>
                )}
                {profile?.reviewNote && (
                    <p className="rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        Our team asked: {profile.reviewNote}
                    </p>
                )}
                {status === 'listed' && profile && (
                    <p className="text-sm">
                        Your listing: <Link href={`/providers/${profile.slug}`}>/providers/{profile.slug}</Link>
                    </p>
                )}

                {/* QA GE-008 Leads first, with an empty state, and the plan and billing link. */}
                <div className="flex flex-wrap gap-2 text-sm">
                    <Button asChild size="sm" variant="outline">
                        <a href="#leads">Quote requests ({leads.filter((l) => l.status === 'requested').length} new)</a>
                    </Button>
                    <Button asChild size="sm" variant="outline">
                        <Link href="/billing">Plan and billing</Link>
                    </Button>
                    {status === 'listed' && profile && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={`/providers/${profile.slug}`}>View your public listing</Link>
                        </Button>
                    )}
                </div>
                <section id="leads" className="scroll-mt-20 space-y-2">
                    <h2 className="font-semibold">Leads and quote requests</h2>
                    {leads.length === 0 && (
                        <p className="text-muted-foreground rounded-xl border border-dashed p-4 text-sm">
                            No quote requests yet. When a founder asks you for a quote, it appears here and you are told by email and in the app.
                        </p>
                    )}
                    {leads.map((l) => (
                        <article key={l.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="flex-1 font-medium">
                                    {l.from}
                                    {l.venture ? ` · ${l.venture}` : ''}
                                </span>
                                <Badge variant="neutral">{l.statusLabel}</Badge>
                            </div>
                            <Conversation data={l.conversation} compact />
                            {(l.status === 'requested' || l.status === 'quoted') && <QuoteForm lead={l} />}
                        </article>
                    ))}
                </section>

                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Your listing</h2>
                    <label className="block space-y-1">
                        <span>Business name</span>
                        <Input value={form.data.business_name} onChange={(e) => form.setData('business_name', e.target.value)} />
                        <InputError message={form.errors.business_name} />
                    </label>
                    <label className="block space-y-1">
                        <span>About you</span>
                        <Textarea rows={4} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                        <InputError message={form.errors.summary} />
                    </label>
                    <label className="block space-y-1">
                        <span>Services (comma separated)</span>
                        <Input value={form.data.services} onChange={(e) => form.setData('services', e.target.value)} />
                        <InputError message={form.errors.services} />
                    </label>
                    <fieldset className="space-y-1">
                        <legend>Specialisms (up to 5)</legend>
                        <div className="flex flex-wrap gap-2">
                            {Object.entries(options.specialisms).map(([k, v]) => (
                                <button
                                    key={k}
                                    type="button"
                                    aria-pressed={form.data.specialisms.includes(k)}
                                    className={`min-h-9 rounded-full border px-3 ${form.data.specialisms.includes(k) ? 'border-emerald bg-emerald-50 font-medium dark:bg-emerald-950/50 dark:text-emerald-100' : ''}`}
                                    onClick={() => toggle('specialisms', k)}
                                >
                                    {v}
                                </button>
                            ))}
                        </div>
                        <InputError message={form.errors.specialisms} />
                    </fieldset>
                    <fieldset className="space-y-1">
                        <legend>Provinces you work in</legend>
                        <div className="flex flex-wrap gap-2">
                            {options.provinces.map((p) => (
                                <button
                                    key={p.value}
                                    type="button"
                                    aria-pressed={form.data.provinces.includes(p.value)}
                                    className={`min-h-9 rounded-full border px-3 ${form.data.provinces.includes(p.value) ? 'border-emerald bg-emerald-50 font-medium dark:bg-emerald-950/50 dark:text-emerald-100' : ''}`}
                                    onClick={() => toggle('provinces', p.value)}
                                >
                                    {p.label}
                                </button>
                            ))}
                        </div>
                    </fieldset>
                    <label className="flex items-center gap-2">
                        <Checkbox
                            checked={form.data.remote}
                            onCheckedChange={(v) => form.setData('remote', v === true)}
                            aria-label="Works remotely"
                        />
                        I can work remotely
                    </label>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="space-y-1">
                            <span>Price guide</span>
                            <Input
                                placeholder="From R1 500 per month"
                                value={form.data.price_guide}
                                onChange={(e) => form.setData('price_guide', e.target.value)}
                            />
                            <InputError message={form.errors.price_guide} />
                        </label>
                        <label className="space-y-1">
                            <span>Perk for founders on the platform (optional)</span>
                            <Input
                                placeholder="First consultation free"
                                value={form.data.perk}
                                onChange={(e) => form.setData('perk', e.target.value)}
                            />
                        </label>
                        <label className="space-y-1">
                            <span>Professional body (optional)</span>
                            <Input
                                placeholder="SAIPA, SAICA, LPC…"
                                value={form.data.professional_body}
                                onChange={(e) => form.setData('professional_body', e.target.value)}
                            />
                        </label>
                        <label className="space-y-1">
                            <span>Membership number</span>
                            <Input value={form.data.membership_number} onChange={(e) => form.setData('membership_number', e.target.value)} />
                            <InputError message={form.errors.membership_number} />
                        </label>
                        <label className="space-y-1">
                            <span>Website (optional)</span>
                            <Input value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} />
                            <InputError message={form.errors.website} />
                        </label>
                    </div>
                    <label className="block space-y-2">
                        <span className="block">
                            Proof of registration or membership (PDF or picture){profile?.proof && `, on file: ${profile.proof.name}`}
                        </span>
                        <input
                            type="file"
                            accept=".pdf,.png,.jpg,.jpeg"
                            className="file:bg-muted block w-full text-sm file:mr-3 file:rounded-md file:border file:px-3 file:py-1.5 file:text-sm"
                            onChange={(e) => form.setData('proof', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={form.errors.proof} />
                    </label>
                    <Button disabled={form.processing} onClick={save}>
                        {profile ? 'Save' : 'Send for checking'}
                    </Button>
                </section>
            </div>
        </AppLayout>
    );
}
