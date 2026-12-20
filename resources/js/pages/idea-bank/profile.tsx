import { Head, Link, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';

/** S8-C2 Buyer profile and interests (IB-01). */
export default function IdeaBuyerProfile({
    profile,
    sectors,
    membership,
    unlocksLeft,
}: {
    profile: { organisation: string; interests: string[]; about: string };
    sectors: string[];
    membership: string;
    unlocksLeft: number;
}) {
    const form = useForm<{ organisation: string; interests: string[]; about: string }>(profile);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Idea Bank', href: '/idea-bank' },
                { title: 'My interests', href: '/idea-bank/profile' },
            ]}
        >
            <Head title="My interests" />
            <div className="mx-auto w-full max-w-2xl space-y-4 p-4 text-sm md:p-6">
                <PageHeader
                    eyebrow="Idea Bank"
                    title="My interests"
                    description="Tick the sectors you buy in. Ideas in these sectors are shown to you first."
                />
                <p className="bg-muted/50 rounded-xl p-3">
                    {membership} · {unlocksLeft} {unlocksLeft === 1 ? 'unlock' : 'unlocks'} left this month.{' '}
                    <Link href="/billing" className="text-primary underline">
                        Plan and billing
                    </Link>
                </p>
                <label className="block space-y-1">
                    <span>Organisation (optional, shown in the NDAs you sign)</span>
                    <Input value={form.data.organisation} onChange={(e) => form.setData('organisation', e.target.value)} />
                </label>
                <fieldset className="flex flex-wrap gap-3">
                    <legend className="mb-1">Sectors</legend>
                    {sectors.map((s) => (
                        <label key={s} className="flex items-center gap-1.5">
                            <Checkbox
                                checked={form.data.interests.includes(s)}
                                onCheckedChange={(v) =>
                                    form.setData('interests', v === true ? [...form.data.interests, s] : form.data.interests.filter((x) => x !== s))
                                }
                                aria-label={label(s)}
                            />
                            {label(s)}
                        </label>
                    ))}
                </fieldset>
                <InputError message={form.errors.interests} />
                <label className="block space-y-1">
                    <span>What you are looking for (optional)</span>
                    <Textarea rows={3} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} />
                </label>
                <Button disabled={form.processing} onClick={() => form.put(route('ventures.idea-bank.profile.update'))}>
                    Save
                </Button>
            </div>
        </AppLayout>
    );
}
