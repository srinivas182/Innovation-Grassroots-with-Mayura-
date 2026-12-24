import { ToBeShown, type ToBeShownItem } from '@/components/mentorship/to-be-shown';
import { Head, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { Sparkles } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import { ChipPicker, TagInput } from '@/components/chip-picker';
import { IndustryPicker } from '@/components/industry-picker';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

type Option = { value: string; label: string };
type ProfileForm = {
    headline: string;
    bio: string;
    capacity: number;
    availability: Record<string, string[]>;
    languages: string[];
    sectors: string[];
    stages: string[];
    expertise: string[];
    province: string;
};

interface Props {
    profile: ProfileForm;
    listed: boolean;
    toBeShown: ToBeShownItem[];
    days: string[];
    slots: string[];
    languages: string[];
    sectors: string[];
    provinces: Option[];
    stages: string[];
}

const DAY = { mon: 'Mon', tue: 'Tue', wed: 'Wed', thu: 'Thu', fri: 'Fri', sat: 'Sat', sun: 'Sun' } as Record<string, string>;
const pretty = (s: string) => label(s);

export default function MentorProfile({ profile, listed, toBeShown, days, slots, languages, sectors, provinces, stages }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<ProfileForm>({ ...profile, availability: Array.isArray(profile.availability) ? {} : profile.availability });
    const toggleSlot = (day: string, slot: string) => {
        const current = form.data.availability[day] ?? [];
        form.setData('availability', {
            ...form.data.availability,
            [day]: current.includes(slot) ? current.filter((s) => s !== slot) : [...current, slot],
        });
    };
    const [drafting, setDrafting] = useState(false);
    const [drafted, setDrafted] = useState<string | null>(null);
    // QA 23 Dec: a headline and bio drafted from the sign-up and mentor-form answers. Nothing is saved until Save profile.
    const draft = async () => {
        if ((form.data.headline || form.data.bio) && !(await askConfirm('Replace your headline and bio with a new draft?'))) return;
        setDrafting(true);
        axios
            .post<{ headline: string; bio: string; ai: boolean }>(route('mentorship.profile.draft'))
            .then(({ data }) => {
                form.setData((d) => ({ ...d, headline: data.headline, bio: data.bio }));
                setDrafted(
                    data.ai
                        ? 'Drafted with AI from your sign-up answers. Check it, edit anything, then save.'
                        : 'Drafted from your sign-up answers. Check it, edit anything, then save.',
                );
            })
            .catch(() => setDrafted('Could not draft right now. Try again in a minute.'))
            .finally(() => setDrafting(false));
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('mentorship.profile.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Mentor profile', href: '/mentor/profile' }]}>
            <Head title="Mentor profile" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Mentor profile"
                    description="This is what teams see in the directory."
                    actions={listed ? <Badge variant="success">Listed</Badge> : <Badge variant="neutral">Not listed yet</Badge>}
                />
                {flash?.status === 'profile-saved' && <p className="text-sm text-green-700 dark:text-green-300">Profile saved.</p>}
                <ToBeShown items={toBeShown} />
                <form onSubmit={submit} className="bg-card space-y-5 rounded-xl border p-4 md:p-6">
                    <div className="bg-primary/5 flex flex-col gap-3 rounded-lg p-3 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm">Let AI write your headline and bio from what you told us at sign-up. You can edit before saving.</p>
                        <Button type="button" variant="outline" onClick={draft} disabled={drafting} className="shrink-0">
                            <Sparkles className="size-4" aria-hidden /> {drafting ? 'Drafting…' : 'Draft with AI'}
                        </Button>
                    </div>
                    {drafted && (
                        <p role="status" className="text-sm text-emerald-800 dark:text-emerald-300">
                            {drafted}
                        </p>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="headline">Headline</Label>
                        <Input
                            id="headline"
                            maxLength={120}
                            placeholder="e.g. Built and sold an agri logistics business"
                            value={form.data.headline}
                            onChange={(e) => form.setData('headline', e.target.value)}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bio">Bio</Label>
                        <Textarea id="bio" rows={5} value={form.data.bio} onChange={(e) => form.setData('bio', e.target.value)} />
                        <InputError message={form.errors.bio} />
                    </div>
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="capacity">Teams at once</Label>
                            <Input
                                id="capacity"
                                type="number"
                                min={1}
                                max={10}
                                value={form.data.capacity}
                                onChange={(e) => form.setData('capacity', Number(e.target.value))}
                            />
                            <p className="text-muted-foreground text-xs">You will not receive applications once you reach this number.</p>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="province">Province</Label>
                            <select
                                id="province"
                                className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                                value={form.data.province}
                                onChange={(e) => form.setData('province', e.target.value)}
                            >
                                <option value="">Choose</option>
                                {provinces.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">When are you usually available?</legend>
                        <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto">
                            <table className="text-sm">
                                <thead>
                                    <tr>
                                        <th className="p-1" />
                                        {slots.map((s) => (
                                            <th key={s} className="text-muted-foreground p-1 text-xs font-medium capitalize">
                                                {s}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {days.map((d) => (
                                        <tr key={d}>
                                            <th className="p-1 pr-3 text-left font-medium">{DAY[d]}</th>
                                            {slots.map((s) => {
                                                const on = (form.data.availability[d] ?? []).includes(s);
                                                return (
                                                    <td key={s} className="p-1">
                                                        <button
                                                            type="button"
                                                            aria-pressed={on}
                                                            aria-label={`${DAY[d]} ${s}`}
                                                            onClick={() => toggleSlot(d, s)}
                                                            className={cn(
                                                                'size-11 rounded-md border',
                                                                on ? 'bg-primary border-primary' : 'hover:bg-muted',
                                                            )}
                                                        />
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <InputError message={form.errors.availability} />
                    </fieldset>
                    <div className="grid gap-2">
                        <Label>Languages</Label>
                        <ChipPicker name="Languages" options={languages} value={form.data.languages} onChange={(v) => form.setData('languages', v)} />
                        <InputError message={form.errors.languages} />
                    </div>
                    <div className="grid gap-2">
                        <Label>Industries</Label>
                        <IndustryPicker name="Industries" options={sectors} value={form.data.sectors} onChange={(v) => form.setData('sectors', v)} />
                        <InputError message={form.errors.sectors} />
                    </div>
                    <div className="grid gap-2">
                        <Label>Stages you like to work with</Label>
                        <ChipPicker
                            name="Stages"
                            options={stages}
                            labelFor={pretty}
                            value={form.data.stages}
                            onChange={(v) => form.setData('stages', v)}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="expertise">Expertise</Label>
                        <TagInput
                            id="expertise"
                            placeholder="Type and press Enter"
                            value={form.data.expertise}
                            onChange={(v) => form.setData('expertise', v)}
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Save profile
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
