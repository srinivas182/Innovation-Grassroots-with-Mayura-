import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface Template {
    key: string;
    title: string;
    description: string;
    version: number;
    body: string;
    reviewed: boolean;
    reviewedBy: string | null;
    reviewedOn: string | null;
    reviewNote: string | null;
    versions: number;
}

interface Round {
    id: number;
    venture: string;
    slug: string;
    status: string;
    raised: number;
    price: number;
    capTable: { name: string; before: number; new: number; total: number; percent: number; amount: number }[];
    closedOn: string;
    note: string | null;
}

interface Props {
    tab: 'settings' | 'templates' | 'rounds' | 'listing';
    isAdmin: boolean;
    settings: {
        commitments_enabled: boolean;
        legal_signoff_by: string | null;
        legal_signoff_on: string | null;
        minimum: number;
        success_fee_percent: number;
    };
    templates: Template[];
    placeholders: Record<string, string>;
    rounds: Round[];
    awaitingFee: { id: number; name: string; slug: string }[];
}

const TABS = [
    ['rounds', 'Round checks'],
    ['listing', 'Listing fees'],
    ['templates', 'Legal templates'],
    ['settings', 'Commitments'],
] as const;

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

function TemplateCard({ t, isAdmin }: { t: Template; isAdmin: boolean }) {
    const form = useForm({ body: t.body });
    const review = useForm({ note: '' });

    return (
        <article className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="flex-1 font-semibold">{t.title}</h2>
                <Badge variant="neutral">Version {t.version}</Badge>
                <Badge variant={t.reviewed ? 'success' : 'warning'}>{t.reviewed ? `Reviewed ${t.reviewedOn}` : 'Lawyer review needed'}</Badge>
            </div>
            <p className="text-muted-foreground">{t.description}</p>
            {t.reviewed && t.reviewNote && <p className="text-xs">Review: {t.reviewNote}</p>}
            <Textarea
                rows={10}
                value={form.data.body}
                onChange={(e) => form.setData('body', e.target.value)}
                disabled={!isAdmin}
                className="font-mono text-xs"
            />
            <InputError message={form.errors.body} />
            {isAdmin && (
                <div className="flex flex-wrap items-end gap-2">
                    <Button
                        size="sm"
                        disabled={form.data.body === t.body}
                        onClick={() => form.put(route('investing.admin.deals.template', t.key), { preserveScroll: true })}
                    >
                        Save as version {t.version + 1}
                    </Button>
                    {!t.reviewed && (
                        <>
                            <Input
                                className="max-w-80"
                                placeholder="Reviewed by (lawyer or firm, date)"
                                value={review.data.note}
                                onChange={(e) => review.setData('note', e.target.value)}
                            />
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => review.post(route('investing.admin.deals.review', t.key), { preserveScroll: true })}
                            >
                                Record lawyer review
                            </Button>
                        </>
                    )}
                </div>
            )}
            <InputError message={review.errors.note} />
        </article>
    );
}

function RoundCard({ r }: { r: Round }) {
    const form = useForm({ decision: 'verify', note: '' });

    return (
        <article className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Link href={`/ventures/${r.slug}/preview`} className="flex-1 font-semibold hover:underline">
                    {r.venture}
                </Link>
                <Badge variant={r.status === 'verified' ? 'success' : r.status === 'queried' ? 'warning' : 'info'}>{r.status}</Badge>
            </div>
            <p>
                Closed {r.closedOn}: raised {zar(r.raised)} at R{r.price} per share.
            </p>
            <ul className="text-muted-foreground text-xs">
                {r.capTable.map((c, i) => (
                    <li key={i}>
                        {c.name}: {c.total} shares ({c.percent}%){c.amount ? `, invested ${zar(c.amount)}` : ''}
                    </li>
                ))}
            </ul>
            {r.note && <p className="text-xs text-amber-800 dark:text-amber-300">{r.note}</p>}
            {r.status === 'closed' && (
                <div className="space-y-2">
                    <Input
                        placeholder="Question for the founders (if not verifying)"
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                    <div className="flex gap-2">
                        <Button
                            size="sm"
                            onClick={() => router.post(route('investing.admin.deals.verify', r.id), { decision: 'verify' }, { preserveScroll: true })}
                        >
                            Verify
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    route('investing.admin.deals.verify', r.id),
                                    { decision: 'query', note: form.data.note },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Ask a question
                        </Button>
                    </div>
                </div>
            )}
        </article>
    );
}

/** S6-C back office: round checks, listing fees, legal templates and the commitments switch. */
export default function Deals(props: Props) {
    const { flash } = usePage<SharedData>().props;
    const settings = useForm<{
        commitments_enabled: boolean;
        legal_signoff_by: string;
        legal_signoff_on: string;
        minimum: string;
        success_fee_percent: string;
    }>({
        commitments_enabled: props.settings.commitments_enabled,
        legal_signoff_by: props.settings.legal_signoff_by ?? '',
        legal_signoff_on: props.settings.legal_signoff_on ?? '',
        minimum: String(props.settings.minimum),
        success_fee_percent: String(props.settings.success_fee_percent),
    });

    return (
        <AppLayout breadcrumbs={[{ title: 'Deals', href: '/admin/deals' }]}>
            <Head title="Deals" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Deals"
                    description="Rounds, commitments and settings. Investors pay a licensed escrow partner (Staff › Escrow); the platform never holds investors' money."
                />
                <nav className="-mx-1 flex gap-1 overflow-x-auto border-b" aria-label="Deal sections">
                    {TABS.map(([k, label]) => (
                        <Link
                            key={k}
                            href={`/admin/deals?tab=${k}`}
                            className={cn(
                                'shrink-0 px-3 py-2 text-sm whitespace-nowrap',
                                props.tab === k ? 'border-emerald border-b-2 font-semibold' : 'text-muted-foreground',
                            )}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                {flash?.status && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}

                {props.tab === 'rounds' && (
                    <div className="space-y-3">
                        {props.rounds.length === 0 && <p className="text-muted-foreground text-sm">No rounds closed yet.</p>}
                        {props.rounds.map((r) => (
                            <RoundCard key={r.id} r={r} />
                        ))}
                    </div>
                )}

                {props.tab === 'listing' && (
                    <ul className="divide-y rounded-xl border text-sm">
                        {props.awaitingFee.length === 0 && (
                            <li className="text-muted-foreground p-3">No ventures are waiting for the listing fee.</li>
                        )}
                        {props.awaitingFee.map((v) => (
                            <li key={v.id} className="flex items-center gap-3 p-3">
                                <span className="flex-1">{v.name}</span>
                                {props.isAdmin && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('investing.admin.deals.waive', v.slug), {}, { preserveScroll: true })}
                                    >
                                        Waive the fee and list
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {props.tab === 'templates' && (
                    <div className="space-y-4">
                        <p className="text-muted-foreground text-sm">
                            Placeholders:{' '}
                            {Object.entries(props.placeholders)
                                .map(([k, v]) => `${k} (${v})`)
                                .join(', ')}
                            . Saving makes a new version; signed documents keep theirs.
                        </p>
                        {props.templates.map((t) => (
                            <TemplateCard key={t.key} t={t} isAdmin={props.isAdmin} />
                        ))}
                    </div>
                )}

                {props.tab === 'settings' && (
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <p>
                            Commitments stay off until a South African securities lawyer confirms they are within the Companies Act rules for offers
                            that are not made to the public.
                        </p>
                        <label className="flex items-center gap-2">
                            <Checkbox
                                checked={settings.data.commitments_enabled}
                                disabled={!props.isAdmin}
                                onCheckedChange={(v) => settings.setData('commitments_enabled', v === true)}
                                aria-label="Commitments open"
                            />
                            Investors can commit to rounds
                        </label>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <label className="space-y-1">
                                <span>Legal sign-off by</span>
                                <Input
                                    value={settings.data.legal_signoff_by}
                                    onChange={(e) => settings.setData('legal_signoff_by', e.target.value)}
                                    disabled={!props.isAdmin}
                                />
                                <InputError message={settings.errors.legal_signoff_by} />
                            </label>
                            <label className="space-y-1">
                                <span>On</span>
                                <DateInput
                                    value={settings.data.legal_signoff_on}
                                    disabled={!props.isAdmin}
                                    onValue={(v) => settings.setData('legal_signoff_on', v)}
                                />
                                <InputError message={settings.errors.legal_signoff_on} />
                            </label>
                            <label className="space-y-1">
                                <span>Smallest commitment (rand)</span>
                                <Input
                                    type="number"
                                    value={settings.data.minimum}
                                    onChange={(e) => settings.setData('minimum', e.target.value)}
                                    disabled={!props.isAdmin}
                                />
                            </label>
                            <label className="space-y-1">
                                <span>Success fee (% of money released to a venture, paid by the venture)</span>
                                <Input
                                    type="number"
                                    step="0.1"
                                    value={settings.data.success_fee_percent}
                                    onChange={(e) => settings.setData('success_fee_percent', e.target.value)}
                                    disabled={!props.isAdmin}
                                />
                                <InputError message={settings.errors.success_fee_percent} />
                            </label>
                        </div>
                        {props.isAdmin && (
                            <Button
                                disabled={settings.processing}
                                onClick={() => settings.put(route('investing.admin.deals.settings'), { preserveScroll: true })}
                            >
                                Save
                            </Button>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
