import { Head, useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

interface Props {
    verification: {
        id: number;
        subject: string;
        status: string;
        statusLabel: string;
        providerReference: string | null;
        providerStatus: string | null;
        providerReasons: string[];
        applicantNote: string | null;
        reviewNote: string | null;
        submittedAt: string;
        waiting: string;
    };
    person: { name: string; email: string; mobile: string | null; dateOfBirth: string | null; roles: string[] };
    documents: { id: number; name: string; type: string; url: string }[];
}

export default function KycReview({ verification, person, documents }: Props) {
    const form = useForm<{ decision: 'approve' | 'reject' | 'more_info'; note: string }>({ decision: 'approve', note: '' });
    const decide =
        (decision: 'approve' | 'reject' | 'more_info'): FormEventHandler =>
        (e) => {
            e.preventDefault();
            form.transform((d) => ({ ...d, decision }));
            form.post(route('identity.admin.kyc.decide', verification.id));
        };
    const open = verification.status === 'submitted' || verification.status === 'more_info';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Identity checks', href: '/admin/kyc' },
                { title: person.name, href: `/admin/kyc/${verification.id}` },
            ]}
        >
            <Head title={`Identity check · ${person.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Waiting ${verification.waiting}`}
                    title={person.name}
                    actions={<Badge variant="info">{verification.statusLabel}</Badge>}
                />
                <dl className="bg-card grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2">
                    {[
                        ['Email', person.email],
                        ['Mobile', person.mobile ?? '—'],
                        ['Date of birth', person.dateOfBirth ?? '—'],
                        ['Roles', person.roles.join(', ')],
                        ['Check type', verification.subject],
                        ['Provider result', `${verification.providerStatus ?? 'pending'} (${verification.providerReference ?? '—'})`],
                    ].map(([k, v]) => (
                        <div key={k}>
                            <dt className="text-muted-foreground text-xs">{k}</dt>
                            <dd className="font-medium">{v}</dd>
                        </div>
                    ))}
                </dl>
                {verification.providerReasons.length > 0 && (
                    <div className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        Provider notes: {verification.providerReasons.join('; ')}
                    </div>
                )}
                {verification.applicantNote && <p className="rounded-lg border p-3 text-sm">Applicant note: {verification.applicantNote}</p>}
                <section className="space-y-2">
                    <h2 className="font-semibold">Documents</h2>
                    <ul className="divide-y rounded-xl border">
                        {documents.map((d) => (
                            <li key={d.id}>
                                <a
                                    href={d.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="hover:bg-muted flex min-h-12 items-center gap-3 px-4 text-sm"
                                >
                                    <FileText className="text-muted-foreground size-4" aria-hidden />
                                    <span className="flex-1 truncate">{d.name}</span>
                                    <span className="text-muted-foreground text-xs">Opens for 5 minutes</span>
                                </a>
                            </li>
                        ))}
                    </ul>
                </section>
                {open && (
                    <form className="bg-card space-y-3 rounded-xl border p-4" onSubmit={decide('approve')}>
                        <Label htmlFor="note">Note to the person (needed to reject or ask for more)</Label>
                        <Textarea id="note" rows={3} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                        <InputError message={form.errors.note} />
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" disabled={form.processing}>
                                Approve
                            </Button>
                            <Button type="button" variant="outline" disabled={form.processing} onClick={decide('more_info')}>
                                Ask for more
                            </Button>
                            <Button type="button" variant="destructive" disabled={form.processing} onClick={decide('reject')}>
                                Reject
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
