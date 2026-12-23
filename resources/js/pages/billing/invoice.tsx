import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Printer, Upload } from 'lucide-react';
import { useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { rand } from '@/lib/money';
import { type SharedData } from '@/types';

import { type InvoiceRow } from './index';

interface Props {
    invoice: InvoiceRow & {
        seller: Record<string, string>;
        buyer: Record<string, string>;
        vatRegistered: boolean;
        vatRate: number;
        price: number;
        discount: number;
        subtotal: number;
        vat: number;
        date: string;
        due: string;
        paid: string | null;
        proof: boolean;
    };
    bank: Record<string, string>;
    methods: { key: string; label: string }[];
    isOwner: boolean;
    cancelled: boolean;
}

export default function InvoicePage({ invoice: i, bank, methods, isOwner, cancelled }: Props) {
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [method, setMethod] = useState(methods[0]?.key ?? '');
    const proof = useForm<{ file: File | null }>({ file: null });
    const waiting = i.status === 'open' && i.method !== null && i.method !== 'eft' && !cancelled;

    // While a gateway confirms the payment, check again every few seconds (for up to a minute).
    useEffect(() => {
        if (!waiting) return;
        let n = 0;
        const t = setInterval(() => {
            n += 1;
            if (n > 12) clearInterval(t);
            router.reload({ only: ['invoice', 'methods'] });
        }, 5000);
        return () => clearInterval(t);
    }, [waiting]);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Billing', href: '/billing' },
                { title: i.number ?? 'Invoice', href: `/billing/invoices/${i.reference}` },
            ]}
        >
            <Head title={i.number ?? 'Invoice'} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                {cancelled && (
                    <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300 print:hidden">
                        The payment was cancelled. You can try again below.
                    </p>
                )}
                {flash?.status === 'proof-uploaded' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300 print:hidden">
                        Thank you. We will confirm your payment when it reaches our account.
                    </p>
                )}
                {waiting && (
                    <p className="rounded-lg bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-300 print:hidden">
                        We are confirming your payment with the payment provider. This page updates by itself.
                    </p>
                )}
                <article className="bg-card space-y-6 rounded-xl border p-6 print:border-0">
                    <header className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h1 className="font-display text-2xl font-semibold">{i.vatRegistered ? 'Tax invoice' : 'Invoice'}</h1>
                            <p className="text-sm">{i.number}</p>
                            <p className="text-muted-foreground text-sm">Date {i.date}</p>
                        </div>
                        <Badge variant={i.status === 'paid' ? 'success' : i.status === 'void' ? 'neutral' : 'warning'}>
                            {i.status === 'paid' ? `Paid ${i.paid}` : i.status === 'void' ? 'Cancelled' : `Due ${i.due}`}
                        </Badge>
                    </header>
                    <div className="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <p className="text-muted-foreground text-xs">From</p>
                            <p className="font-medium">{i.seller.legal_name}</p>
                            {i.seller.registration_number && <p>Reg. {i.seller.registration_number}</p>}
                            {i.vatRegistered && i.seller.vat_number && <p>VAT no. {i.seller.vat_number}</p>}
                            {i.seller.address && <p className="whitespace-pre-line">{i.seller.address}</p>}
                            {i.seller.email && <p>{i.seller.email}</p>}
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs">To</p>
                            <p className="font-medium">{i.buyer.name}</p>
                            {i.buyer.registration && <p>Reg. {i.buyer.registration}</p>}
                            <p>{i.buyer.email}</p>
                        </div>
                    </div>
                    <table className="w-full text-sm">
                        <tbody>
                            <tr className="border-b">
                                <td className="py-2">{i.description}</td>
                                <td className="py-2 text-right">{rand(i.price)}</td>
                            </tr>
                            {i.discount > 0 && (
                                <tr className="border-b">
                                    <td className="py-2">Discount</td>
                                    <td className="py-2 text-right">−{rand(i.discount)}</td>
                                </tr>
                            )}
                            {i.vatRegistered && (
                                <>
                                    <tr>
                                        <td className="pt-2">Amount excluding VAT</td>
                                        <td className="pt-2 text-right">{rand(i.subtotal)}</td>
                                    </tr>
                                    <tr>
                                        <td>VAT at {i.vatRate}%</td>
                                        <td className="text-right">{rand(i.vat)}</td>
                                    </tr>
                                </>
                            )}
                            <tr className="font-semibold">
                                <td className="pt-2">Total</td>
                                <td className="pt-2 text-right">{rand(i.total)}</td>
                            </tr>
                        </tbody>
                    </table>
                    {i.status === 'open' && bank.account_number && (
                        <div className="bg-surface space-y-1 rounded-lg border p-4 text-sm">
                            <p className="font-semibold">Pay by bank transfer (EFT)</p>
                            <p>
                                {bank.bank_name} · {bank.account_name}
                            </p>
                            <p>
                                Account {bank.account_number} ({bank.account_type}) · branch {bank.branch_code}
                            </p>
                            <p>
                                Reference: <span className="font-mono font-semibold">{i.number}</span>
                            </p>
                        </div>
                    )}
                </article>
                <div className="flex flex-wrap gap-2 print:hidden">
                    <Button variant="outline" onClick={() => window.print()}>
                        <Printer className="size-4" /> Print or save as PDF
                    </Button>
                </div>
                {isOwner && i.status === 'open' && methods.length > 0 && (
                    <section className="bg-card space-y-3 rounded-xl border p-4 print:hidden">
                        <h2 className="font-semibold">Pay this invoice</h2>
                        <div className="flex flex-wrap gap-2">
                            <select
                                aria-label="Payment method"
                                className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                                value={method}
                                onChange={(e) => setMethod(e.target.value)}
                            >
                                {methods.map((m) => (
                                    <option key={m.key} value={m.key}>
                                        {m.label}
                                    </option>
                                ))}
                            </select>
                            <Button onClick={() => router.post(route('platform.billing.invoice.pay', i.reference), { method, save_card: true })}>
                                Pay {rand(i.total)}
                            </Button>
                        </div>
                        <InputError message={errors.method} />
                        {bank.account_number && (
                            <form
                                className="flex flex-wrap items-center gap-2 border-t pt-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    proof.post(route('platform.billing.invoice.proof', i.reference), { forceFormData: true, preserveScroll: true });
                                }}
                            >
                                <span className="text-sm">Paid by EFT? Upload the proof of payment:</span>
                                <Input
                                    aria-label="Proof of payment"
                                    type="file"
                                    accept=".pdf,image/*"
                                    className="max-w-xs"
                                    onChange={(e) => proof.setData('file', e.target.files?.[0] ?? null)}
                                />
                                <Button type="submit" variant="outline" size="sm" disabled={!proof.data.file}>
                                    <Upload className="size-4" /> Upload
                                </Button>
                                <InputError className="w-full" message={proof.errors.file} />
                                {i.proof && <span className="text-muted-foreground text-xs">Proof received.</span>}
                            </form>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
