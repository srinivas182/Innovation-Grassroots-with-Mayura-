import { typeMobile } from '@/lib/phone';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import { TagInput } from '@/components/chip-picker';
import { IndustryPicker } from '@/components/industry-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

type Reference = { name: string; relationship: string; email: string; mobile: string };
type ApplyForm = {
    motivation: string;
    experience: string;
    years_experience: number;
    expertise: string[];
    sectors: string[];
    linkedin_url: string;
    references: Reference[];
    background_consent: boolean;
};

export default function MentorApply({
    conductAccepted,
    sectors,
    prefill = { sectors: [], expertise: [] },
    abroad = false,
}: {
    conductAccepted: boolean;
    sectors: string[];
    /** S25 Part D Filled in from sign-up. */
    prefill?: { sectors: string[]; expertise: string[] };
    abroad?: boolean;
}) {
    const form = useForm<ApplyForm>({
        motivation: '',
        experience: '',
        years_experience: 5,
        expertise: prefill.expertise,
        sectors: prefill.sectors,
        linkedin_url: '',
        references: [
            { name: '', relationship: '', email: '', mobile: '' },
            { name: '', relationship: '', email: '', mobile: '' },
        ],
        background_consent: false,
    });
    const errors = form.errors as Record<string, string>;
    const setRef = (i: number, patch: Partial<Reference>) =>
        form.setData(
            'references',
            form.data.references.map((r, j) => (j === i ? { ...r, ...patch } : r)),
        );
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('mentorship.apply.store'));
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Become a mentor', href: '/mentor/apply' }]}>
            <Head title="Mentor application" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Mentors"
                    title="Apply to become a vetted mentor"
                    description="Every mentor is identity-checked, background-checked and referenced. It keeps learners safe and makes your portfolio trusted."
                />
                {!conductAccepted && (
                    <div className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        First accept the mentor code of conduct in{' '}
                        <Link href="/settings/consent" className="font-medium underline">
                            Settings › Consent and conduct
                        </Link>
                        .
                    </div>
                )}
                <InputError message={errors.conduct} />
                <form onSubmit={submit} className="bg-card space-y-5 rounded-xl border p-4 md:p-6">
                    <div className="grid gap-2">
                        <Label htmlFor="motivation">Why do you want to mentor?</Label>
                        <Textarea
                            id="motivation"
                            rows={4}
                            value={form.data.motivation}
                            onChange={(e) => form.setData('motivation', e.target.value)}
                        />
                        <InputError message={errors.motivation} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="experience">Your experience (businesses built, roles, achievements)</Label>
                        <Textarea
                            id="experience"
                            rows={5}
                            value={form.data.experience}
                            onChange={(e) => form.setData('experience', e.target.value)}
                        />
                        <InputError message={errors.experience} />
                    </div>
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="years">Years of experience</Label>
                            <Input
                                id="years"
                                type="number"
                                min={0}
                                max={60}
                                value={form.data.years_experience}
                                onChange={(e) => form.setData('years_experience', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="linkedin">LinkedIn (optional)</Label>
                            <Input
                                id="linkedin"
                                type="url"
                                placeholder="https://linkedin.com/in/…"
                                value={form.data.linkedin_url}
                                onChange={(e) => form.setData('linkedin_url', e.target.value)}
                            />
                            <InputError message={errors.linkedin_url} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="expertise">What can you help with?</Label>
                        <TagInput
                            id="expertise"
                            placeholder="e.g. Pricing, Fundraising, Agriculture"
                            value={form.data.expertise}
                            onChange={(v) => form.setData('expertise', v)}
                        />
                        <InputError message={errors.expertise} />
                    </div>
                    <div className="grid gap-2">
                        <Label>Industries you know</Label>
                        <IndustryPicker name="Industries" options={sectors} value={form.data.sectors} onChange={(v) => form.setData('sectors', v)} />
                        <InputError message={errors.sectors} />
                    </div>
                    <fieldset className="space-y-3">
                        <legend className="text-sm font-medium">Two references we can call</legend>
                        {form.data.references.map((r, i) => (
                            <div key={i} className="grid gap-3 rounded-lg border p-3 sm:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`ref-name-${i}`}>Name</Label>
                                    <Input id={`ref-name-${i}`} value={r.name} onChange={(e) => setRef(i, { name: e.target.value })} />
                                    <InputError message={errors[`references.${i}.name`]} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`ref-rel-${i}`}>How they know you</Label>
                                    <Input
                                        id={`ref-rel-${i}`}
                                        placeholder="Former manager"
                                        value={r.relationship}
                                        onChange={(e) => setRef(i, { relationship: e.target.value })}
                                    />
                                    <InputError message={errors[`references.${i}.relationship`]} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`ref-mobile-${i}`}>Mobile</Label>
                                    <Input
                                        id={`ref-mobile-${i}`}
                                        type="tel"
                                        inputMode="tel"
                                        maxLength={20}
                                        placeholder={abroad ? '+44 7700 900123' : '082 123 4567'}
                                        value={r.mobile}
                                        onChange={(e) =>
                                            setRef(i, {
                                                mobile: typeMobile(
                                                    e.target.value,
                                                    abroad &&
                                                        e.target.value.trim().startsWith('+') &&
                                                        !e.target.value.replace(/\s/g, '').startsWith('+27'),
                                                ),
                                            })
                                        }
                                    />
                                    <InputError message={errors[`references.${i}.mobile`]} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`ref-email-${i}`}>Email (optional)</Label>
                                    <Input
                                        id={`ref-email-${i}`}
                                        type="email"
                                        value={r.email}
                                        onChange={(e) => setRef(i, { email: e.target.value })}
                                    />
                                </div>
                            </div>
                        ))}
                        <InputError message={errors.references} />
                    </fieldset>
                    <label className="flex items-start gap-3 text-sm">
                        <Checkbox
                            className="mt-0.5"
                            checked={form.data.background_consent}
                            onCheckedChange={(v) => form.setData('background_consent', v === true)}
                            aria-label="Background check consent"
                        />
                        I agree to a criminal record and background check. I understand that mentors work with learners under 18.
                    </label>
                    <InputError message={errors.background_consent} />
                    <p className="text-muted-foreground text-sm">
                        Optional: add your gender, disability and population group in{' '}
                        <a href="/settings/about-you" className="text-primary underline">
                            Settings → About you
                        </a>
                        . It is never part of the vetting decision; reports show totals only.
                    </p>
                    <Button type="submit" disabled={form.processing || !conductAccepted}>
                        Send application
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
