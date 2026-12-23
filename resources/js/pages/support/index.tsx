import { Head, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type SharedData } from '@/types';

interface Case {
    id: number;
    kind: string;
    reason: string;
    subject: string | null;
    status: string;
    resolution: string | null;
    created: string;
    due: string | null;
    download: boolean;
}
type Form = { kind: string; reason: string; subject: string; details: string; other_party_email: string };
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const STATUS: Record<string, ['info' | 'warning' | 'success' | 'neutral', string]> = {
    open: ['info', 'Received'],
    in_progress: ['info', 'Being handled'],
    escalated: ['warning', 'Escalated'],
    resolved: ['success', 'Resolved'],
    dismissed: ['neutral', 'Closed'],
};

export default function Support({
    cases,
    disputeReasons,
    popiaReasons,
    safeguardingReasons = {},
}: {
    cases: Case[];
    disputeReasons: Record<string, string>;
    popiaReasons: Record<string, string>;
    safeguardingReasons?: Record<string, string>;
}) {
    const { flash } = usePage<SharedData>().props;
    const dispute = useForm<Form>({ kind: 'dispute', reason: 'mentor_conduct', subject: '', details: '', other_party_email: '' });
    const popia = useForm<Form>({ kind: 'popia', reason: 'access', subject: '', details: '', other_party_email: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'Help and requests', href: '/support' }]}>
            <Head title="Help and requests" />
            <SettingsLayout>
                <div className="space-y-10">
                    {flash?.status === 'case-opened' && (
                        <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                            Received. We will keep you updated here.
                        </p>
                    )}
                    <section className="space-y-3">
                        <HeadingSmall
                            title="Report a problem"
                            description="A disagreement, a safety worry, or a concern about a mentor, team, investor or payment. Safety reports go straight to our safeguarding team; others get a reply within 3 days."
                        />
                        <form
                            className="space-y-3 rounded-xl border p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                // QA E2E-51 A safety worry goes to the safeguarding team as its own kind of case.
                                dispute.transform((d) => ({ ...d, kind: d.reason in safeguardingReasons ? 'safeguarding' : 'dispute' }));
                                dispute.post(route('platform.support.store'), { preserveScroll: true, onSuccess: () => dispute.reset() });
                            }}
                        >
                            <select
                                aria-label="What is it about"
                                className={selectClass}
                                value={dispute.data.reason}
                                onChange={(e) => dispute.setData('reason', e.target.value)}
                            >
                                <optgroup label="A disagreement">
                                    {Object.entries(disputeReasons).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </optgroup>
                                <optgroup label="Safeguarding: I feel unsafe">
                                    {Object.entries(safeguardingReasons).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </optgroup>
                            </select>
                            <Input
                                aria-label="Short title"
                                placeholder="Short title"
                                value={dispute.data.subject}
                                onChange={(e) => dispute.setData('subject', e.target.value)}
                            />
                            <InputError message={dispute.errors.subject} />
                            <Textarea
                                aria-label="What happened"
                                rows={4}
                                placeholder="What happened?"
                                value={dispute.data.details}
                                onChange={(e) => dispute.setData('details', e.target.value)}
                            />
                            <InputError message={dispute.errors.details} />
                            <div className="grid gap-1.5">
                                <Label htmlFor="other">Email of the other person (optional)</Label>
                                <Input
                                    id="other"
                                    type="email"
                                    value={dispute.data.other_party_email}
                                    onChange={(e) => dispute.setData('other_party_email', e.target.value)}
                                />
                                <InputError message={dispute.errors.other_party_email} />
                            </div>
                            <p className="text-muted-foreground text-xs">
                                If a child may be in danger, use "Report a concern" on the message, or call the police on 10111.
                            </p>
                            <Button type="submit" disabled={dispute.processing}>
                                Send
                            </Button>
                        </form>
                    </section>
                    <section className="space-y-3">
                        <HeadingSmall
                            title="Your data (POPIA)"
                            description="Ask for a full copy of your personal information, or for your account and data to be deleted. We reply within 30 days."
                        />
                        <form
                            className="flex flex-wrap gap-2 rounded-xl border p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                popia.post(route('platform.support.store'), { preserveScroll: true });
                            }}
                        >
                            <select
                                aria-label="Request"
                                className={`${selectClass} max-w-xs`}
                                value={popia.data.reason}
                                onChange={(e) => popia.setData('reason', e.target.value)}
                            >
                                {Object.entries(popiaReasons).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                            {popia.data.reason === 'correction' && (
                                <Textarea
                                    className="w-full"
                                    rows={3}
                                    aria-label="What should we correct?"
                                    placeholder="Which details are wrong, and what should they be?"
                                    value={popia.data.details}
                                    onChange={(e) => popia.setData('details', e.target.value)}
                                />
                            )}
                            <Button type="submit" variant="outline" disabled={popia.processing}>
                                Send request
                            </Button>
                            <InputError className="w-full" message={popia.errors.reason ?? popia.errors.details} />
                        </form>
                    </section>
                    {cases.length > 0 && (
                        <section className="space-y-3">
                            <HeadingSmall title="Your requests" />
                            <ul className="divide-y rounded-xl border text-sm">
                                {cases.map((c) => {
                                    const [variant, label] = STATUS[c.status] ?? ['neutral', c.status];
                                    return (
                                        <li key={c.id} className="space-y-1 p-3">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="flex-1 font-medium">
                                                    #{c.id} {c.subject ?? c.reason}
                                                </span>
                                                <Badge variant={variant}>{label}</Badge>
                                            </div>
                                            <p className="text-muted-foreground text-xs">
                                                {c.kind} · {c.reason} · sent {c.created}
                                                {c.due && ['open', 'in_progress', 'escalated'].includes(c.status) && ` · reply by ${c.due}`}
                                            </p>
                                            {c.resolution && <p className="bg-muted rounded-md p-2">{c.resolution}</p>}
                                            {c.download && (
                                                <Button asChild size="sm" variant="outline">
                                                    <a href={route('platform.support.download', c.id)}>
                                                        <Download className="size-4" /> Download your data
                                                    </a>
                                                </Button>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
