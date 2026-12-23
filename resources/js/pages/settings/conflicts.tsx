import { Head, router, useForm, usePage } from '@inertiajs/react';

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

interface Declaration {
    id: number;
    subjectType: string;
    subject: string;
    matched: boolean;
    relationship: string;
    details: string | null;
    declared: string;
    withdrawn: string | null;
}
type Form = { subject_type: string; subject_label: string; relationship: string; details: string };
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

export default function Conflicts({
    declarations,
    subjects,
    relationships,
    required,
}: {
    declarations: Declaration[];
    subjects: Record<string, string>;
    relationships: Record<string, string>;
    required: boolean;
}) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<Form>({ subject_type: 'venture', subject_label: '', relationship: 'family', details: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'Conflicts of interest', href: '/settings/conflicts' }]}>
            <Head title="Conflicts of interest" />
            <SettingsLayout>
                <div className="space-y-8">
                    <HeadingSmall
                        title="Conflicts of interest"
                        description={
                            required
                                ? 'As a mentor or staff member, declare any venture, team, organisation or person you have a personal or financial link with. You will not be able to review or approve them.'
                                : 'Declare any venture, team, organisation or person you have a personal or financial link with.'
                        }
                    />
                    {flash?.status === 'conflict-declared' && <p className="text-sm text-green-700 dark:text-green-300">Declaration saved.</p>}
                    <form
                        className="space-y-3 rounded-xl border p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(route('platform.conflicts.store'), { preserveScroll: true, onSuccess: () => form.reset() });
                        }}
                    >
                        <div className="grid items-start gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="subject_type">Who or what</Label>
                                <select
                                    id="subject_type"
                                    className={selectClass}
                                    value={form.data.subject_type}
                                    onChange={(e) => form.setData('subject_type', e.target.value)}
                                >
                                    {Object.entries(subjects).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="relationship">Relationship</Label>
                                <select
                                    id="relationship"
                                    className={selectClass}
                                    value={form.data.relationship}
                                    onChange={(e) => form.setData('relationship', e.target.value)}
                                >
                                    {Object.entries(relationships).map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="subject_label">
                                {form.data.subject_type === 'person' ? 'Their email' : 'Name as it appears on the platform'}
                            </Label>
                            <Input
                                id="subject_label"
                                value={form.data.subject_label}
                                onChange={(e) => form.setData('subject_label', e.target.value)}
                            />
                            <InputError message={form.errors.subject_label} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="details">Details (optional)</Label>
                            <Textarea id="details" rows={2} value={form.data.details} onChange={(e) => form.setData('details', e.target.value)} />
                        </div>
                        <Button type="submit" disabled={form.processing || !form.data.subject_label}>
                            Declare
                        </Button>
                    </form>
                    {declarations.length > 0 && (
                        <ul className="divide-y rounded-xl border text-sm">
                            {declarations.map((d) => (
                                <li key={d.id} className="space-y-1 p-3">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="flex-1 font-medium">
                                            {d.subjectType}: {d.subject}
                                        </span>
                                        {d.withdrawn ? (
                                            <Badge variant="neutral">Withdrawn {d.withdrawn}</Badge>
                                        ) : (
                                            <Badge variant="info">Active</Badge>
                                        )}
                                        {!d.matched && !d.withdrawn && <Badge variant="warning">Not linked to a record yet</Badge>}
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        {d.relationship} · declared {d.declared}
                                        {d.details && ` · ${d.details}`}
                                    </p>
                                    {!d.withdrawn && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => router.delete(route('platform.conflicts.withdraw', d.id), { preserveScroll: true })}
                                        >
                                            Withdraw
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
