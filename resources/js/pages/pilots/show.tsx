import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, Clock, FileSignature } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { PilotResultCard, type PilotResult } from '@/components/ventures/listing-card';
import AppLayout from '@/layouts/app-layout';

interface Milestone {
    id: number;
    title: string;
    dueOn: string | null;
    payment: number | null;
    evidence: string | null;
    file: { name: string; url: string } | null;
    submittedOn: string | null;
    signedOff: boolean;
    signedOffBy: string | null;
    signedOffOn: string | null;
    note: string | null;
}

interface Props {
    pilot: {
        id: number;
        title: string;
        name: string;
        status: string;
        statusLabel: string;
        organisation: string;
        proposal: string | null;
        fromChallenge: boolean;
        brief: { slug: string; success: string; durationWeeks: number } | null;
        startedOn: string | null;
        completedOn: string | null;
        result: PilotResult | null;
        needsVenture: boolean;
        agreement: { required: boolean; id: number | null; status: string; signed: number; parties: number };
    };
    milestones: Milestone[];
    isAdmin: boolean;
    isParticipant: boolean;
    ventures: { id: number; name: string }[];
    outcomes: Record<string, string>;
}

const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

function Evidence({ pilotId, milestone }: { pilotId: number; milestone: Milestone }) {
    const form = useForm<{ evidence: string; file: File | null }>({ evidence: milestone.evidence ?? '', file: null });

    return (
        <div className="space-y-2">
            <Textarea
                rows={3}
                placeholder="What did you deliver? Numbers, dates, who was involved."
                value={form.data.evidence}
                onChange={(e) => form.setData('evidence', e.target.value)}
                aria-label={`Evidence for ${milestone.title}`}
            />
            <InputError message={form.errors.evidence} />
            <input type="file" className="text-sm" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} aria-label="Attach a file" />
            <InputError message={form.errors.file} />
            <Button
                size="sm"
                disabled={form.processing}
                onClick={() =>
                    form.post(route('ecosystem.pilots.milestones.evidence', [pilotId, milestone.id]), { forceFormData: true, preserveScroll: true })
                }
            >
                {milestone.submittedOn ? 'Update evidence' : 'Submit evidence'}
            </Button>
        </div>
    );
}

function Results({ pilotId, outcomes }: { pilotId: number; outcomes: Record<string, string> }) {
    const form = useForm<{ outcome: string; summary: string; measures: { label: string; value: string }[]; rating: number; comment: string }>({
        outcome: '',
        summary: '',
        measures: [{ label: '', value: '' }],
        rating: 4,
        comment: '',
    });
    const setMeasure = (i: number, key: 'label' | 'value', value: string) =>
        form.setData(
            'measures',
            form.data.measures.map((m, j) => (j === i ? { ...m, [key]: value } : m)),
        );

    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <h2 className="font-semibold">Record the result</h2>
            <p className="text-muted-foreground">The result shows on the venture&apos;s listing, where investors see it.</p>
            <label className="block space-y-1">
                <span>Outcome</span>
                <select className={selectClass} value={form.data.outcome} onChange={(e) => form.setData('outcome', e.target.value)}>
                    <option value="">Choose</option>
                    {Object.entries(outcomes).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
                <InputError message={form.errors.outcome} />
            </label>
            <label className="block space-y-1">
                <span>What happened</span>
                <Textarea rows={4} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                <InputError message={form.errors.summary} />
            </label>
            <fieldset className="space-y-2">
                <legend>Measures (for example &quot;Households connected&quot; · &quot;212&quot;)</legend>
                {form.data.measures.map((m, i) => (
                    <div key={i} className="grid grid-cols-2 gap-2">
                        <Input
                            placeholder="Measure"
                            value={m.label}
                            onChange={(e) => setMeasure(i, 'label', e.target.value)}
                            aria-label={`Measure ${i + 1}`}
                        />
                        <Input
                            placeholder="Result"
                            value={m.value}
                            onChange={(e) => setMeasure(i, 'value', e.target.value)}
                            aria-label={`Result ${i + 1}`}
                        />
                    </div>
                ))}
                {form.data.measures.length < 6 && (
                    <Button size="sm" variant="ghost" onClick={() => form.setData('measures', [...form.data.measures, { label: '', value: '' }])}>
                        Add a measure
                    </Button>
                )}
            </fieldset>
            <label className="block space-y-1">
                <span>Your rating of the venture (1 to 5)</span>
                <Input
                    type="number"
                    min={1}
                    max={5}
                    value={form.data.rating}
                    onChange={(e) => form.setData('rating', Number(e.target.value))}
                    className="w-24"
                />
                <InputError message={form.errors.rating} />
            </label>
            <label className="block space-y-1">
                <span>Comment for investors (optional)</span>
                <Textarea rows={2} value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
            </label>
            <Button
                disabled={form.processing}
                onClick={() => {
                    form.transform((d) => ({ ...d, measures: d.measures.filter((m) => m.label && m.value) }));
                    form.post(route('ecosystem.pilots.complete', pilotId));
                }}
            >
                Close the pilot with this result
            </Button>
        </section>
    );
}

function Agreement({
    pilot,
    isAdmin,
    isParticipant,
    hasMilestones,
}: {
    pilot: Props['pilot'];
    isAdmin: boolean;
    isParticipant: boolean;
    hasMilestones: boolean;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const a = pilot.agreement;
    if (!a.required && a.status === 'none') return null;
    const signed = a.status === 'signed';
    const open = pilot.status === 'running' || pilot.status === 'invited';

    return (
        <section
            className={`space-y-3 rounded-xl border p-4 text-sm ${signed ? 'border-emerald-300 bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/40' : 'bg-card'}`}
        >
            <div className="flex items-center gap-2">
                <FileSignature className="text-primary size-5" aria-hidden />
                <h2 className="flex-1 font-semibold">Pilot agreement</h2>
                {signed ? (
                    <Badge variant="success">Signed by both</Badge>
                ) : a.status === 'awaiting_signatures' ? (
                    <Badge variant="warning">
                        {a.signed} of {a.parties} signed
                    </Badge>
                ) : (
                    <Badge variant="secondary">Not prepared</Badge>
                )}
            </div>
            <p className="text-muted-foreground">
                {signed
                    ? 'Scope, payments per milestone, IP, confidentiality and liability are agreed. Milestones can now be signed off.'
                    : a.status === 'awaiting_signatures'
                      ? 'The organisation and the venture each sign with a one-time code. Milestones are signed off once both have signed.'
                      : isAdmin
                        ? 'Add the milestones (with any payment for each), then prepare the agreement. It is filled in from the brief and the milestones.'
                        : 'The organisation will prepare the agreement once the milestones are set.'}
            </p>
            <div className="flex flex-wrap gap-2">
                {a.id && (isAdmin || isParticipant) && (
                    <Button asChild variant={signed ? 'outline' : 'default'} size="sm">
                        <Link href={`/documents/legal/${a.id}`}>{signed ? 'Open the signed agreement' : 'Read and sign'}</Link>
                    </Button>
                )}
                {isAdmin && open && a.status === 'none' && (
                    <Button size="sm" disabled={!hasMilestones} onClick={() => router.post(route('ecosystem.pilots.agreement', pilot.id))}>
                        Prepare the agreement
                    </Button>
                )}
                {isAdmin && a.status === 'awaiting_signatures' && (
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => router.delete(route('ecosystem.pilots.agreement.withdraw', pilot.id), { preserveScroll: true })}
                    >
                        Withdraw the draft to change milestones
                    </Button>
                )}
            </div>
            <InputError message={errors.agreement} />
        </section>
    );
}

/** S5-D1 The pilot workspace shared by the organisation and the venture. */
export default function PilotShow({ pilot, milestones, isAdmin, isParticipant, ventures, outcomes }: Props) {
    const milestone = useForm({ title: '', due_on: '', payment: '' });
    const agreed = !pilot.agreement.required || pilot.agreement.status === 'signed';
    const locked = pilot.agreement.status !== 'none';
    const [ventureId, setVentureId] = useState<number | ''>(ventures[0]?.id ?? '');
    const running = pilot.status === 'running';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pilots', href: '/pilots' },
                { title: pilot.title, href: `/pilots/${pilot.id}` },
            ]}
        >
            <Head title={pilot.title} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={pilot.organisation}
                    title={pilot.title}
                    description={`${pilot.name} · ${pilot.statusLabel}${pilot.startedOn ? ` · started ${pilot.startedOn}` : ''}`}
                />
                {pilot.status === 'invited' && isParticipant && (
                    <section className="space-y-3 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <p className="font-semibold">You won the challenge. {pilot.organisation} invites you to run a pilot.</p>
                        {pilot.needsVenture && ventures.length > 0 && (
                            <label className="block space-y-1">
                                <span>Run it as</span>
                                <select className={selectClass} value={ventureId} onChange={(e) => setVentureId(Number(e.target.value))}>
                                    {ventures.map((v) => (
                                        <option key={v.id} value={v.id}>
                                            {v.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {pilot.needsVenture && ventures.length === 0 && (
                            <p>
                                Results show on a venture listing. <Link href="/ventures/create">Create your venture</Link> now or later.
                            </p>
                        )}
                        <Button onClick={() => router.post(route('ecosystem.pilots.accept', pilot.id), { venture_id: ventureId || null })}>
                            Accept the pilot
                        </Button>
                    </section>
                )}
                {pilot.brief && (
                    <section className="space-y-1 text-sm">
                        <h2 className="font-semibold">What success looks like</h2>
                        <p className="whitespace-pre-line">{pilot.brief.success}</p>
                    </section>
                )}
                {pilot.result && <PilotResultCard pilot={pilot.result} />}
                <Agreement pilot={pilot} isAdmin={isAdmin} isParticipant={isParticipant} hasMilestones={milestones.length > 0} />

                <section className="space-y-3">
                    <h2 className="font-semibold">Milestones</h2>
                    {milestones.length === 0 && (
                        <p className="text-muted-foreground text-sm">
                            {isAdmin ? 'Add the milestones you will sign off.' : 'The organisation will add the milestones it will sign off.'}
                        </p>
                    )}
                    {milestones.map((m) => (
                        <article key={m.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                {m.signedOff ? (
                                    <CheckCircle2 className="size-4 text-emerald-600 dark:text-emerald-300" />
                                ) : m.submittedOn ? (
                                    <Clock className="size-4 text-amber-600 dark:text-amber-300" />
                                ) : (
                                    <Circle className="text-muted-foreground size-4" />
                                )}
                                <p className="flex-1 font-medium">{m.title}</p>
                                {m.payment !== null && m.payment > 0 && <span className="text-xs font-medium">{rand(m.payment)}</span>}
                                {m.dueOn && <span className="text-muted-foreground text-xs">Due {m.dueOn}</span>}
                                {m.signedOff ? (
                                    <Badge variant="success">Signed off</Badge>
                                ) : m.submittedOn ? (
                                    <Badge variant="warning">Waiting for sign-off</Badge>
                                ) : null}
                            </div>
                            {m.evidence && <p className="whitespace-pre-line">{m.evidence}</p>}
                            {m.file && (
                                <a className="underline" href={m.file.url}>
                                    {m.file.name}
                                </a>
                            )}
                            {m.signedOff && (
                                <p className="text-muted-foreground text-xs">
                                    Signed off by {m.signedOffBy} on {m.signedOffOn}
                                    {m.note ? `: ${m.note}` : ''}
                                </p>
                            )}
                            {isParticipant && running && agreed && !m.signedOff && <Evidence pilotId={pilot.id} milestone={m} />}
                            {isAdmin && running && !m.signedOff && (
                                <div className="flex gap-2">
                                    {m.submittedOn && agreed && (
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                router.post(
                                                    route('ecosystem.pilots.milestones.sign-off', [pilot.id, m.id]),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Sign off
                                        </Button>
                                    )}
                                    {!locked && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.delete(route('ecosystem.pilots.milestones.destroy', [pilot.id, m.id]), {
                                                    preserveScroll: true,
                                                })
                                            }
                                        >
                                            Remove
                                        </Button>
                                    )}
                                </div>
                            )}
                        </article>
                    ))}
                    {isAdmin && !locked && (running || pilot.status === 'invited') && (
                        <div className="flex flex-wrap items-end gap-2">
                            <label className="min-w-48 flex-1 space-y-1 text-sm">
                                <span>New milestone</span>
                                <Input value={milestone.data.title} onChange={(e) => milestone.setData('title', e.target.value)} />
                            </label>
                            <label className="space-y-1 text-sm">
                                <span>Due</span>
                                <DateInput value={milestone.data.due_on} onValue={(v) => milestone.setData('due_on', v)} showHint={false} />
                            </label>
                            <label className="w-32 space-y-1 text-sm">
                                <span>Payment (R)</span>
                                <Input
                                    type="number"
                                    min={0}
                                    inputMode="numeric"
                                    value={milestone.data.payment}
                                    onChange={(e) => milestone.setData('payment', e.target.value)}
                                />
                            </label>
                            <Button
                                variant="outline"
                                disabled={!milestone.data.title}
                                onClick={() =>
                                    milestone.post(route('ecosystem.pilots.milestones.store', pilot.id), {
                                        preserveScroll: true,
                                        onSuccess: () => milestone.reset(),
                                    })
                                }
                            >
                                Add
                            </Button>
                            <InputError message={milestone.errors.title} />
                        </div>
                    )}
                </section>

                {isAdmin && running && <Results pilotId={pilot.id} outcomes={outcomes} />}
            </div>
        </AppLayout>
    );
}
