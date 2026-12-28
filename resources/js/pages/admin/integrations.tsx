import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, CircleAlert, ExternalLink, FlaskConical, Info, KeyRound, Loader2, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Avatar, Chip, IconChip } from '@/components/home/kit';
import { Card } from '@/components/home/panels';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { Tabs } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

interface Field {
    name: string;
    label: string;
    secret: boolean;
    hint: string | null;
    value: string;
}
interface IntegrationCard {
    key: string;
    group: string;
    label: string;
    summary: string;
    initials: string;
    tone: string;
    docs: string;
    enabled: boolean;
    kind: 'setting' | 'payment' | 'escrow';
    missingChecks?: string[];
    mode?: 'sandbox' | 'live';
    fields: Field[];
    status: { text: string; tone: string };
    lastTest: { ok: boolean | null; message: string; at: string } | null;
    testTo: 'email' | 'mobile' | null;
    dns: { domain: string; checks: { label: string; ok: boolean; hint: string }[] } | null;
}
interface TestResult {
    key: string;
    ok: boolean | null;
    message: string;
    ms: number;
}
interface Props {
    cards: IntegrationCard[];
    groups: Record<string, string>;
    builtIn: { label: string; text: string }[];
    history: { key: string; label: string; ok: boolean; message: string; ms: number; at: string }[];
    result: TestResult | null;
}

const GROUP_ICON: Record<string, string> = {
    email: 'msg',
    payments: 'coin',
    escrow: 'shield',
    ai: 'spark',
    messaging: 'msg',
    signin: 'key',
    video: 'calendar',
    checks: 'shield',
};

/** S21.4 Admin → Integrations: connect, switch on and test every outside service, and see their health. */
export default function Integrations({ cards, groups, builtIn, history, result }: Props) {
    const [open, setOpen] = useState<string | null>(null);
    const [testingAll, setTestingAll] = useState(false);
    const current = cards.find((c) => c.key === open) ?? null;
    const on = cards.filter((c) => c.enabled);
    const failing = cards.filter((c) => c.status.tone === 'red');
    const testMode = cards.filter((c) => c.status.text === 'Sandbox' || c.status.text === 'Set on the server');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Platform', href: '/admin' },
                { title: 'Integrations', href: '/admin/integrations' },
            ]}
        >
            <Head title="Integrations" />
            <div className="mx-auto flex w-full max-w-[1400px] flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Integrations</h1>
                        <p className="text-muted-foreground mt-1 max-w-3xl text-sm">
                            Connect each service, switch it on, and send a test before you rely on it. Keys are encrypted and never shown again. Saved
                            settings here take over from the server’s settings file.
                        </p>
                    </div>
                    <Button
                        disabled={testingAll}
                        onClick={() => {
                            setTestingAll(true);
                            router.post('/admin/integrations/test-all', {}, { preserveScroll: true, onFinish: () => setTestingAll(false) });
                        }}
                    >
                        {testingAll ? <Loader2 className="size-4 animate-spin" /> : <FlaskConical className="size-4" />} Test everything switched on
                    </Button>
                </div>

                {result && result.key === 'all' && <ResultBox result={result} />}

                <div className="grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                    <Summary icon="check" tone="green" label="Switched on" value={String(on.length)} sub={`of ${cards.length} integrations`} />
                    <Summary
                        icon="spark"
                        tone="amber"
                        label="Sandbox or server settings"
                        value={String(testMode.length)}
                        sub="Safe for the test server"
                    />
                    <Summary
                        icon="flag"
                        tone="red"
                        label="Needs attention"
                        value={String(failing.length)}
                        sub={failing[0] ? `${failing[0].label}: last test failed` : 'Nothing failing'}
                    />
                    <Summary
                        icon="clock"
                        tone="blue"
                        label="Last test"
                        value={history[0]?.at ?? 'Never'}
                        sub={history[0] ? `${history[0].label}: ${history[0].ok ? 'passed' : 'failed'}` : 'Send a test from any card'}
                    />
                </div>

                {Object.entries(groups).map(([group, label]) => {
                    const list = cards.filter((c) => c.group === group);
                    if (list.length === 0) return null;
                    return (
                        <section key={group} aria-labelledby={`g-${group}`}>
                            <h2 id={`g-${group}`} className="font-display mb-3 flex items-center gap-2 text-base font-semibold">
                                <IconChip name={GROUP_ICON[group] ?? 'bell'} t="green" size="sm" /> {label}
                                {group === 'payments' && (
                                    <span className="text-muted-foreground text-xs font-normal">
                                        memberships, licences and listings (never investment money)
                                    </span>
                                )}
                                {group === 'escrow' && (
                                    <span className="text-muted-foreground text-xs font-normal">
                                        the licensed partner holds the money, never the platform
                                    </span>
                                )}
                            </h2>
                            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                {list.map((c) => (
                                    <button
                                        key={c.key}
                                        type="button"
                                        onClick={() => setOpen(c.key)}
                                        className="bg-card hover:border-primary/50 flex h-full min-w-0 flex-col gap-3 rounded-2xl border p-4 text-left transition hover:shadow-md"
                                    >
                                        <div className="flex items-center gap-3">
                                            <Avatar initials={c.initials} t={c.tone} size={38} />
                                            <div className="min-w-0 flex-1">
                                                <div className="text-sm font-semibold">{c.label}</div>
                                                <div className="text-muted-foreground truncate text-xs">{c.summary}</div>
                                            </div>
                                            <Chip t={c.status.tone}>{c.status.text}</Chip>
                                        </div>
                                        <div className="text-muted-foreground mt-auto flex items-center gap-2 border-t border-dashed pt-2.5 text-xs">
                                            {c.lastTest ? (
                                                <>
                                                    {c.lastTest.ok === false ? (
                                                        <XCircle className="text-destructive size-3.5 shrink-0" />
                                                    ) : (
                                                        <CheckCircle2 className="text-primary size-3.5 shrink-0" />
                                                    )}
                                                    <span className="truncate">
                                                        {c.lastTest.at}: {c.lastTest.message}
                                                    </span>
                                                </>
                                            ) : (
                                                <span>Not tested yet</span>
                                            )}
                                            <span className="text-primary ml-auto shrink-0 font-semibold">{c.enabled ? 'Manage' : 'Set up'}</span>
                                        </div>
                                    </button>
                                ))}
                            </div>
                        </section>
                    );
                })}

                <div className="grid gap-4 lg:grid-cols-[1fr_1.4fr]">
                    <Card title="Built into the platform">
                        <ul className="space-y-3 text-sm">
                            {builtIn.map((b) => (
                                <li key={b.label} className="flex gap-3">
                                    <Info className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                                    <span>
                                        <b>{b.label}:</b> {b.text}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                    <Card title="Health log" subtitle="Every test, newest first">
                        {history.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No tests yet.</p>
                        ) : (
                            <ul className="divide-y text-[13px]">
                                {history.map((h, i) => (
                                    <li key={i} className="flex items-start gap-2.5 py-2">
                                        {h.ok ? (
                                            <CheckCircle2 className="text-primary mt-0.5 size-4 shrink-0" />
                                        ) : (
                                            <XCircle className="text-destructive mt-0.5 size-4 shrink-0" />
                                        )}
                                        <div className="min-w-0 flex-1">
                                            <b>{h.label}</b> <span className="text-muted-foreground">{h.message}</span>
                                        </div>
                                        <span className="text-muted-foreground shrink-0 text-xs">
                                            {h.at}
                                            {h.ms > 0 && ` · ${(h.ms / 1000).toFixed(1)} s`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            </div>

            <Sheet open={current !== null} onOpenChange={(o) => !o && setOpen(null)}>
                <SheetContent
                    side="right"
                    className="w-full gap-0 overflow-y-auto p-0 sm:max-w-lg"
                    closeClassName="top-5 right-4 inline-flex size-9 items-center justify-center rounded-md text-white opacity-90 hover:bg-white/10 [&_svg]:size-5"
                >
                    {current && <Panel card={current} result={result && result.key === current.key ? result : null} />}
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}

function Summary({ icon, tone, label, value, sub }: { icon: string; tone: string; label: string; value: string; sub: string }) {
    return (
        <div className="bg-card flex flex-col gap-1.5 rounded-2xl border p-4">
            <div className="text-muted-foreground flex items-center gap-2 text-xs">
                <IconChip name={icon} t={tone} size="sm" /> {label}
            </div>
            <div className="font-display truncate text-[22px] font-bold">{value}</div>
            <div className="text-muted-foreground truncate text-[11.5px]">{sub}</div>
        </div>
    );
}

function ResultBox({ result }: { result: TestResult }) {
    const ok = result.ok;
    return (
        <div
            className={cn(
                'flex gap-2.5 rounded-xl p-3 text-sm',
                ok === false ? 'tone-red' : ok === null ? 'tone-blue' : 'tone-green',
                'bg-[var(--tone-soft)] text-[var(--tone)]',
            )}
            role="status"
        >
            {ok === false ? (
                <XCircle className="mt-0.5 size-4 shrink-0" />
            ) : ok === null ? (
                <CircleAlert className="mt-0.5 size-4 shrink-0" />
            ) : (
                <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
            )}
            <div>
                <b>{ok === false ? 'Test failed' : ok === null ? 'Saved' : 'Test passed'}</b>
                {result.ms > 0 && ` in ${(result.ms / 1000).toFixed(1)} s`}. {result.message}
            </div>
        </div>
    );
}

function Panel({ card, result }: { card: IntegrationCard; result: TestResult | null }) {
    const [tab, setTab] = useState('setup');
    const { errors } = usePage().props as { errors: Record<string, string> };
    const values = Object.fromEntries(card.fields.map((f) => [f.name, f.value]));
    const setting = useForm({ enabled: card.enabled, values });
    const payment = useForm({ enabled: card.enabled, mode: card.mode ?? 'sandbox', label: card.label, credentials: values });
    const [to, setTo] = useState('');
    const [testing, setTesting] = useState(false);
    useEffect(() => {
        if (result) setTab('test');
    }, [result]);

    const save = () => {
        if (card.kind === 'escrow') {
            payment.put(`/admin/integrations/escrow/${card.key}`, { preserveScroll: true });
        } else if (card.kind === 'payment') {
            payment.put(`/admin/billing/methods/${card.key}`, { preserveScroll: true });
        } else {
            setting.put(`/admin/integrations/${card.key}`, { preserveScroll: true });
        }
    };
    const runTest = () => {
        setTesting(true);
        router.post(`/admin/integrations/${card.key}/test`, { to }, { preserveScroll: true, onFinish: () => setTesting(false) });
    };
    const usesPayment = card.kind === 'payment' || card.kind === 'escrow';
    const form = usesPayment ? payment : setting;
    const enabled = form.data.enabled;
    const fieldValue = (name: string) => (usesPayment ? payment.data.credentials[name] : setting.data.values[name]) ?? '';
    const setField = (name: string, v: string) =>
        usesPayment
            ? payment.setData('credentials', { ...payment.data.credentials, [name]: v })
            : setting.setData('values', { ...setting.data.values, [name]: v });

    const setup = (
        <div className="space-y-4 py-4">
            <label className="flex items-center justify-between gap-3 rounded-xl border p-3">
                <span>
                    <span className="block text-sm font-semibold">
                        {card.kind === 'payment'
                            ? `Offer ${card.label} at checkout`
                            : card.kind === 'escrow'
                              ? `Use ${card.label} for escrow and payouts`
                              : `Use ${card.label} for the platform`}
                    </span>
                    <span className="text-muted-foreground text-xs">
                        {enabled
                            ? 'Switched on'
                            : card.kind === 'escrow'
                              ? 'Off: no new escrow payments or payouts go through it'
                              : 'Off: the server settings stay in charge'}
                    </span>
                </span>
                <button
                    type="button"
                    role="switch"
                    aria-checked={enabled}
                    aria-label={`Switch ${card.label} on or off`}
                    onClick={() => (usesPayment ? payment.setData('enabled', !enabled) : setting.setData('enabled', !enabled))}
                    className={cn('relative h-6 w-11 shrink-0 rounded-full transition', enabled ? 'bg-primary' : 'bg-input')}
                >
                    <span className={cn('absolute top-0.5 size-5 rounded-full bg-white shadow transition', enabled ? 'left-[22px]' : 'left-0.5')} />
                </button>
            </label>
            {usesPayment && (
                <div className="flex items-center justify-between gap-3">
                    <span className="text-sm font-semibold">Mode</span>
                    <div className="inline-flex overflow-hidden rounded-lg border text-xs font-semibold" role="radiogroup" aria-label="Mode">
                        {(['sandbox', 'live'] as const).map((m) => (
                            <button
                                key={m}
                                type="button"
                                role="radio"
                                aria-checked={payment.data.mode === m}
                                onClick={() => payment.setData('mode', m)}
                                className={cn('px-3 py-1.5', payment.data.mode === m ? 'bg-navy text-white' : 'hover:bg-muted')}
                            >
                                {m === 'sandbox' ? 'Sandbox' : 'Live'}
                            </button>
                        ))}
                    </div>
                </div>
            )}
            {card.kind === 'escrow' && (card.missingChecks?.length ?? 0) > 0 && (
                <p className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                    Live mode needs: {card.missingChecks?.join('; ')}. Record these in Admin → Investment partners.
                </p>
            )}
            {card.fields.map((f) => (
                <div key={f.name}>
                    <label htmlFor={`f-${f.name}`} className="mb-1.5 block text-xs font-semibold">
                        {f.label}
                    </label>
                    <div className="relative">
                        {f.secret && <KeyRound className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />}
                        <Input
                            id={`f-${f.name}`}
                            value={fieldValue(f.name)}
                            onChange={(e) => setField(f.name, e.target.value)}
                            onFocus={(e) => f.secret && e.target.value.startsWith('••••') && setField(f.name, '')}
                            placeholder={f.secret && f.value ? 'Saved. Type to replace' : ''}
                            autoComplete="off"
                            className={cn(f.secret && 'pl-9 font-mono')}
                        />
                    </div>
                    {f.hint && <p className="text-muted-foreground mt-1 text-[11.5px]">{f.hint}</p>}
                </div>
            ))}
            {card.fields.length === 0 && <p className="text-muted-foreground text-sm">No keys needed.</p>}
            <InputError
                message={
                    errors.values ??
                    errors.method ??
                    Object.entries(errors).find(([k]) => k.startsWith('values.') || k.startsWith('credentials.'))?.[1]
                }
            />
            <div className="flex flex-wrap gap-2">
                <Button onClick={save} disabled={form.processing} className="flex-1">
                    {form.processing && <Loader2 className="size-4 animate-spin" />} Save
                </Button>
                <Button variant="outline" onClick={() => setTab('test')}>
                    Send a test
                </Button>
            </div>
            {card.docs && (
                <a
                    href={card.docs}
                    target="_blank"
                    rel="noreferrer"
                    className="text-primary inline-flex items-center gap-1 text-xs font-semibold hover:underline"
                >
                    Where to find these keys <ExternalLink className="size-3" />
                </a>
            )}
        </div>
    );

    const test = (
        <div className="space-y-4 py-4">
            <p className="text-muted-foreground text-sm">
                {card.testTo === 'email'
                    ? 'Sends one real email with the saved settings. Leave the address empty to send it to yourself.'
                    : card.testTo === 'mobile'
                      ? 'Sends the WhatsApp "hello_world" template to a number. Leave it empty to use your own mobile number.'
                      : 'Calls the service with the saved keys and reports what it says. Nothing on the platform changes.'}
            </p>
            {card.testTo && (
                <div>
                    <label htmlFor="test-to" className="mb-1.5 block text-xs font-semibold">
                        {card.testTo === 'email' ? 'Send to' : 'Mobile number'}
                    </label>
                    <Input
                        id="test-to"
                        value={to}
                        onChange={(e) => setTo(e.target.value)}
                        placeholder={card.testTo === 'email' ? 'you@example.co.za' : '082 123 4567'}
                    />
                </div>
            )}
            <Button onClick={runTest} disabled={testing} className="w-full">
                {testing ? <Loader2 className="size-4 animate-spin" /> : <FlaskConical className="size-4" />} Run test
            </Button>
            {result && <ResultBox result={result} />}
            {!result && card.lastTest && (
                <p className="text-muted-foreground text-xs">
                    Last test {card.lastTest.at}: {card.lastTest.message}
                </p>
            )}
        </div>
    );

    const domain = card.dns ? (
        <div className="space-y-3 py-4">
            <p className="text-muted-foreground text-sm">
                Email from <b>{card.dns.domain}</b> lands in the inbox, not spam, when these records exist. Add any missing record in Cloudflare →
                DNS.
            </p>
            <ul className="divide-y rounded-xl border">
                {card.dns.checks.map((c) => (
                    <li key={c.label} className="flex gap-2.5 p-3 text-sm">
                        {c.ok ? (
                            <CheckCircle2 className="text-primary mt-0.5 size-4 shrink-0" />
                        ) : (
                            <CircleAlert className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-300" />
                        )}
                        <div className="min-w-0">
                            <b>{c.label}</b>
                            <div className="text-muted-foreground font-mono text-[11.5px] break-all">{c.hint}</div>
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    ) : null;

    return (
        <>
            <div className="bg-navy p-5 pr-12 text-white">
                <div className="flex items-center gap-3">
                    <Avatar initials={card.initials} t={card.tone} size={42} />
                    <div className="min-w-0 flex-1">
                        <SheetTitle className="font-display text-lg font-bold text-white">{card.label}</SheetTitle>
                        <SheetDescription className="text-xs text-white/70">{card.summary}</SheetDescription>
                    </div>
                    <Chip t={card.status.tone}>{card.status.text}</Chip>
                </div>
            </div>
            <div className="px-5">
                <Tabs
                    label={`${card.label} settings`}
                    value={tab}
                    onChange={setTab}
                    items={[
                        { value: 'setup', label: 'Set up', content: setup },
                        { value: 'test', label: 'Test', content: test },
                        ...(domain ? [{ value: 'domain', label: 'Domain', content: domain }] : []),
                    ]}
                />
            </div>
        </>
    );
}
