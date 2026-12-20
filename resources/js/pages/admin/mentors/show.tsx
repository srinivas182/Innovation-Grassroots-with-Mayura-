import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

interface Props {
    application: {
        id: number;
        status: string;
        motivation: string;
        experience: string;
        years: number;
        expertise: string[];
        sectors: string[];
        linkedin: string | null;
        backgroundCheck: 'pending' | 'passed' | 'failed';
        waiting: string;
        decisionNote: string | null;
    };
    person: { name: string; email: string; mobile: string | null };
    references: { id: number; name: string; relationship: string; email: string | null; mobile: string; checked: boolean }[];
    steps: { key: string; label: string; passed: boolean; who: string; how: string }[];
    identityCheck: number | null;
    canApprove: boolean;
}

export default function MentorReview({ application, person, references, steps, canApprove, identityCheck }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm<{ decision: 'approve' | 'reject'; note: string }>({ decision: 'approve', note: '' });
    // QA E2E-01 Reload the checklist after every change so it updates without a full page refresh.
    const opts = { preserveScroll: true, preserveState: false };
    const decide = (decision: 'approve' | 'reject') => {
        form.transform((d) => ({ ...d, decision }));
        form.post(route('mentorship.admin.decide', application.id));
    };
    const open = application.status === 'submitted';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Mentor vetting', href: '/admin/mentors' },
                { title: person.name, href: `/admin/mentors/${application.id}` },
            ]}
        >
            <Head title={`Mentor · ${person.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Waiting ${application.waiting}`}
                    title={person.name}
                    description={`${person.email} · ${person.mobile ?? ''}`}
                    actions={<Badge variant="info">{application.status}</Badge>}
                />
                <section className="space-y-2">
                    <h2 className="font-semibold">Vetting steps</h2>
                    <ul className="divide-y rounded-xl border">
                        {steps.map((s) => (
                            <li key={s.key} className="flex items-start gap-3 p-3 text-sm">
                                {s.passed ? (
                                    <CheckCircle2 className="text-primary mt-0.5 size-5 shrink-0" aria-label="Passed" />
                                ) : (
                                    <Circle className="text-muted-foreground mt-0.5 size-5 shrink-0" aria-label="Not yet" />
                                )}
                                <span className="flex-1">
                                    <span className="font-medium">{s.label}</span>
                                    {!s.passed && (
                                        <span className="text-muted-foreground block text-xs">
                                            {s.who}: {s.how}{' '}
                                            {s.key === 'identity' && identityCheck && (
                                                <Link href={`/admin/kyc/${identityCheck}`} className="text-primary underline">
                                                    Open their identity check
                                                </Link>
                                            )}
                                            {s.key === 'identity' && !identityCheck && 'They have not sent their ID yet.'}
                                        </span>
                                    )}
                                </span>
                                <Badge variant={s.passed ? 'success' : 'neutral'}>
                                    {s.passed ? 'Done' : s.who === 'Staff' ? 'For you' : 'Waiting on them'}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                </section>
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Application</h2>
                    <p>
                        <span className="text-muted-foreground">Motivation: </span>
                        {application.motivation}
                    </p>
                    <p>
                        <span className="text-muted-foreground">Experience ({application.years} years): </span>
                        {application.experience}
                    </p>
                    <p>
                        <span className="text-muted-foreground">Expertise: </span>
                        {application.expertise.join(', ')} · <span className="text-muted-foreground">Sectors: </span>
                        {application.sectors.join(', ')}
                    </p>
                    {application.linkedin && (
                        <a className="text-primary underline" href={application.linkedin} target="_blank" rel="noopener noreferrer">
                            LinkedIn profile
                        </a>
                    )}
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">References</h2>
                    {references.length === 0 && (
                        <p className="text-muted-foreground rounded-xl border border-dashed p-3 text-sm">
                            No references were given. Reject with a note asking for two references, or ask them to reapply.
                        </p>
                    )}
                    <ul className="divide-y rounded-xl border">
                        {references.map((r) => (
                            <li key={r.id} className="flex items-center gap-3 p-3 text-sm">
                                <Checkbox
                                    checked={r.checked}
                                    disabled={!open}
                                    onCheckedChange={(v) =>
                                        router.patch(route('mentorship.admin.reference', [application.id, r.id]), { checked: v === true }, opts)
                                    }
                                    aria-label={`Reference ${r.name} checked`}
                                />
                                <span className="flex-1">
                                    <span className="font-medium">{r.name}</span> · {r.relationship}
                                    <span className="text-muted-foreground block text-xs">
                                        {r.mobile} {r.email && `· ${r.email}`}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">Background check</h2>
                    <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Background check result">
                        {(['pending', 'passed', 'failed'] as const).map((r) => (
                            <Button
                                key={r}
                                size="sm"
                                disabled={!open}
                                variant={application.backgroundCheck === r ? 'default' : 'outline'}
                                aria-pressed={application.backgroundCheck === r}
                                onClick={() => router.patch(route('mentorship.admin.background', application.id), { result: r }, opts)}
                            >
                                {r.charAt(0).toUpperCase() + r.slice(1)}
                            </Button>
                        ))}
                    </div>
                </section>
                {open && (
                    <section className="bg-card space-y-3 rounded-xl border p-4">
                        <Label htmlFor="note">Note to the applicant (needed to reject)</Label>
                        <Textarea id="note" rows={3} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                        <InputError message={form.errors.note ?? errors.decision} />
                        {!canApprove && (
                            <p className="text-muted-foreground text-sm">
                                Approve unlocks when identity, conduct, references and background check have all passed.
                            </p>
                        )}
                        <div className="flex gap-2">
                            <Button disabled={!canApprove || form.processing} onClick={() => decide('approve')}>
                                Approve mentor
                            </Button>
                            <Button variant="destructive" disabled={form.processing} onClick={() => decide('reject')}>
                                Reject
                            </Button>
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
