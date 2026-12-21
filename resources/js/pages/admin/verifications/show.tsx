import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, ExternalLink, FileText } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Props {
    check: {
        id: number;
        status: string;
        statusLabel: string;
        role: string;
        sent: string | null;
        note: string | null;
        criminal: { result: string | null; reference: string | null; note: string | null; checkedAt: string | null; consentAt: string | null };
    };
    person: {
        name: string;
        email: string;
        mobile: string | null;
        dateOfBirth: string | null;
        roles: string[];
        organisation: string | null;
        campus?: string | null;
        address: string;
    };
    steps: { key: string; label: string; who: string; passed: boolean; hint: string }[];
    canApprove: boolean;
    documents: { id: number; name: string; kind: string; type: string; url: string }[];
    mentor: {
        id: number;
        motivation: string;
        experience: string;
        years: number;
        linkedin: string | null;
        references: { id: number; name: string; relationship: string; mobile: string; email: string | null; checked: boolean }[];
    } | null;
    criminalOptions: Record<string, string>;
}

/** S26 Part B One member's verification: details, every document, references, the criminal record check and the decision. */
export default function VerificationShow({ check, person, steps, canApprove, documents, mentor, criminalOptions }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const criminal = useForm({ result: check.criminal.result ?? '', reference: check.criminal.reference ?? '', note: check.criminal.note ?? '' });
    const decision = useForm({ decision: '', note: '' });
    const decided = check.status === 'approved';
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
                        ['Date of birth', person.dateOfBirth],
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
                    <ul className="divide-y rounded-xl border">
                        {steps.map((s) => (
                            <li key={s.key} className="flex items-start gap-3 p-3 text-sm">
                                {s.passed ? (
                                    <CheckCircle2 className="mt-0.5 size-4 text-emerald-600" aria-label="Done" />
                                ) : (
                                    <Circle className="text-muted-foreground mt-0.5 size-4" aria-label="Not done" />
                                )}
                                <span className="flex-1">{s.label}</span>
                                <span className="text-muted-foreground text-xs">{s.who === 'HQ' ? 'Staff' : 'Applicant'}</span>
                            </li>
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
                        <h3 className="text-sm font-medium">References: call each and tick when done</h3>
                        <ul className="divide-y rounded-xl border">
                            {mentor.references.map((r) => (
                                <li key={r.id} className="flex items-center gap-3 p-3 text-sm">
                                    <Checkbox
                                        checked={r.checked}
                                        disabled={decided}
                                        onCheckedChange={(v) =>
                                            router.patch(
                                                route('mentorship.admin.reference', [mentor.id, r.id]),
                                                { checked: v === true },
                                                { preserveScroll: true },
                                            )
                                        }
                                        aria-label={`Reference ${r.name} called`}
                                    />
                                    <span className="flex-1">
                                        <span className="font-medium">{r.name}</span> · {r.relationship}
                                        <span className="text-muted-foreground block text-xs">
                                            {r.mobile}
                                            {r.email ? ` · ${r.email}` : ''}
                                        </span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-labelledby="criminal-h" className="bg-card space-y-3 rounded-xl border p-4">
                    <h2 id="criminal-h" className="font-semibold">
                        Criminal record check
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        {check.criminal.consentAt ? `Permission given ${check.criminal.consentAt}.` : 'The person has not given permission yet.'}{' '}
                        {check.criminal.checkedAt
                            ? `Result recorded ${check.criminal.checkedAt}.`
                            : 'Approval is blocked until a result is recorded.'}
                    </p>
                    <form
                        className="grid gap-3 sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            criminal.post(`/admin/verifications/${check.id}/criminal`, { preserveScroll: true });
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
                            <Input
                                id="cnote"
                                value={criminal.data.note}
                                disabled={decided}
                                onChange={(e) => criminal.setData('note', e.target.value)}
                            />
                            <InputError message={criminal.errors.note} />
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
                </section>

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
