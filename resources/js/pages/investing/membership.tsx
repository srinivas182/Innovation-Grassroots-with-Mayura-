import { Head, router, usePage } from '@inertiajs/react';
import { Check, Lock, Minus } from 'lucide-react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface Props {
    plan: 'free' | 'member';
    period: 'monthly' | 'yearly' | null;
    paymentStatus: string | null;
    prices: { monthly: number; yearly: number };
    saving: number;
    fees: { listing_fee: number; success_fee_percent: number; investor_fee_percent: number };
    access: { dataRooms: boolean; lockedReason: string | null };
}

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const FEATURES: [string, boolean, boolean][] = [
    ['Browse mentor-approved pitch summaries', true, true],
    ['Matching ventures by your preferences', true, true],
    ['Message founders after they accept', true, true],
    ['Data rooms behind NDA', false, true],
    ['Due-diligence reports, investment thesis and risk grade', false, true],
    ['Early access to new pitches', false, true],
    ['Portfolio tracking and updates', false, true],
];

export default function Membership({ plan, period, paymentStatus, prices, saving, fees, access }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [billing, setBilling] = useState<'monthly' | 'yearly'>(period ?? 'yearly');
    const choose = (p: 'free' | 'member') =>
        router.put(route('investing.membership.update'), { plan: p, period: p === 'member' ? billing : null }, { preserveScroll: true });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Investing', href: '/investor/onboarding' },
                { title: 'Membership', href: '/investor/membership' },
            ]}
        >
            <Head title="Investor membership" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader title="Choose your plan" description="No hidden fees. Everything you could pay is shown here." />
                {flash?.status === 'onboarded' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Your investor profile is complete.
                    </p>
                )}
                {flash?.status === 'plan-saved' && <p className="text-sm text-green-700 dark:text-green-300">Plan saved.</p>}
                {!access.dataRooms && access.lockedReason && (
                    <p className="flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        <Lock className="size-4 shrink-0" aria-hidden /> Data rooms locked: {access.lockedReason}
                    </p>
                )}
                <div className="flex justify-center">
                    <div className="inline-flex rounded-lg border p-1" role="radiogroup" aria-label="Billing">
                        {(['monthly', 'yearly'] as const).map((b) => (
                            <button
                                key={b}
                                type="button"
                                role="radio"
                                aria-checked={billing === b}
                                onClick={() => setBilling(b)}
                                className={cn('min-h-10 rounded-md px-4 text-sm', billing === b ? 'bg-primary text-primary-foreground' : '')}
                            >
                                {b === 'monthly' ? 'Monthly' : `Yearly · save ${zar(saving)}`}
                            </button>
                        ))}
                    </div>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                    {(['free', 'member'] as const).map((p) => (
                        <section
                            key={p}
                            className={cn('flex flex-col gap-4 rounded-2xl border p-6', p === 'member' && 'border-primary ring-primary ring-1')}
                        >
                            <div className="flex items-center justify-between">
                                <h2 className="text-lg font-semibold">{p === 'free' ? 'Free' : 'Member'}</h2>
                                {plan === p && <Badge variant="success">Current plan</Badge>}
                            </div>
                            <p className="font-display text-3xl font-semibold">
                                {p === 'free' ? 'R0' : billing === 'monthly' ? zar(prices.monthly) : zar(prices.yearly)}
                                {p === 'member' && (
                                    <span className="text-muted-foreground text-base font-normal">/{billing === 'monthly' ? 'month' : 'year'}</span>
                                )}
                            </p>
                            <ul className="flex-1 space-y-2 text-sm">
                                {FEATURES.map(([label, free, member]) => {
                                    const on = p === 'free' ? free : member;
                                    return (
                                        <li key={label} className={cn('flex gap-2', !on && 'text-muted-foreground')}>
                                            {on ? (
                                                <Check className="text-primary size-4 shrink-0" aria-label="Included" />
                                            ) : (
                                                <Minus className="size-4 shrink-0" aria-label="Not included" />
                                            )}
                                            {label}
                                        </li>
                                    );
                                })}
                            </ul>
                            <Button
                                variant={p === 'member' ? 'default' : 'outline'}
                                disabled={plan === p && (p === 'free' || period === billing)}
                                onClick={() => choose(p)}
                            >
                                {plan === p && (p === 'free' || period === billing)
                                    ? 'Current plan'
                                    : p === 'free'
                                      ? 'Use free plan'
                                      : plan === 'member'
                                        ? `Switch to ${billing} billing`
                                        : 'Become a member'}
                            </Button>
                        </section>
                    ))}
                </div>
                {plan === 'member' && paymentStatus === 'due' && (
                    <p className="text-muted-foreground text-center text-sm">
                        Membership is active. Secure card and EFT payment opens soon; we will let you know before anything is charged.
                    </p>
                )}
                <section className="bg-surface rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Other fees</h2>
                    <p className="text-muted-foreground">
                        Investor fee on investments: {fees.investor_fee_percent}%. Founders pay a success fee of {fees.success_fee_percent}% of funds
                        raised; it is shown on every pitch. The platform never holds your money; payments will go through a licensed partner.
                    </p>
                </section>
            </div>
        </AppLayout>
    );
}
