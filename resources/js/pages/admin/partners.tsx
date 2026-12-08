import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Copy } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';

type Field = { name: string; label: string; secret: boolean; value: string };
interface Partner {
    id: number;
    key: string;
    name: string;
    driver: string;
    roles: string[];
    enabled: boolean;
    mode: string;
    fee_percent: string | null;
    fee_minimum: number | null;
    fee_note: string | null;
    regulator: string | null;
    licence_number: string | null;
    website: string | null;
    contact_email: string | null;
    payment_instructions: string | null;
    notes: string | null;
    configured: boolean;
    fields: Field[];
    callbackUrl: string | null;
}

function PartnerCard({ p, roles }: { p: Partner; roles: Record<string, string> }) {
    const form = useForm({
        name: p.name,
        roles: p.roles,
        enabled: p.enabled,
        mode: p.mode,
        fee_percent: p.fee_percent ?? '',
        fee_minimum: p.fee_minimum === null ? '' : String(p.fee_minimum),
        fee_note: p.fee_note ?? '',
        regulator: p.regulator ?? '',
        licence_number: p.licence_number ?? '',
        website: p.website ?? '',
        contact_email: p.contact_email ?? '',
        payment_instructions: p.payment_instructions ?? '',
        notes: p.notes ?? '',
        credentials: Object.fromEntries(p.fields.map((f) => [f.name, f.value])) as Record<string, string>,
    });
    const text = (name: keyof typeof form.data, label: string, type = 'text') => (
        <div className="grid gap-1.5">
            <Label htmlFor={`${p.key}-${name}`}>{label}</Label>
            <Input
                id={`${p.key}-${name}`}
                type={type}
                value={form.data[name] as string}
                onChange={(e) => form.setData(name, e.target.value as never)}
            />
        </div>
    );

    return (
        <form
            className="bg-card space-y-4 rounded-xl border p-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(route('investing.admin.partners.update', p.id), { preserveScroll: true });
            }}
        >
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="flex-1 text-lg font-semibold">{p.name}</h2>
                <Badge variant={p.enabled ? 'success' : 'neutral'}>{p.enabled ? 'On' : 'Off'}</Badge>
                <Badge variant="info">{p.driver === 'tradesafe' ? 'API' : 'Manual'}</Badge>
                {p.driver !== 'manual' && <Badge variant={p.mode === 'live' ? 'info' : 'warning'}>{p.mode === 'live' ? 'Live' : 'Sandbox'}</Badge>}
                {!p.configured && <Badge variant="neutral">Not configured</Badge>}
            </div>
            {p.notes && <p className="text-muted-foreground text-sm">{p.notes}</p>}
            <fieldset className="space-y-1">
                <legend className="text-sm font-medium">Roles this partner can take</legend>
                {Object.entries(roles).map(([key, label]) => (
                    <label key={key} className="flex min-h-9 items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.roles.includes(key)}
                            onCheckedChange={(v) =>
                                form.setData('roles', v === true ? [...form.data.roles, key] : form.data.roles.filter((r) => r !== key))
                            }
                            aria-label={label}
                        />
                        {label}
                    </label>
                ))}
            </fieldset>
            <div className="grid gap-3 sm:grid-cols-2">
                {text('name', 'Name')}
                {text('regulator', 'Regulator and licence type')}
                {text('licence_number', 'Licence or FSP number')}
                {text('contact_email', 'Contact email', 'email')}
                {text('website', 'Website', 'url')}
                {text('fee_percent', 'Fee (% of the amount)')}
                {text('fee_minimum', 'Minimum fee (rand)')}
                {text('fee_note', 'Who pays the fee, and anything else about it')}
            </div>
            {p.fields.length > 0 && (
                <div className="grid gap-3 sm:grid-cols-2">
                    {p.fields.map((f) => (
                        <div key={f.name} className="grid gap-1.5">
                            <Label htmlFor={`${p.key}-${f.name}`}>{f.label}</Label>
                            <Input
                                id={`${p.key}-${f.name}`}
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
            {p.driver === 'manual' && (
                <div className="grid gap-1.5">
                    <Label htmlFor={`${p.key}-instructions`}>Payment instructions investors follow (manual escrow)</Label>
                    <Textarea
                        id={`${p.key}-instructions`}
                        value={form.data.payment_instructions}
                        onChange={(e) => form.setData('payment_instructions', e.target.value)}
                        placeholder="The partner's trust account details. Investors add the reference we give them."
                    />
                </div>
            )}
            {p.callbackUrl && (
                <p className="text-muted-foreground flex flex-wrap items-center gap-1 text-xs">
                    Callback URL to register with TradeSafe:
                    <code className="bg-muted rounded px-1 break-all">{p.callbackUrl}</code>
                    <button type="button" aria-label="Copy callback URL" onClick={() => navigator.clipboard?.writeText(p.callbackUrl ?? '')}>
                        <Copy className="size-3.5" />
                    </button>
                </p>
            )}
            <div className="flex flex-wrap items-center gap-3">
                <label className="flex min-h-11 items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.enabled}
                        onCheckedChange={(v) => form.setData('enabled', v === true)}
                        aria-label={`Switch ${p.name} on`}
                    />
                    Switched on
                </label>
                {p.driver !== 'manual' && (
                    <select aria-label="Mode" className={selectClass} value={form.data.mode} onChange={(e) => form.setData('mode', e.target.value)}>
                        <option value="sandbox">Sandbox (testing)</option>
                        <option value="live">Live</option>
                    </select>
                )}
                <Button type="submit" disabled={form.processing}>
                    Save
                </Button>
                {p.driver !== 'manual' && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => router.post(route('investing.admin.partners.test', p.id), {}, { preserveScroll: true })}
                    >
                        Test the connection
                    </Button>
                )}
            </div>
        </form>
    );
}

/** S12.1 Licensed partners: configure each, then choose the active partner for each role. */
export default function AdminPartners({
    roles,
    partners,
    assignments,
    active,
}: {
    roles: Record<string, string>;
    drivers: Record<string, string>;
    partners: Partner[];
    assignments: Record<string, number | null>;
    active: Record<string, number | null>;
}) {
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const add = useForm({ name: '', roles: [] as string[] });

    return (
        <AppLayout breadcrumbs={[{ title: 'Investment partners', href: '/admin/partners' }]}>
            <Head title="Investment partners" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Phase 2"
                    title="Investment partners"
                    description="Licensed partners hold and move investors' money; the platform never does. Switch on the partners the client signs with, then choose one for each role."
                />
                {flash?.status?.includes(' ') && <p className="rounded-lg border p-3 text-sm">{flash.status}</p>}
                <InputError message={errors.partner ?? errors.assign} />
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Active partner for each role</h2>
                    <ul className="divide-y rounded-xl border text-sm">
                        {Object.entries(roles).map(([role, label]) => {
                            const options = partners.filter((p) => p.enabled && p.roles.includes(role));
                            return (
                                <li key={role} className="flex flex-wrap items-center gap-2 p-3">
                                    <span className="flex-1">{label}</span>
                                    {active[role] ? <Badge variant="success">Active</Badge> : <Badge variant="neutral">Off</Badge>}
                                    <select
                                        aria-label={`Partner for: ${label}`}
                                        className={selectClass}
                                        value={assignments[role] ?? ''}
                                        onChange={(e) =>
                                            router.put(
                                                route('investing.admin.partners.assign'),
                                                { role, partner_id: e.target.value === '' ? null : Number(e.target.value) },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <option value="">None</option>
                                        {options.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name}
                                            </option>
                                        ))}
                                    </select>
                                </li>
                            );
                        })}
                    </ul>
                    <p className="text-muted-foreground text-xs">Only partners that are switched on and offer the role appear in its list.</p>
                </section>
                {partners.map((p) => (
                    <PartnerCard key={p.id} p={p} roles={roles} />
                ))}
                <form
                    className="space-y-3 rounded-xl border border-dashed p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        add.post(route('investing.admin.partners.store'), { preserveScroll: true, onSuccess: () => add.reset() });
                    }}
                >
                    <h2 className="text-lg font-semibold">Add another partner</h2>
                    <div className="grid gap-1.5">
                        <Label htmlFor="new-partner">Name</Label>
                        <Input id="new-partner" value={add.data.name} onChange={(e) => add.setData('name', e.target.value)} />
                        <InputError message={add.errors.name} />
                    </div>
                    <fieldset className="space-y-1">
                        <legend className="text-sm font-medium">Roles</legend>
                        {Object.entries(roles).map(([key, label]) => (
                            <label key={key} className="flex min-h-9 items-center gap-2 text-sm">
                                <Checkbox
                                    checked={add.data.roles.includes(key)}
                                    onCheckedChange={(v) =>
                                        add.setData('roles', v === true ? [...add.data.roles, key] : add.data.roles.filter((r) => r !== key))
                                    }
                                    aria-label={`New partner: ${label}`}
                                />
                                {label}
                            </label>
                        ))}
                        <InputError message={add.errors.roles} />
                    </fieldset>
                    <Button type="submit" disabled={add.processing}>
                        Add as a manual partner
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
