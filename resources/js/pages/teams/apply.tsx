import { Head, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { type Offer, OfferCard } from '@/components/mentorship/offer-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

interface Props {
    team: { slug: string; name: string };
    mentor: { id: number; name: string; headline: string | null; accepting: boolean };
    match: { score: number; reasons: string[] };
    blockers: string[];
    ventures: { id: number; name: string }[];
    suggestedPitch: string;
    maxOpen: number;
    offer: Offer | null;
    needsGuardian: boolean;
}

export default function Apply({ team, mentor, match, blockers, ventures, suggestedPitch, maxOpen, offer, needsGuardian }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm({ pitch: suggestedPitch, video_url: '', venture_id: ventures[0]?.id ?? '', accept_terms: false as boolean });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('mentorship.requests.store', [team.slug, mentor.id]));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Mentors', href: `/mentors?team=${team.slug}` },
                { title: `Apply to ${mentor.name}`, href: '#' },
            ]}
        >
            <Head title={`Apply to ${mentor.name}`} />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={team.name}
                    title={`Apply to ${mentor.name}`}
                    description={mentor.headline ?? undefined}
                    actions={
                        <Badge variant={mentor.accepting ? 'success' : 'warning'}>
                            {mentor.accepting ? 'Accepting' : 'Full: you may be waitlisted'}
                        </Badge>
                    }
                />
                <div className="bg-surface rounded-xl border p-4 text-sm">
                    <p className="font-semibold">Match {match.score}/100</p>
                    <p className="text-muted-foreground">
                        {match.reasons.length > 0
                            ? match.reasons.join(' · ')
                            : 'Add your sector, province, stage and languages to your team for a better match.'}
                    </p>
                </div>
                {blockers.length > 0 ? (
                    <ul className="space-y-2">
                        {blockers.map((b) => (
                            <li
                                key={b}
                                className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300"
                            >
                                {b}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <form onSubmit={submit} className="bg-card space-y-4 rounded-xl border p-4 md:p-6">
                        <div className="grid gap-1.5">
                            <Label htmlFor="pitch">Your pitch to this mentor</Label>
                            <p className="text-muted-foreground text-xs">
                                The problem, who has it, what you have done so far, and what help you need.
                            </p>
                            <Textarea id="pitch" rows={8} value={form.data.pitch} onChange={(e) => form.setData('pitch', e.target.value)} />
                            <InputError message={form.errors.pitch} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="video_url">Short video (optional, YouTube or Vimeo)</Label>
                            <Input
                                id="video_url"
                                type="url"
                                placeholder="https://youtu.be/…"
                                value={form.data.video_url}
                                onChange={(e) => form.setData('video_url', e.target.value)}
                            />
                            <InputError message={form.errors.video_url} />
                        </div>
                        {ventures.length > 0 && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="venture_id">Project</Label>
                                <select
                                    id="venture_id"
                                    className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                                    value={form.data.venture_id}
                                    onChange={(e) => form.setData('venture_id', Number(e.target.value))}
                                >
                                    {ventures.map((v) => (
                                        <option key={v.id} value={v.id}>
                                            {v.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}
                        {offer && <OfferCard offer={offer} title={`${mentor.name}'s terms`} />}
                        {offer && offer.ask !== 'none' && (
                            <div className="space-y-1">
                                <label className="flex items-start gap-2 text-sm">
                                    <Checkbox
                                        checked={form.data.accept_terms}
                                        onCheckedChange={(v) => form.setData('accept_terms', v === true)}
                                        aria-label="I accept these terms"
                                    />
                                    <span>
                                        I have read these terms and accept them for our team. Nothing is issued until the venture goes to market and
                                        both sides sign an advisor agreement.
                                    </span>
                                </label>
                                <InputError message={(form.errors as Record<string, string>).accept_terms} />
                                {needsGuardian && (
                                    <p className="rounded-md bg-amber-50 p-2 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                                        Because you are under 18, we will ask your parent or guardian to approve these terms before the mentor can
                                        accept.
                                    </p>
                                )}
                            </div>
                        )}
                        <p className="text-muted-foreground text-xs">
                            You can have up to {maxOpen} open applications. Mentors reply within 7 days; if one accepts, your other applications are
                            withdrawn.
                        </p>
                        <InputError message={errors.apply} />
                        <Button type="submit" disabled={form.processing}>
                            Send application
                        </Button>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
