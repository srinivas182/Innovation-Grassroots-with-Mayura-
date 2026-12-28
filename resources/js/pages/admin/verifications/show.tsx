import { ToBeShown, type ToBeShownItem } from '@/components/mentorship/to-be-shown';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, ChevronDown, Circle, ExternalLink, FileText, MessageSquare } from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

type Doc = { id: number; name: string; kind: string; type: string; url: string };
type Evidence = { text?: string; doc?: Doc; link?: { label: string; url: string } };

interface Props {
    check: {
        id: number;
        status: string;
        statusLabel: string;
        role: string;
        sent: string | null;
        note: string | null;
        screening: {
            enabled: boolean;
            provider: string;
            automatic: boolean;
            status: string | null;
            statusLabel: string | null;
            idNumber: string | null;
            orderedAt: string | null;
            paymentUrl: string | null;
            nextDue: string | null;
            hold: boolean;
            accepted: boolean;
            fromProvider: boolean;
        };
        criminal: {
            result: string | null;
            reference: string | null;
            note: string | null;
            checkedAt: string | null;
            consentAt: string | null;
            evidence?: { name: string; url: string } | null;
            provider?: string;
        };
    };
    person: {
        name: string;
        email: string;
        mobile: string | null;
        age: number | null;
        roles: string[];
        organisation: string | null;
        campus?: string | null;
        address: string;
    };
    steps: {
        key: string;
        label: string;
        who: string;
        passed: boolean;
        hint: string;
        evidence: Evidence[];
        remarks: { id: number; body: string; by: string; at: string | null }[];
    }[];
    canApprove: boolean;
    documents: { id: number; name: string; kind: string; type: string; url: string }[];
    mentor: {
        id: number;
        toBeShown: ToBeShownItem[];
        motivation: string;
        experience: string;
        years: number;
        linkedin: string | null;
        references: {
            id: number;
            name: string;
            relationship: string;
            mobile: string;
            email: string | null;
            checked: boolean;
            checkedAt: string | null;
            checkedBy: string | null;
        }[];
    } | null;
    criminalOptions: Record<string, string>;
}

/** S26 Part B One member's verification: details, every document, references, the criminal record check and the decision. */
export default function VerificationShow({ check, person, steps, canApprove, documents, mentor, criminalOptions }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const criminal = useForm<{ result: string; reference: string; note: string; evidence: File | null }>({
        result: check.criminal.result ?? '',
        reference: check.criminal.reference ?? '',
        note: check.criminal.note ?? '',
        evidence: null,
    });
    const decision = useForm({ decision: '', note: '' });
    const decided = check.status === 'approved';
    // QA 23 Dec: the criminal record result is recorded inside its step, next to the remarks.
    // S52 Automatic checks (HURU), when switched on: HQ's buttons, beside the manual form below.
    const [screenNote, setScreenNote] = useState('');
    const screen = (action: string, note?: string) =>
        router.post(`/admin/verifications/${check.id}/screening`, { action, note: note ?? null }, { preserveScroll: true });
    const sc = check.screening;
    const screeningPanel = sc.enabled && (
        <div className="space-y-3 rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm dark:border-sky-800 dark:bg-sky-950/40">
            <p className="font-medium">Automatic check (HURU){sc.automatic ? ' · orders by itself' : ''}</p>
            {!check.criminal.consentAt ? (
                <p className="text-muted-foreground">Waiting for the person to give permission.</p>
            ) : !sc.idNumber ? (
                <p className="text-muted-foreground">
                    No South African ID number on file. Arrange the check with the person and record it by hand below.
                </p>
            ) : (
                <>
                    <p className="text-muted-foreground">
                        ID {sc.idNumber} · {sc.statusLabel ?? 'Not looked up yet'}
                        {sc.orderedAt ? ` · requested ${sc.orderedAt}` : ''}
                        {sc.nextDue ? ` · next yearly check ${sc.nextDue}` : ''}
                    </p>
                    {sc.paymentUrl && (
                        <a
                            href={sc.paymentUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex min-h-10 items-center font-medium underline"
                        >
                            Pay for this check at HURU
                        </a>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {(sc.status === null || sc.status === 'awaiting_capture' || sc.status === 'failed') && (
                            <Button size="sm" variant="outline" className="min-h-10" onClick={() => screen('lookup')}>
                                Check fingerprints are on file
                            </Button>
                        )}
                        {(sc.status === 'ready' || sc.status === 'failed' || sc.status === 'done') && (
                            <Button size="sm" className="min-h-10" onClick={() => screen('order')}>
                                {sc.status === 'done' ? 'Run the check again' : 'Run criminal check'}
                            </Button>
                        )}
                        {sc.status === 'ordered' && (
                            <Button size="sm" variant="outline" className="min-h-10" onClick={() => screen('fetch')}>
                                Fetch the result
                            </Button>
                        )}
                    </div>
                </>
            )}
            {check.criminal.result === 'record' && !sc.accepted && (
                <div className="space-y-2 rounded-md border border-amber-300 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-950/40">
                    <p className="font-medium">
                        A record was found{sc.hold ? '. They cannot take new teams until you decide.' : '.'} Read the report, give the person a chance
                        to explain, then decide.
                    </p>
                    <label htmlFor="screen-note" className="text-xs font-medium">
                        Reason (the person and the audit log see it)
                    </label>
                    <textarea
                        id="screen-note"
                        value={screenNote}
                        onChange={(e) => setScreenNote(e.target.value)}
                        rows={2}
                        className="border-input bg-background w-full rounded-md border p-2 text-sm"
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            className="min-h-10"
                            disabled={screenNote.trim() === ''}
                            onClick={() => screen('accept', screenNote)}
                        >
                            It does not stand in the way
                        </Button>
                        <Button
                            size="sm"
                            variant="destructive"
                            className="min-h-10"
                            disabled={screenNote.trim() === ''}
                            onClick={() => screen('revoke', screenNote)}
                        >
                            {decided ? 'End their verification' : 'Reject the application'}
                        </Button>
                    </div>
                </div>
            )}
            <p className="text-muted-foreground text-xs">
                You can still record a result by hand below, for example for someone without a South African ID.
            </p>
        </div>
    );
    const criminalForm = (
        <div className="bg-background space-y-3 rounded-lg border p-3">
            {screeningPanel}
            <p className="text-muted-foreground text-sm">
                {check.criminal.consentAt ? `Permission given ${check.criminal.consentAt}.` : 'The person has not given permission yet.'}{' '}
                {check.criminal.checkedAt ? `Result recorded ${check.criminal.checkedAt}.` : 'Approval is blocked until a result is recorded.'}
            </p>
            <form
                className="grid items-start gap-3 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    criminal.post(`/admin/verifications/${check.id}/criminal`, { preserveScroll: true, forceFormData: true });
                }}
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="result">Result</Label>
                    <select
                        id="result"
                        className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                        value={criminal.data.result}
                        disabled={decided || !check.criminal.consentAt}
                        onChange={(e) => criminal.setData('result', e.target.value)}
                    >
                        <option value="">Choose</option>
                        {Object.entries(criminalOptions).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                    <InputError message={criminal.errors.result} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="reference">SAPS or screening reference</Label>
                    <Input
                        id="reference"
                        value={criminal.data.reference}
                        disabled={decided || !check.criminal.consentAt}
                        onChange={(e) => criminal.setData('reference', e.target.value)}
                    />
                    <InputError message={criminal.errors.reference} />
                </div>
                <div className="grid gap-1.5 sm:col-span-2">
                    <Label htmlFor="cnote">Note (required if a record was found)</Label>
                    <Input id="cnote" value={criminal.data.note} disabled={decided} onChange={(e) => criminal.setData('note', e.target.value)} />
                    <InputError message={criminal.errors.note} />
                </div>
                <div className="grid gap-1.5 sm:col-span-2">
                    <Label htmlFor="cevidence">Evidence: provider report or clearance certificate (PDF or photo)</Label>
                    <Input
                        id="cevidence"
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        disabled={decided}
                        onChange={(e) => criminal.setData('evidence', e.target.files?.[0] ?? null)}
                    />
                    <InputError message={criminal.errors.evidence} />
                    {check.criminal.evidence && (
                        <a
                            className="text-sm font-medium text-[#0b5f46] underline dark:text-emerald-200"
                            href={check.criminal.evidence.url}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Open the evidence on file: {check.criminal.evidence.name}
                        </a>
                    )}
                    {check.criminal.provider && <p className="text-muted-foreground text-xs">Checks are done by: {check.criminal.provider}</p>}
                </div>
                <Button
                    type="submit"
                    variant="outline"
                    className="sm:col-span-2"
                    disabled={decided || !check.criminal.consentAt || criminal.processing}
                >
                    Save result
                </Button>
            </form>
        </div>
    );
    const decide = (d: 'approve' | 'reject' | 'more_info') => {
        decision.transform((data) => ({ ...data, decision: d }));
        decision.post(`/admin/verifications/${check.id}/decision`, { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Verifications', href: '/admin/verifications' },
                { title: person.name, href: '#' },
            ]}
        >
            <Head title={`Verify ${person.name}`} />
            <div className="mx-auto max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={check.role}
                    title={person.name}
                    description={check.sent ? `Sent ${check.sent}` : 'Not sent yet: the person is still on their steps.'}
                    actions={<Badge variant={decided ? 'success' : 'info'}>{check.statusLabel}</Badge>}
                />

                <dl className="bg-card grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2">
                    {[
                        ['Email', person.email],
                        ['Mobile', person.mobile],
                        ['Age', person.age !== null ? `${person.age} years` : null],
                        ['Roles', person.roles.join(', ')],
                        ['Organisation', person.organisation],
                        ['Campus', person.campus ?? null],
                        ['Address', person.address],
                    ].map(([k, v]) => (
                        <div key={k}>
                            <dt className="text-muted-foreground text-xs">{k}</dt>
                            <dd className="font-medium break-words">{v || '—'}</dd>
                        </div>
                    ))}
                </dl>

                <section aria-labelledby="steps-h" className="space-y-2">
                    <h2 id="steps-h" className="font-semibold">
                        Steps
                    </h2>
                    <p className="text-muted-foreground text-xs">
                        Open a step to see what it rests on and to add a remark. Remarks are for staff only.
                    </p>
                    <ul className="divide-y rounded-xl border">
                        {steps.map((s) => (
                            <StepRow
                                key={s.key}
                                checkId={check.id}
                                step={s}
                                references={s.key === 'references' ? (mentor?.references ?? []) : []}
                                decided={decided}
                                extra={s.key === 'criminal' ? criminalForm : null}
                            />
                        ))}
                    </ul>
                </section>

                <section aria-labelledby="docs-h" className="space-y-2">
                    <h2 id="docs-h" className="font-semibold">
                        Documents
                    </h2>
                    {documents.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Nothing uploaded yet.</p>
                    ) : (
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {documents.map((d) => (
                                <li key={d.id} className="overflow-hidden rounded-xl border">
                                    {d.type.startsWith('image/') ? (
                                        <img src={d.url} alt={`${d.kind}: ${d.name}`} className="bg-muted h-48 w-full object-contain" />
                                    ) : (
                                        <div className="bg-muted flex h-24 items-center justify-center">
                                            <FileText className="text-muted-foreground size-8" aria-hidden />
                                        </div>
                                    )}
                                    <a href={d.url} target="_blank" rel="noreferrer" className="flex items-center gap-2 p-3 text-sm hover:underline">
                                        <span className="flex-1 truncate">
                                            <span className="text-muted-foreground">{d.kind} · </span>
                                            {d.name}
                                        </span>
                                        <ExternalLink className="size-4" aria-hidden />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {mentor && (
                    <section aria-labelledby="mentor-h" className="space-y-3">
                        <h2 id="mentor-h" className="font-semibold">
                            Mentor application
                        </h2>
                        {check.status === 'approved' && <ToBeShown items={mentor.toBeShown} staff />}
                        <div className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <p>
                                <strong>{mentor.years} years</strong> of experience
                                {mentor.linkedin && (
                                    <>
                                        {' · '}
                                        <a href={mentor.linkedin} target="_blank" rel="noreferrer" className="text-primary underline">
                                            LinkedIn
                                        </a>
                                    </>
                                )}
                            </p>
                            <p className="whitespace-pre-line">{mentor.experience}</p>
                            <p className="text-muted-foreground whitespace-pre-line">{mentor.motivation}</p>
                        </div>
                        <p className="text-muted-foreground text-xs">Mark the references as called under Steps, in “References called”.</p>
                    </section>
                )}

                {!decided && (
                    <section aria-labelledby="decide-h" className="space-y-3 rounded-xl border p-4">
                        <h2 id="decide-h" className="font-semibold">
                            Decision
                        </h2>
                        <div className="grid gap-1.5">
                            <Label htmlFor="dnote">Note to the person (needed unless you approve)</Label>
                            <Input id="dnote" value={decision.data.note} onChange={(e) => decision.setData('note', e.target.value)} />
                            <InputError message={decision.errors.note ?? errors.decision} />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button disabled={!canApprove || decision.processing} onClick={() => decide('approve')}>
                                Approve and verify
                            </Button>
                            <Button variant="outline" disabled={decision.processing} onClick={() => decide('more_info')}>
                                Ask for more
                            </Button>
                            <Button variant="outline" disabled={decision.processing} onClick={() => decide('reject')}>
                                Reject
                            </Button>
                        </div>
                        {!canApprove && <p className="text-muted-foreground text-xs">Approve opens once every step above is done.</p>}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}

/** S28 One step: open it to see the ID photo, the date the code of conduct was accepted and so on, and to add staff remarks. */
function StepRow({
    checkId,
    step,
    references,
    decided,
    extra = null,
}: {
    checkId: number;
    step: Props['steps'][number];
    references: NonNullable<Props['mentor']>['references'];
    decided: boolean;
    extra?: ReactNode;
}) {
    const [open, setOpen] = useState((references.length > 0 || extra !== null) && !step.passed);
    const remark = useForm({ step: step.key, body: '' });
    return (
        <li className="text-sm">
            <button
                type="button"
                aria-expanded={open}
                onClick={() => setOpen((o) => !o)}
                className="hover:bg-muted/50 flex w-full items-start gap-3 p-3 text-left"
            >
                {step.passed ? (
                    <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-300" aria-label="Done" />
                ) : (
                    <Circle className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-label="Not done" />
                )}
                <span className="flex-1">{step.label}</span>
                {step.remarks.length > 0 && (
                    <span className="text-muted-foreground flex items-center gap-1 text-xs">
                        <MessageSquare className="size-3.5" aria-hidden />
                        {step.remarks.length}
                    </span>
                )}
                <span className="text-muted-foreground text-xs">{step.who === 'HQ' ? 'Staff' : 'Applicant'}</span>
                <ChevronDown className={cn('text-muted-foreground size-4 shrink-0 transition-transform', open && 'rotate-180')} aria-hidden />
            </button>
            {open && (
                <div className="bg-muted/30 space-y-3 border-t px-3 py-3 sm:pl-10">
                    {/* QA 23 Dec: references are marked as called right here, in their step. */}
                    {references.length > 0 && (
                        <ul className="bg-background divide-y rounded-lg border">
                            {references.map((r) => (
                                <ReferenceRow key={r.id} checkId={checkId} r={r} decided={decided} />
                            ))}
                        </ul>
                    )}
                    {extra}
                    {references.length === 0 && extra === null && step.evidence.length > 0 && (
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {step.evidence.map((e, i) => (
                                <li key={i} className={e.doc ? undefined : 'sm:col-span-2'}>
                                    {e.text && <p>{e.text}</p>}
                                    {e.link && (
                                        <a
                                            href={e.link.url}
                                            target={e.link.url.startsWith('#') ? undefined : '_blank'}
                                            rel="noreferrer"
                                            className="text-primary underline"
                                        >
                                            {e.link.label}
                                        </a>
                                    )}
                                    {e.doc && (
                                        <a
                                            href={e.doc.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="bg-background block overflow-hidden rounded-lg border"
                                        >
                                            {e.doc.type.startsWith('image/') ? (
                                                <img
                                                    src={e.doc.url}
                                                    alt={`${e.doc.kind}: ${e.doc.name}`}
                                                    className="bg-muted h-56 w-full object-contain"
                                                />
                                            ) : (
                                                <span className="bg-muted flex h-20 items-center justify-center">
                                                    <FileText className="text-muted-foreground size-7" aria-hidden />
                                                </span>
                                            )}
                                            <span className="flex items-center gap-2 p-2 text-xs">
                                                <span className="flex-1 truncate">{e.doc.name}</span>
                                                <ExternalLink className="size-3.5" aria-hidden />
                                            </span>
                                        </a>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {step.remarks.length > 0 && (
                        <ul className="space-y-2">
                            {step.remarks.map((r) => (
                                <li key={r.id} className="bg-background rounded-md border p-2">
                                    <p className="whitespace-pre-line">{r.body}</p>
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        {r.by}
                                        {r.at ? `, ${r.at}` : ''}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                    <form
                        className="flex flex-col gap-2 sm:flex-row sm:items-start"
                        onSubmit={(e) => {
                            e.preventDefault();
                            remark.post(`/admin/verifications/${checkId}/remarks`, { preserveScroll: true, onSuccess: () => remark.reset('body') });
                        }}
                    >
                        <div className="flex-1">
                            <Input
                                aria-label={`Remark on ${step.label}`}
                                placeholder="Add a remark, e.g. ID photo is blurred"
                                value={remark.data.body}
                                onChange={(e) => remark.setData('body', e.target.value)}
                            />
                            <InputError message={remark.errors.body} />
                        </div>
                        <Button type="submit" variant="outline" disabled={remark.processing || !remark.data.body.trim()}>
                            Add remark
                        </Button>
                    </form>
                </div>
            )}
        </li>
    );
}

/**
 * S30 One reference: a clear "Mark as called" button (the whole row, not a small box), the result straight away, and any
 * error said on the row, so a tick can never fail silently.
 */
function ReferenceRow({
    checkId,
    r,
    decided,
}: {
    checkId: number;
    r: {
        id: number;
        name: string;
        relationship: string;
        mobile: string;
        email: string | null;
        checked: boolean;
        checkedAt: string | null;
        checkedBy: string | null;
    };
    decided: boolean;
}) {
    const [checked, setChecked] = useState(r.checked);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    useEffect(() => setChecked(r.checked), [r.checked]);
    const toggle = () => {
        const next = !checked;
        setChecked(next);
        setBusy(true);
        setError(null);
        // QA 23 Dec: plain POST on the verification page's own route; the page is reloaded from the server afterwards, so
        // the tick only stays if it was really saved.
        router.post(
            `/admin/verifications/${checkId}/references/${r.id}`,
            { checked: next },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const saved = (page.props as unknown as Props).mentor?.references.find((x) => x.id === r.id)?.checked;
                    if (saved !== next) {
                        setChecked(!next);
                        setError('It did not save. Reload the page and try again, or tell the developers.');
                    }
                },
                onError: (errors) => {
                    setChecked(!next);
                    setError(Object.values(errors)[0] ?? 'Could not save. Try again.');
                },
                onFinish: () => setBusy(false),
            },
        );
        // A response that is not a normal page (server error) never leaves the button stuck.
        window.setTimeout(() => setBusy(false), 15000);
    };
    return (
        <li className="flex flex-wrap items-center gap-3 p-3 text-sm">
            {checked ? (
                <CheckCircle2 className="size-5 shrink-0 text-emerald-600 dark:text-emerald-300" aria-hidden />
            ) : (
                <Circle className="text-muted-foreground size-5 shrink-0" aria-hidden />
            )}
            <span className="min-w-0 flex-1">
                <span className="font-medium">{r.name}</span> · {r.relationship}
                <span className="text-muted-foreground block text-xs">
                    <a href={`tel:${r.mobile}`} className="underline">
                        {r.mobile}
                    </a>
                    {r.email ? ` · ${r.email}` : ''}
                    {checked && r.checkedAt ? ` · called ${r.checkedAt}${r.checkedBy ? ` by ${r.checkedBy}` : ''}` : ''}
                </span>
                {error && <span className="block text-xs text-red-600 dark:text-red-300">{error}</span>}
            </span>
            <Button size="sm" variant={checked ? 'outline' : 'default'} disabled={decided || busy} onClick={toggle} aria-pressed={checked}>
                {checked ? 'Called ✓ (undo)' : 'Mark as called'}
            </Button>
        </li>
    );
}
