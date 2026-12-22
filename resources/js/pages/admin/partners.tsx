import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Copy } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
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
    checks: {
        licenceCheckedOn: string | null;
        contractSignedOn: string | null;
        contractExpiresOn: string | null;
        testPassedAt: string | null;
        missing: string[];
        statusNote: string | null;
    };
}

/** S18.1 Before a partner takes a role in production: licence on the regulator's register, signed contract, a test transaction. */
function LiveChecks({ p }: { p: Partner }) {
    const form = useForm({
        licence_number: p.licence_number ?? '',
        licence_checked_on: p.checks.licenceCheckedOn ?? '',
        contract_signed_on: p.checks.contractSignedOn ?? '',
        contract_expires_on: p.checks.contractExpiresOn ?? '',
        test_passed: p.checks.testPassedAt !== null,
        status_note: p.checks.statusNote ?? '',
    });

    return (
        <div className="space-y-3 rounded-lg border p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <h3 className="flex-1 font-medium">Before going live</h3>
                <Badge variant={p.checks.missing.length === 0 ? 'success' : 'warning'}>
                    {p.checks.missing.length === 0 ? 'Ready' : `${p.checks.missing.length} to do`}
                </Badge>
            </div>
            {p.checks.statusNote && (
                <p className="rounded-md bg-amber-50 p-2 text-amber-900 dark:bg-amber-950 dark:text-amber-200">{p.checks.statusNote}</p>
            )}
            {p.checks.missing.length > 0 && (
                <ul className="list-disc pl-5">
                    {p.checks.missing.map((m) => (
                        <li key={m}>{m}</li>
                    ))}
                </ul>
            )}
            <div className="grid gap-3 sm:grid-cols-4">
                <label className="space-y-1">
                    <span>Licence number</span>
                    <Input value={form.data.licence_number} onChange={(e) => form.setData('licence_number', e.target.value)} />
                    <InputError message={form.errors.licence_number} />
                </label>
                <label className="space-y-1">
                    <span>Checked on the register on</span>
                    <DateInput value={form.data.licence_checked_on} onValue={(v) => form.setData('licence_checked_on', v)} />
                    <InputError message={form.errors.licence_checked_on} />
                </label>
                <label className="space-y-1">
                    <span>Contract signed on</span>
                    <DateInput value={form.data.contract_signed_on} onValue={(v) => form.setData('contract_signed_on', v)} />
                    <InputError message={form.errors.contract_signed_on} />
                </label>
                <label className="space-y-1">
                    <span>Contract ends on</span>
                    <DateInput value={form.data.contract_expires_on} onValue={(v) => form.setData('contract_expires_on', v)} />
                    <InputError message={form.errors.contract_expires_on} />
                </label>
            </div>
            {p.driver === 'manual' ? (
                <label className="flex min-h-9 items-center gap-2">
                    <Checkbox
                        checked={form.data.test_passed}
                        onCheckedChange={(v) => form.setData('test_passed', v === true)}
                        aria-label="Test transaction completed"
                    />
                    A test transaction was completed in the partner's portal
                </label>
            ) : (
                <p className="text-muted-foreground">
                    {p.checks.testPassedAt
                        ? `Connection test passed on ${p.checks.testPassedAt}.`
                        : 'Use "Test the connection" below; it is recorded when it passes.'}
                </p>
            )}
            <InputError message={form.errors.test_passed} />
            <label className="block space-y-1">
                <span>Status note (what staff found)</span>
                <Textarea value={form.data.status_note} onChange={(e) => form.setData('status_note', e.target.value)} />
            </label>
            <Button
                type="button"
                variant="outline"
                onClick={() => form.put(route('investing.admin.partners.checks', p.id), { preserveScroll: true })}
                disabled={form.processing}
            >
                Save checks
            </Button>
        </div>
    );
}

type PortalUser = { id: number; name: string; email: string };

/** S22.3 The partner's own staff who use the partner portal (two-step login). */
function PortalUsers({ partnerId, users }: { partnerId: number; users: PortalUser[] }) {
    const form = useForm({ email: '' });

    return (
        <div className="space-y-2 rounded-lg border p-3 text-sm">
            <h3 className="font-medium">Partner portal users</h3>
            <p className="text-muted-foreground">
                They see the payments this partner holds and report money received, released or refunded. Staff still verify.
            </p>
            {users.length > 0 && (
                <ul className="divide-y rounded-md border">
                    {users.map((u) => (
                        <li key={u.id} className="flex items-center gap-2 p-2">
                            <span className="flex-1">
                                {u.name} <span className="text-muted-foreground">{u.email}</span>
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    router.delete(route('investing.admin.partners.users.remove', [partnerId, u.id]), { preserveScroll: true })
                                }
                            >
                                Remove
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex flex-wrap items-end gap-2">
                <label className="min-w-56 flex-1 space-y-1">
                    <span>Add by the email of their account</span>
                    <Input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                </label>
                <Button
                    type="button"
                    variant="outline"
                    disabled={!form.data.email || form.processing}
                    onClick={() =>
                        form.post(route('investing.admin.partners.users.add', partnerId), { preserveScroll: true, onSuccess: () => form.reset() })
                    }
                >
                    Add
                </Button>
            </div>
            <InputError message={form.errors.email} />
        </div>
    );
}

function PartnerCard({ p, roles, users }: { p: Partner; roles: Record<string, string>; users: PortalUser[] }) {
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
            <LiveChecks p={p} />
            <PortalUsers partnerId={p.id} users={users} />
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
                <div className="grid items-start gap-3 sm:grid-cols-2">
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
                <InputError message={form.errors.mode} />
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
    portalUsers,
    applications,
}: {
    roles: Record<string, string>;
    drivers: Record<string, string>;
    partners: Partner[];
    assignments: Record<string, number | null>;
    active: Record<string, number | null>;
    portalUsers: Record<number, PortalUser[]>;
    applications: number;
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
                <div className="flex flex-wrap items-center gap-2 rounded-xl border p-3 text-sm">
                    <span className="flex-1">
                        New partners apply at <span className="font-medium">/partners/apply</span>; staff check them before they are added here.
                    </span>
                    <Button asChild variant="outline" size="sm">
                        <Link href="/admin/partner-applications">Applications{applications > 0 ? ` (${applications})` : ''}</Link>
                    </Button>
                </div>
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
                    <PartnerCard key={p.id} p={p} roles={roles} users={portalUsers[p.id] ?? []} />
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
