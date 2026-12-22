import { Head, useForm } from '@inertiajs/react';
import { Check, LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import { ChipPicker, TagInput } from '@/components/chip-picker';
import { IndustryPicker } from '@/components/industry-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

interface ProfileData {
    headline: string | null;
    bio: string | null;
    province: string | null;
    languages: string[] | null;
    interests: string[] | null;
    skills: string[] | null;
    expertise: string[] | null;
    sectors: string[] | null;
    organisation_type: string | null;
    organisation_name: string | null;
}

interface Props {
    step: 'basics' | 'role';
    steps: string[];
    completedSteps: string[];
    profile: ProfileData;
    roleFields: string[];
    provinces: Option[];
    languages: string[];
    sectors: string[];
}

const STEP_LABELS: Record<string, string> = { basics: 'About you', role: 'Your focus' };
const ORG_TYPES = ['incubator', 'university', 'tvet', 'school', 'ngo', 'government', 'corporate', 'municipality', 'service_provider', 'other'];
const pretty = (s: string) => label(s);
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

export default function ProfileWizard({ step, steps, completedSteps, profile, roleFields, provinces, languages, sectors }: Props) {
    const form = useForm({
        headline: profile.headline ?? '',
        bio: profile.bio ?? '',
        province: profile.province ?? '',
        languages: profile.languages ?? [],
        interests: profile.interests ?? [],
        skills: profile.skills ?? [],
        expertise: profile.expertise ?? [],
        sectors: profile.sectors ?? [],
        organisation_type: profile.organisation_type ?? '',
        organisation_name: profile.organisation_name ?? '',
    });

    const has = (f: string) => roleFields.includes(f);
    const progress = Math.round((completedSteps.length / steps.length) * 100);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const basics = ['headline', 'bio', 'province', 'languages'] as const;
        form.transform((d) =>
            Object.fromEntries(
                Object.entries(d).filter(([k]) => (step === 'basics' ? (basics as readonly string[]).includes(k) : roleFields.includes(k))),
            ),
        );
        form.patch(route('identity.profile.update', { step }), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Profile setup', href: '/profile/setup' }]}>
            <Head title="Set up your profile" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Step ${steps.indexOf(step) + 1} of ${steps.length}`}
                    title="Set up your profile"
                    description="Save as you go. You can come back and finish any time."
                />
                <ProgressBar value={progress} label="Profile progress" showValue />

                <ol className="grid grid-cols-2 gap-2" aria-label="Steps">
                    {steps.map((s) => {
                        const done = completedSteps.includes(s);
                        return (
                            <li key={s}>
                                <a
                                    href={route('identity.profile.show', { step: s })}
                                    aria-current={s === step ? 'step' : undefined}
                                    className={cn(
                                        'flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm',
                                        s === step ? 'border-primary bg-primary/5 font-medium' : 'text-muted-foreground',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'grid size-6 place-items-center rounded-full text-xs',
                                            done ? 'bg-primary text-primary-foreground' : 'bg-muted',
                                        )}
                                    >
                                        {done ? <Check className="size-3.5" /> : steps.indexOf(s) + 1}
                                    </span>
                                    {STEP_LABELS[s]}
                                </a>
                            </li>
                        );
                    })}
                </ol>

                <form onSubmit={submit} className="bg-card space-y-6 rounded-xl border p-4 md:p-6">
                    {step === 'basics' ? (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="headline">Headline</Label>
                                <Input
                                    id="headline"
                                    maxLength={120}
                                    placeholder="e.g. Agritech founder in Limpopo"
                                    value={form.data.headline}
                                    onChange={(e) => form.setData('headline', e.target.value)}
                                />
                                <InputError message={form.errors.headline} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="bio">Short bio</Label>
                                <Textarea
                                    id="bio"
                                    rows={4}
                                    maxLength={2000}
                                    value={form.data.bio}
                                    onChange={(e) => form.setData('bio', e.target.value)}
                                />
                                <InputError message={form.errors.bio} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="province">Province</Label>
                                <select
                                    id="province"
                                    className={selectClass}
                                    value={form.data.province}
                                    onChange={(e) => form.setData('province', e.target.value)}
                                >
                                    <option value="">Choose a province</option>
                                    {provinces.map((p) => (
                                        <option key={p.value} value={p.value}>
                                            {p.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.province} />
                            </div>
                            <div className="grid gap-2">
                                <Label>Languages you speak</Label>
                                <ChipPicker
                                    name="Languages"
                                    options={languages}
                                    value={form.data.languages}
                                    onChange={(v) => form.setData('languages', v)}
                                />
                                <InputError message={form.errors.languages} />
                            </div>
                        </>
                    ) : (
                        <>
                            {roleFields.length === 0 && (
                                <p className="text-muted-foreground text-sm">Nothing more to add for your roles. Save to finish.</p>
                            )}
                            {has('interests') && (
                                <div className="grid gap-2">
                                    <Label htmlFor="interests">Interests</Label>
                                    <TagInput
                                        id="interests"
                                        placeholder="Type and press Enter"
                                        value={form.data.interests}
                                        onChange={(v) => form.setData('interests', v)}
                                    />
                                    <InputError message={form.errors.interests} />
                                </div>
                            )}
                            {has('skills') && (
                                <div className="grid gap-2">
                                    <Label htmlFor="skills">Skills</Label>
                                    <TagInput
                                        id="skills"
                                        placeholder="e.g. Marketing, Coding"
                                        value={form.data.skills}
                                        onChange={(v) => form.setData('skills', v)}
                                    />
                                    <InputError message={form.errors.skills} />
                                </div>
                            )}
                            {has('expertise') && (
                                <div className="grid gap-2">
                                    <Label htmlFor="expertise">Areas you can mentor in</Label>
                                    <TagInput
                                        id="expertise"
                                        placeholder="e.g. Pricing, Fundraising"
                                        value={form.data.expertise}
                                        onChange={(v) => form.setData('expertise', v)}
                                    />
                                    <InputError message={form.errors.expertise} />
                                </div>
                            )}
                            {has('sectors') && (
                                <div className="grid gap-2">
                                    <Label>Industries</Label>
                                    <IndustryPicker
                                        name="Industries"
                                        options={sectors}
                                        value={form.data.sectors}
                                        onChange={(v) => form.setData('sectors', v)}
                                    />
                                    <InputError message={form.errors.sectors} />
                                </div>
                            )}
                            {has('organisation_type') && (
                                <div className="grid items-start gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="organisation_type">Organisation type</Label>
                                        <select
                                            id="organisation_type"
                                            className={selectClass}
                                            value={form.data.organisation_type}
                                            onChange={(e) => form.setData('organisation_type', e.target.value)}
                                        >
                                            <option value="">Choose</option>
                                            {ORG_TYPES.map((t) => (
                                                <option key={t} value={t}>
                                                    {t === 'tvet' ? 'TVET college' : pretty(t)}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.organisation_type} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="organisation_name">Organisation name</Label>
                                        <Input
                                            id="organisation_name"
                                            value={form.data.organisation_name}
                                            onChange={(e) => form.setData('organisation_name', e.target.value)}
                                        />
                                        <InputError message={form.errors.organisation_name} />
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                    {step === steps[steps.length - 1] && (
                        <p className="text-muted-foreground text-sm">
                            Optional: tell us a little{' '}
                            <a href="/settings/about-you" className="text-primary underline">
                                about you
                            </a>{' '}
                            (gender, disability, population group) so funders can see who the platform reaches. Only totals are ever shown.
                        </p>
                    )}
                    <div className="flex justify-end gap-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            {step === steps[steps.length - 1] ? 'Save and finish' : 'Save and continue'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
