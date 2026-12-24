import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, CreditCard } from 'lucide-react';

import { askConfirm } from '@/components/app-feedback';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { rand } from '@/lib/money';
import { type SharedData } from '@/types';

export type PlanRow = {
    key: string;
    name: string;
    audience: string;
    audienceLabel: string;
    interval: string;
    intervalLabel: string;
    price: number;
    features: string[];
};
type Sub = {
    id: number;
    plan: string;
    organisation: string | null;
    status: string;
    method: string | null;
    ends: string | null;
    cancelling: boolean;
    recurring: boolean;
    savedCard: boolean;
};
export type InvoiceRow = {
    reference: string;
    number: string | null;
    description: string;
    total: number;
    status: string;
    method: string | null;
    kind: string;
    created: string;
};

const STATUS: Record<string, ['success' | 'warning' | 'info' | 'neutral' | 'danger', string]> = {
    active: ['success', 'Active'],
    past_due: ['danger', 'Payment overdue'],
    pending: ['info', 'Waiting for payment'],
    open: ['warning', 'Unpaid'],
    paid: ['success', 'Paid'],
    void: ['neutral', 'Cancelled'],
};

export default function Billing({
    subscriptions,
    invoices,
    plans,
    organisations,
}: {
    subscriptions: Sub[];
    invoices: InvoiceRow[];
    plans: PlanRow[];
    organisations: { slug: string; name: string }[];
}) {
    const { flash } = usePage<SharedData>().props;
    const buy = (p: PlanRow) =>
        ['organisation', 'corporate'].includes(p.audience) && organisations[0]
            ? `/billing/checkout/${p.key}?organisation=${organisations[0].slug}`
            : `/billing/checkout/${p.key}`;

    return (
        <AppLayout breadcrumbs={[{ title: 'Billing', href: '/billing' }]}>
            <Head title="Billing" />
            <div className="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Account"
                    title="Plans and billing"
                    description="Students and mentors always use Grassroots Enterprise free. Cancel any plan in two clicks."
                />
                {flash?.status === 'subscription-cancelled' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Cancelled. You keep access until the end of the period you paid for.
                    </p>
                )}
                {subscriptions.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Your plans</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {subscriptions.map((s) => {
                                const [variant, label] = STATUS[s.status] ?? ['neutral', s.status];
                                return (
                                    <li key={s.id} className="flex flex-wrap items-center gap-2 p-3">
                                        <div className="flex-1">
                                            <p className="font-medium">
                                                {s.plan}
                                                {s.organisation && ` · ${s.organisation}`}
                                            </p>
                                            <p className="text-muted-foreground text-xs">
                                                {s.ends && (s.cancelling ? `Ends ${s.ends}` : s.recurring ? `Renews ${s.ends}` : `Until ${s.ends}`)}
                                                {s.savedCard && ' · card saved for renewals'}
                                            </p>
                                        </div>
                                        <Badge variant={variant}>{s.cancelling ? 'Cancelling' : label}</Badge>
                                        {s.recurring && ['active', 'past_due', 'pending'].includes(s.status) && !s.cancelling && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={async () =>
                                                    (await askConfirm('Cancel this plan? You keep access until the end of the paid period.', {
                                                        destructive: true,
                                                    })) && router.post(route('platform.billing.cancel', s.id), {}, { preserveScroll: true })
                                                }
                                            >
                                                Cancel
                                            </Button>
                                        )}
                                        {s.cancelling && s.status === 'active' && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => router.post(route('platform.billing.resume', s.id), {}, { preserveScroll: true })}
                                            >
                                                Keep my plan
                                            </Button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}
                <section className="space-y-3">
                    <h2 className="font-semibold">Plans for you</h2>
                    {plans.length === 0 && <p className="text-muted-foreground text-sm">There is nothing to pay for: your account is free.</p>}
                    <div className="grid gap-4 md:grid-cols-2">
                        {plans.map((p) => (
                            <div key={p.key} className="bg-card flex flex-col gap-3 rounded-2xl border p-5">
                                <div>
                                    <p className="text-muted-foreground text-xs">{p.audienceLabel}</p>
                                    <h3 className="font-semibold">{p.name}</h3>
                                    <p className="font-display mt-1 text-2xl font-semibold">
                                        {rand(p.price, 0)} <span className="text-muted-foreground text-sm font-normal">{p.intervalLabel}</span>
                                    </p>
                                </div>
                                <ul className="text-muted-foreground flex-1 space-y-1 text-sm">
                                    {p.features.map((f) => (
                                        <li key={f} className="flex gap-1.5">
                                            <Check className="text-emerald mt-0.5 size-4 shrink-0" /> {f}
                                        </li>
                                    ))}
                                </ul>
                                <Button asChild>
                                    <Link href={buy(p)}>
                                        <CreditCard className="size-4" /> Choose
                                    </Link>
                                </Button>
                            </div>
                        ))}
                    </div>
                </section>
                {invoices.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Invoices</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {invoices.map((i) => {
                                const [variant, label] = STATUS[i.status] ?? ['neutral', i.status];
                                return (
                                    <li key={i.reference} className="flex flex-wrap items-center gap-2 p-3">
                                        <Link href={`/billing/invoices/${i.reference}`} className="flex-1 hover:underline">
                                            <span className="font-medium">{i.number}</span> · {i.description}
                                        </Link>
                                        <span>{rand(i.total)}</span>
                                        <Badge variant={variant}>{label}</Badge>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
