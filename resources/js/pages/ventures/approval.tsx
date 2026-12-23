import { Head, useForm, usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { type Listing, ListingCard } from '@/components/ventures/listing-card';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    venture: { slug: string; name: string };
    listing: Listing;
    pitchStatus: string;
    approved: string | null;
    note: string | null;
    conflict: string | null;
}

/** S5-B2 The mentor checks the pitch and approves it for due diligence. */
export default function MentorApproval({ venture, listing, pitchStatus, approved, note, conflict }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ no_conflict: boolean; note: string }>({ no_conflict: false, note: note ?? '' });
    const canApprove = ['ready', 'returned'].includes(pitchStatus) && !conflict;

    return (
        <AppLayout breadcrumbs={[{ title: 'Approve pitch', href: `/ventures/${venture.slug}/approval` }]}>
            <Head title={`Approve · ${venture.name}`} />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Mentor approval"
                    title={venture.name}
                    description="Read the pitch as investors will see it. Approve it when you would put your name to it."
                />
                {approved && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        You approved this pitch on {approved}.
                    </p>
                )}
                {flash?.status === 'approved' && (
                    <p className="text-sm text-green-700 dark:text-green-300">Approved. The team can now submit it for due diligence.</p>
                )}
                {conflict && (
                    <div className="flex gap-3 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:bg-red-950/40 dark:text-red-300">
                        <ShieldAlert className="size-5 shrink-0" />
                        <p>You declared a conflict of interest ({conflict}). Another mentor or staff member must approve this pitch.</p>
                    </div>
                )}
                <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
                    <div className="bg-card rounded-xl border p-4 md:p-6">
                        <ListingCard listing={listing} />
                    </div>
                    {canApprove && (
                        <form
                            className="bg-card h-fit space-y-3 rounded-xl border p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(route('ventures.approval.approve', venture.slug), { preserveScroll: true });
                            }}
                        >
                            <h2 className="font-semibold">Your approval</h2>
                            <Textarea
                                aria-label="Note for investors"
                                rows={6}
                                placeholder="Why you back this team: what you have seen them do, and what they still need. Investors read this."
                                value={form.data.note}
                                onChange={(e) => form.setData('note', e.target.value)}
                            />
                            <InputError message={form.errors.note} />
                            <label className="flex items-start gap-2 text-sm">
                                <Checkbox
                                    className="mt-0.5"
                                    checked={form.data.no_conflict}
                                    onCheckedChange={(v) => form.setData('no_conflict', v === true)}
                                    aria-label="No conflict of interest"
                                />
                                I have no financial, family or employment link to this team or venture beyond mentoring it.
                            </label>
                            <InputError message={form.errors.no_conflict} />
                            <Button type="submit" className="w-full" disabled={form.processing}>
                                {approved ? 'Update approval' : 'Approve for due diligence'}
                            </Button>
                            <p className="text-muted-foreground text-xs">
                                Not ready? Tell the team what to fix in the workspace. If you have a conflict, declare it under Settings → Conflicts
                                of interest.
                            </p>
                        </form>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
