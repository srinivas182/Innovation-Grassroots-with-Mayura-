import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { rand } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

import { type PlanRow } from './index';

interface Props {
    plan: PlanRow;
    organisation: { slug: string; name: string } | null;
    venture?: { slug: string; name: string } | null;
    amounts: { subtotal: number; vat: number; total: number; discount: number; price: number };
    vat: { registered: boolean; rate: number };
    coupon: string | null;
    couponError: string | null;
    methods: { key: string; label: string; saveCard: boolean; test: boolean }[];
}

export default function Checkout({ plan, organisation, venture, amounts, vat, coupon, couponError, methods }: Props) {
    // S69 Mohit 2 Jan: with no payment method on, staff are told where to switch one on.
    const isStaff = usePage<SharedData>().props.auth.isStaff === true;
    const [code, setCode] = useState(coupon ?? '');
    const form = useForm<{ method: string; coupon: string; save_card: boolean; organisation: string; venture: string }>({
        method: methods[0]?.key ?? '',
        coupon: coupon ?? '',
        save_card: true,
        organisation: organisation?.slug ?? '',
        venture: venture?.slug ?? '',
    });
    const chosen = methods.find((m) => m.key === form.data.method);
    const apply = () =>
        router.get(
            `/billing/checkout/${plan.key}`,
            { coupon: code || undefined, organisation: organisation?.slug, venture: venture?.slug },
            { preserveScroll: true },
        );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Billing', href: '/billing' },
                { title: 'Checkout', href: `/billing/checkout/${plan.key}` },
            ]}
        >
            <Head title={`Checkout · ${plan.name}`} />
            <div className="mx-auto w-full max-w-xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Checkout"
                    title={plan.name}
                    description={organisation ? `For ${organisation.name}` : venture ? `For ${venture.name}` : undefined}
                />
                <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                    <div className="flex justify-between">
                        <span>
                            {plan.name} ({plan.intervalLabel})
                        </span>
                        <span>{rand(amounts.price)}</span>
                    </div>
                    {amounts.discount > 0 && (
                        <div className="flex justify-between text-emerald-700 dark:text-emerald-300">
                            <span>Discount ({coupon})</span>
                            <span>−{rand(amounts.discount)}</span>
                        </div>
                    )}
                    {vat.registered && (
                        <div className="text-muted-foreground flex justify-between">
                            <span>Includes VAT at {vat.rate}%</span>
                            <span>{rand(amounts.vat)}</span>
                        </div>
                    )}
                    <div className="flex justify-between border-t pt-2 font-semibold">
                        <span>Total</span>
                        <span>{rand(amounts.total)}</span>
                    </div>
                    <p className="text-muted-foreground text-xs">
                        No hidden fees. {plan.interval !== 'once' && 'Cancel any time; you keep access until the end of the paid period.'}
                    </p>
                </section>
                <div className="flex gap-2">
                    <Input aria-label="Discount code" placeholder="Discount code" value={code} onChange={(e) => setCode(e.target.value)} />
                    <Button type="button" variant="outline" onClick={apply}>
                        Apply
                    </Button>
                </div>
                {couponError && <p className="text-sm text-red-700 dark:text-red-300">{couponError}</p>}
                <section className="space-y-2">
                    <h2 className="font-semibold">How would you like to pay?</h2>
                    {methods.length === 0 &&
                        (isStaff ? (
                            <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                                No payment method is switched on. Switch one on under{' '}
                                <Link href="/admin/billing?tab=methods" className="font-semibold underline">
                                    Admin → Billing → Payment methods
                                </Link>{' '}
                                (EFT needs no set-up). A listing package can also be waived under Admin → Deals.
                            </p>
                        ) : (
                            <p className="text-sm">
                                Online payment is not switched on yet. Please contact Grassroots Enterprise HQ: they can switch on bank transfer (EFT)
                                for you, or waive the fee.
                            </p>
                        ))}
                    <div className="space-y-2" role="radiogroup" aria-label="Payment method">
                        {methods.map((m) => (
                            <button
                                key={m.key}
                                type="button"
                                role="radio"
                                aria-checked={form.data.method === m.key}
                                onClick={() => form.setData('method', m.key)}
                                className={cn(
                                    'flex min-h-12 w-full items-center gap-2 rounded-xl border p-3 text-left text-sm',
                                    form.data.method === m.key ? 'border-emerald ring-emerald ring-2' : 'bg-card',
                                )}
                            >
                                <span className="flex-1 font-medium">{m.label}</span>
                                {m.test && <Badge variant="warning">Test mode</Badge>}
                            </button>
                        ))}
                    </div>
                    {chosen?.saveCard && (
                        <label className="flex min-h-11 items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.save_card}
                                onCheckedChange={(v) => form.setData('save_card', v === true)}
                                aria-label="Save card for renewals"
                            />
                            Save my card for automatic renewals (you can cancel any time)
                        </label>
                    )}
                    {chosen?.key === 'eft' && (
                        <p className="text-muted-foreground text-xs">
                            You will see our bank details and your reference on the next page. Your plan starts when the payment arrives.
                        </p>
                    )}
                    <InputError message={form.errors.method} />
                </section>
                <Button
                    className="w-full"
                    size="lg"
                    disabled={!form.data.method || form.processing}
                    onClick={() => form.post(route('platform.billing.pay', plan.key))}
                >
                    <Lock className="size-4" /> Pay {rand(amounts.total)}
                </Button>
            </div>
        </AppLayout>
    );
}
