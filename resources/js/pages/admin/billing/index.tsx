import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { rand } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

type Field = { name: string; label: string; secret: boolean; value: string };
type Method = { key: string; label: string; enabled: boolean; mode: string; configured: boolean; fields: Field[]; notifyUrl: string };
type Plan = {
    key: string;
    name: string;
    audience: string;
    interval: string;
    price_cents: number;
    licence: string | null;
    features: string[] | null;
    active: boolean;
};
type Coupon = {
    id: number;
    code: string;
    description: string | null;
    percent_off: number | null;
    amount_off_cents: number | null;
    plan_keys: string[] | null;
    max_redemptions: number | null;
    redemptions: number;
    active: boolean;
    expires: string | null;
};
type InvoiceRow = {
    reference: string;
    number: string;
    description: string;
    total: number;
    status: string;
    method: string | null;
    customer: string;
    email: string;
    created: string;
    proofUrl: string | null;
};
interface Props {
    tab: string;
    methods?: Method[];
    plans?: Plan[];
    audiences?: Record<string, string>;
    intervals?: Record<string, string>;
    coupons?: Coupon[];
    planKeys?: Record<string, string>;
    invoices?: InvoiceRow[];
    status?: string | null;
    settings?: Record<string, string | number | boolean>;
    note?: string;
    failed?: { id: number; method: string; amount: number; message: string | null; at: string; invoice: string | null }[];
    awaitingEft?: number;
    revenue30?: number;
    active?: number;
    pastDue?: number;
    methodsOn?: number;
}
const TABS = [
    ['overview', 'Overview'],
    ['methods', 'Payment methods'],
    ['plans', 'Plans and prices'],
    ['coupons', 'Coupons'],
    ['invoices', 'Invoices'],
    ['settings', 'Business, VAT and bank'],
] as const;

function MethodCard({ m }: { m: Method }) {
    const form = useForm<{ enabled: boolean; mode: string; label: string; credentials: Record<string, string> }>({
        enabled: m.enabled,
        mode: m.mode,
        label: m.label,
        credentials: Object.fromEntries(m.fields.map((f) => [f.name, f.value])),
    });
    return (
        <form
            className="bg-card space-y-3 rounded-xl border p-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(route('platform.admin.billing.methods', m.key), { preserveScroll: true });
            }}
        >
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    aria-label="Name shown at checkout"
                    className="max-w-xs font-medium"
                    value={form.data.label}
                    onChange={(e) => form.setData('label', e.target.value)}
                />
                <Badge variant={m.enabled ? 'success' : 'neutral'}>{m.enabled ? 'On' : 'Off'}</Badge>
                {m.key !== 'eft' && <Badge variant={m.mode === 'live' ? 'info' : 'warning'}>{m.mode === 'live' ? 'Live' : 'Sandbox'}</Badge>}
                {!m.configured && m.key !== 'eft' && <Badge variant="neutral">Not configured</Badge>}
            </div>
            {m.fields.length > 0 && (
                <div className="grid items-start gap-3 sm:grid-cols-2">
                    {m.fields.map((f) => (
                        <div key={f.name} className="grid gap-1.5">
                            <Label htmlFor={`${m.key}-${f.name}`}>{f.label}</Label>
                            <Input
                                id={`${m.key}-${f.name}`}
                                type={f.secret ? 'password' : 'text'}
                                autoComplete="off"
                                placeholder={f.secret && f.value ? 'Saved: type to replace' : ''}
                                value={form.data.credentials[f.name] ?? ''}
                                onChange={(e) => form.setData('credentials', { ...form.data.credentials, [f.name]: e.target.value })}
                            />
                        </div>
                    ))}
                </div>
            )}
            {m.key === 'eft' && (
                <p className="text-muted-foreground text-xs">
                    Bank details come from the "Business, VAT and bank" tab. You confirm each transfer under Invoices.
                </p>
            )}
            {m.key !== 'eft' && (
                <p className="text-muted-foreground flex flex-wrap items-center gap-1 text-xs">
                    Notification URL to give {m.key === 'paystack' ? 'Paystack (Settings → API keys and webhooks)' : 'the provider'}:
                    <code className="bg-muted rounded px-1 break-all">{m.notifyUrl}</code>
                    <button type="button" aria-label="Copy notification URL" onClick={() => navigator.clipboard?.writeText(m.notifyUrl)}>
                        <Copy className="size-3.5" />
                    </button>
                </p>
            )}
            <div className="flex flex-wrap items-center gap-4">
                <label className="flex min-h-11 items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.enabled}
                        onCheckedChange={(v) => form.setData('enabled', v === true)}
                        aria-label={`Switch ${m.label} on`}
                    />
                    Offer at checkout
                </label>
                {m.key !== 'eft' && m.key !== 'paystack' && (
                    <select
                        aria-label="Mode"
                        className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                        value={form.data.mode}
                        onChange={(e) => form.setData('mode', e.target.value)}
                    >
                        <option value="sandbox">Sandbox (testing)</option>
                        <option value="live">Live</option>
                    </select>
                )}
                {m.key === 'paystack' && (
                    <span className="text-muted-foreground text-xs">Test or live follows your keys (sk_test_ or sk_live_).</span>
                )}
                <Button type="submit" size="sm" disabled={form.processing}>
                    Save
                </Button>
            </div>
        </form>
    );
}

function PlanRow({ p, intervals, audiences }: { p: Plan; intervals: Record<string, string>; audiences: Record<string, string> }) {
    const form = useForm({ name: p.name, price: String(p.price_cents / 100), active: p.active, features: (p.features ?? []).join('\n') });
    return (
        <form
            className="bg-card grid gap-2 rounded-xl border p-4 sm:grid-cols-[1fr_140px_auto]"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({
                    ...d,
                    features: d.features
                        .split('\n')
                        .map((s) => s.trim())
                        .filter(Boolean),
                }));
                form.put(route('platform.admin.billing.plans', p.key), { preserveScroll: true });
            }}
        >
            <div className="space-y-1">
                <Input aria-label="Plan name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                <p className="text-muted-foreground text-xs">
                    {audiences[p.audience]} · {intervals[p.interval]}
                    {p.licence && ` · ${p.licence} licence`}
                </p>
            </div>
            <div className="relative">
                <span className="text-muted-foreground absolute top-3 left-3 text-sm">R</span>
                <Input
                    aria-label="Price in rand"
                    className="pl-7"
                    type="number"
                    min={0}
                    step="0.01"
                    value={form.data.price}
                    onChange={(e) => form.setData('price', e.target.value)}
                />
            </div>
            <div className="flex items-center gap-2">
                <label className="flex items-center gap-1 text-xs">
                    <Checkbox checked={form.data.active} onCheckedChange={(v) => form.setData('active', v === true)} aria-label="Active" /> On sale
                </label>
                <Button size="sm" type="submit">
                    Save
                </Button>
            </div>
            <Textarea
                aria-label="Features, one per line"
                className="sm:col-span-3"
                rows={2}
                value={form.data.features}
                onChange={(e) => form.setData('features', e.target.value)}
            />
            <InputError className="sm:col-span-3" message={form.errors.price} />
        </form>
    );
}

function NewCoupon({ planKeys }: { planKeys: Record<string, string> }) {
    const form = useForm({
        code: '',
        description: '',
        percent_off: '',
        amount_off: '',
        plan_keys: [] as string[],
        max_redemptions: '',
        expires_at: '',
    });
    return (
        <form
            className="bg-card grid gap-2 rounded-xl border p-4 sm:grid-cols-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('platform.admin.billing.coupons.store'), { preserveScroll: true, onSuccess: () => form.reset() });
            }}
        >
            <Input aria-label="Code" placeholder="CODE" value={form.data.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} />
            <Input
                aria-label="Percent off"
                type="number"
                placeholder="% off"
                value={form.data.percent_off}
                onChange={(e) => form.setData('percent_off', e.target.value)}
            />
            <Input
                aria-label="Rand off"
                type="number"
                placeholder="or R off"
                value={form.data.amount_off}
                onChange={(e) => form.setData('amount_off', e.target.value)}
            />
            <Input
                aria-label="Description"
                className="sm:col-span-3"
                placeholder="Description (optional)"
                value={form.data.description}
                onChange={(e) => form.setData('description', e.target.value)}
            />
            <Input
                aria-label="Maximum uses"
                type="number"
                placeholder="Maximum uses"
                value={form.data.max_redemptions}
                onChange={(e) => form.setData('max_redemptions', e.target.value)}
            />
            <DateInput aria-label="Expires" value={form.data.expires_at} onValue={(v) => form.setData('expires_at', v)} />
            <select
                aria-label="Only for plans"
                multiple
                className="border-input bg-background min-h-11 rounded-md border px-2 text-sm"
                value={form.data.plan_keys}
                onChange={(e) =>
                    form.setData(
                        'plan_keys',
                        Array.from(e.target.selectedOptions).map((o) => o.value),
                    )
                }
            >
                {Object.entries(planKeys).map(([k, v]) => (
                    <option key={k} value={k}>
                        {v}
                    </option>
                ))}
            </select>
            <InputError className="sm:col-span-3" message={form.errors.code ?? form.errors.percent_off ?? form.errors.expires_at} />
            <Button type="submit" className="sm:col-span-3">
                Create coupon
            </Button>
        </form>
    );
}

function Confirm({ reference }: { reference: string }) {
    const [ref, setRef] = useState('');
    return (
        <div className="flex gap-2">
            <Input
                aria-label="Bank reference"
                className="h-9 max-w-40"
                placeholder="Bank statement ref"
                value={ref}
                onChange={(e) => setRef(e.target.value)}
            />
            <Button
                size="sm"
                disabled={!ref}
                onClick={() => router.post(route('platform.admin.billing.confirm', reference), { bank_reference: ref }, { preserveScroll: true })}
            >
                Confirm EFT
            </Button>
        </div>
    );
}

function Settings({ settings, note }: { settings: Record<string, string | number | boolean>; note: string }) {
    const form = useForm({ ...settings, note } as Record<string, string | number | boolean>);
    const text = (k: string, label: string, type = 'text') => (
        <div className="grid gap-1.5">
            <Label htmlFor={k}>{label}</Label>
            <Input id={k} type={type} value={String(form.data[k] ?? '')} onChange={(e) => form.setData(k, e.target.value)} />
            <InputError message={form.errors[k]} />
        </div>
    );
    return (
        <form
            className="bg-card space-y-4 rounded-xl border p-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(route('platform.admin.billing.settings'), { preserveScroll: true });
            }}
        >
            <h2 className="font-semibold">Seller details on invoices</h2>
            <div className="grid items-start gap-3 sm:grid-cols-2">
                {text('legal_name', 'Legal name')}
                {text('registration_number', 'Company registration number')}
                {text('email', 'Billing email', 'email')}
                {text('phone', 'Phone')}
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="address">Address</Label>
                <Textarea id="address" rows={2} value={String(form.data.address ?? '')} onChange={(e) => form.setData('address', e.target.value)} />
            </div>
            <h2 className="font-semibold">VAT</h2>
            <label className="flex min-h-11 items-center gap-2 text-sm">
                <Checkbox
                    checked={Boolean(form.data.vat_registered)}
                    onCheckedChange={(v) => form.setData('vat_registered', v === true)}
                    aria-label="VAT registered"
                />
                Registered for VAT (invoices become tax invoices)
            </label>
            {Boolean(form.data.vat_registered) && (
                <div className="grid gap-3 sm:grid-cols-3">
                    {text('vat_number', 'VAT number')}
                    {text('vat_rate', 'VAT rate (%)', 'number')}
                    <label className="flex min-h-11 items-center gap-2 self-end text-sm">
                        <Checkbox
                            checked={Boolean(form.data.prices_include_vat)}
                            onCheckedChange={(v) => form.setData('prices_include_vat', v === true)}
                            aria-label="Prices include VAT"
                        />
                        Plan prices include VAT
                    </label>
                </div>
            )}
            {text('invoice_prefix', 'Invoice number prefix')}
            <h2 className="font-semibold">Bank account for EFT</h2>
            <div className="grid gap-3 sm:grid-cols-2">
                {text('bank_name', 'Bank')}
                {text('account_name', 'Account name')}
                {text('account_number', 'Account number')}
                {text('branch_code', 'Branch code')}
                {text('account_type', 'Account type')}
            </div>
            {text('note', 'Note under prices on the public site')}
            <Button type="submit" disabled={form.processing}>
                Save
            </Button>
        </form>
    );
}

export default function BillingAdmin(props: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <AppLayout breadcrumbs={[{ title: 'Billing', href: '/admin/billing' }]}>
            <Head title="Billing" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Administrators"
                    title="Billing"
                    description="Payment methods, prices, coupons and invoices. Only platform fees are paid here, never investment money."
                />
                <nav className="-mx-1 flex gap-1 overflow-x-auto border-b" aria-label="Billing sections">
                    {TABS.map(([k, label]) => (
                        <Link
                            key={k}
                            href={`/admin/billing?tab=${k}`}
                            className={cn(
                                'shrink-0 px-3 py-2 text-sm whitespace-nowrap',
                                props.tab === k ? 'border-emerald border-b-2 font-semibold' : 'text-muted-foreground',
                            )}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                {flash?.status && ['method-saved', 'plan-saved', 'settings-saved'].includes(flash.status) && (
                    <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>
                )}
                <InputError message={errors.method} />

                {props.tab === 'overview' && (
                    <>
                        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                            <StatTile label="Paid in the last 30 days" value={rand(props.revenue30 ?? 0, 0)} />
                            <StatTile
                                label="Active plans"
                                value={String(props.active ?? 0)}
                                hint={props.pastDue ? `${props.pastDue} overdue` : undefined}
                            />
                            <StatTile label="EFTs to confirm" value={String(props.awaitingEft ?? 0)} />
                            <StatTile label="Payment methods switched on" value={String(props.methodsOn ?? 0)} hint="Ways people can pay you" />
                        </div>
                        <section className="space-y-2">
                            <h2 className="font-semibold">Failed payments (30 days)</h2>
                            {(props.failed ?? []).length === 0 && <p className="text-muted-foreground text-sm">None.</p>}
                            <ul className="divide-y rounded-xl border text-sm">
                                {(props.failed ?? []).map((f) => (
                                    <li key={f.id} className="flex flex-wrap gap-2 p-3">
                                        <span className="flex-1">{f.message}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {f.method} · {rand(f.amount)} · {f.at}
                                        </span>
                                        {f.invoice && (
                                            <Link href={`/billing/invoices/${f.invoice}`} className="text-xs underline">
                                                Invoice
                                            </Link>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </>
                )}
                {props.tab === 'methods' && (
                    <div className="space-y-4">
                        <p className="text-muted-foreground text-sm">
                            Credentials are encrypted and never shown again in full. Test with sandbox details first, then switch to live. PayFast and
                            Paystack can save cards for automatic renewals; Peach Payments, Ozow and EFT customers get a renewal invoice with a
                            payment link.
                        </p>
                        {(props.methods ?? []).map((m) => (
                            <MethodCard key={m.key} m={m} />
                        ))}
                    </div>
                )}
                {props.tab === 'plans' && (
                    <div className="space-y-3">
                        <p className="text-muted-foreground text-sm">
                            Prices here are the ones on the public site and at checkout. Students and mentors never pay.
                        </p>
                        {(props.plans ?? []).map((p) => (
                            <PlanRow key={p.key} p={p} intervals={props.intervals ?? {}} audiences={props.audiences ?? {}} />
                        ))}
                    </div>
                )}
                {props.tab === 'coupons' && (
                    <div className="space-y-4">
                        <NewCoupon planKeys={props.planKeys ?? {}} />
                        <ul className="divide-y rounded-xl border text-sm">
                            {(props.coupons ?? []).map((c) => (
                                <li key={c.id} className="flex flex-wrap items-center gap-2 p-3">
                                    <span className="font-mono font-semibold">{c.code}</span>
                                    <span className="flex-1">
                                        {c.percent_off ? `${c.percent_off}% off` : rand(c.amount_off_cents ?? 0) + ' off'}
                                        {c.description && ` · ${c.description}`}
                                    </span>
                                    <span className="text-muted-foreground text-xs">
                                        used {c.redemptions}
                                        {c.max_redemptions && ` of ${c.max_redemptions}`}
                                        {c.expires && ` · until ${c.expires}`}
                                    </span>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            router.patch(route('platform.admin.billing.coupons.toggle', c.id), {}, { preserveScroll: true })
                                        }
                                    >
                                        {c.active ? 'Switch off' : 'Switch on'}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                {props.tab === 'invoices' && (
                    <div className="space-y-3">
                        <div className="flex gap-2">
                            {['', 'open', 'paid', 'void'].map((s) => (
                                <Button
                                    key={s}
                                    size="sm"
                                    variant={(props.status ?? '') === s ? 'default' : 'outline'}
                                    onClick={() => router.get('/admin/billing', { tab: 'invoices', status: s || undefined })}
                                >
                                    {s === '' ? 'All' : s === 'open' ? 'Unpaid' : s === 'paid' ? 'Paid' : 'Cancelled'}
                                </Button>
                            ))}
                        </div>
                        <ul className="divide-y rounded-xl border text-sm">
                            {(props.invoices ?? []).map((i) => (
                                <li key={i.reference} className="flex flex-wrap items-center gap-2 p-3">
                                    <div className="min-w-48 flex-1">
                                        <Link href={`/billing/invoices/${i.reference}`} className="font-medium hover:underline">
                                            {i.number}
                                        </Link>
                                        <p className="text-muted-foreground text-xs">
                                            {i.customer} · {i.description} · {i.created}
                                        </p>
                                    </div>
                                    <span>{rand(i.total)}</span>
                                    <Badge variant={i.status === 'paid' ? 'success' : i.status === 'open' ? 'warning' : 'neutral'}>
                                        {i.status}
                                        {i.method && ` · ${i.method}`}
                                    </Badge>
                                    {i.proofUrl && (
                                        <a href={i.proofUrl} className="text-xs underline">
                                            Proof
                                        </a>
                                    )}
                                    {i.status === 'open' && (
                                        <>
                                            <Confirm reference={i.reference} />
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(route('platform.admin.billing.void', i.reference), {}, { preserveScroll: true })
                                                }
                                            >
                                                Void
                                            </Button>
                                        </>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                {props.tab === 'settings' && props.settings && <Settings settings={props.settings} note={props.note ?? ''} />}
            </div>
        </AppLayout>
    );
}
