import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import AppLayout from '@/layouts/app-layout';

interface Props {
    application: { status: 'submitted' | 'approved' | 'rejected'; submittedAt: string; decisionNote: string | null };
    steps: { key: string; label: string; passed: boolean; hint: string }[];
    onboardingSlug: string | null;
    listed: boolean;
}

const STATUS = { submitted: ['In review', 'info'], approved: ['Approved', 'success'], rejected: ['Not approved', 'danger'] } as const;

export default function MentorStatus({ application, steps, onboardingSlug, listed }: Props) {
    const passed = steps.filter((s) => s.passed).length;
    const [label, variant] = STATUS[application.status];

    return (
        <AppLayout breadcrumbs={[{ title: 'Mentor vetting', href: '/mentor/status' }]}>
            <Head title="Mentor vetting" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Applied ${application.submittedAt}`}
                    title="Your vetting progress"
                    actions={<Badge variant={variant}>{label}</Badge>}
                />
                <ProgressBar value={Math.round((passed / steps.length) * 100)} label={`${passed} of ${steps.length} steps passed`} showValue />
                {listed && (
                    <p className="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">
                        You are listed in the mentor directory. Teams can now apply to you.
                    </p>
                )}
                {application.decisionNote && <p className="rounded-lg border p-4 text-sm">{application.decisionNote}</p>}
                <ol className="divide-y rounded-xl border">
                    {steps.map((s) => (
                        <li key={s.key} className="flex gap-3 p-4">
                            {s.passed ? (
                                <CheckCircle2 className="text-primary size-5 shrink-0" aria-label="Passed" />
                            ) : (
                                <Circle className="text-muted-foreground size-5 shrink-0" aria-label="Not yet" />
                            )}
                            <div className="min-w-0 flex-1 text-sm">
                                <p className="font-medium">{s.label}</p>
                                {!s.passed && <p className="text-muted-foreground">{s.hint}</p>}
                            </div>
                            {!s.passed && s.key === 'identity' && (
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/verify-identity">Verify</Link>
                                </Button>
                            )}
                            {!s.passed && s.key === 'conduct' && (
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/settings/consent">Accept</Link>
                                </Button>
                            )}
                            {!s.passed && s.key === 'onboarding' && onboardingSlug && (
                                <Button asChild size="sm" variant="outline">
                                    <Link href={`/learn/courses/${onboardingSlug}`}>Start course</Link>
                                </Button>
                            )}
                        </li>
                    ))}
                </ol>
                <Button asChild variant="outline">
                    <Link href="/mentor/profile">Edit your mentor profile</Link>
                </Button>
            </div>
        </AppLayout>
    );
}
