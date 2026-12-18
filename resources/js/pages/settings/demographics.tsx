import { Head, router, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

type Option = { value: string; label: string };

interface Props {
    consented: boolean;
    answers: { gender: string | null; disability: string | null; disability_types: string[]; population_group: string | null };
    options: { gender: Option[]; disability: Option[]; disability_types: Option[]; population_group: Option[] };
}

function Choice({
    name,
    legend,
    options,
    value,
    onChange,
}: {
    name: string;
    legend: string;
    options: Option[];
    value: string | null;
    onChange: (v: string) => void;
}) {
    return (
        <fieldset className="space-y-2">
            <legend className="text-sm font-medium">{legend}</legend>
            <div className="flex flex-wrap gap-2">
                {options.map((o) => (
                    <label
                        key={o.value}
                        className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm ${value === o.value ? 'border-primary bg-primary/5' : ''}`}
                    >
                        <input
                            type="radio"
                            name={name}
                            value={o.value}
                            checked={value === o.value}
                            onChange={() => onChange(o.value)}
                            className="accent-primary"
                        />
                        {o.label}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/** S22.1 Optional demographics with their own POPIA consent. */
export default function Demographics({ consented, answers, options }: Props) {
    const form = useForm({ ...answers, consent: consented });
    const toggleType = (v: string) =>
        form.setData(
            'disability_types',
            form.data.disability_types.includes(v) ? form.data.disability_types.filter((t) => t !== v) : [...form.data.disability_types, v],
        );

    return (
        <AppLayout breadcrumbs={[{ title: 'About you', href: '/settings/about-you' }]}>
            <Head title="About you (optional)" />
            <SettingsLayout>
                <form
                    className="space-y-8"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(route('identity.settings.demographics.update'), { preserveScroll: true });
                    }}
                >
                    <HeadingSmall
                        title="About you (optional)"
                        description="These questions help us and our funders see who the platform reaches, so that support goes where it is needed. You can skip any question or choose “Prefer not to say”."
                    />
                    <div className="bg-surface flex gap-3 rounded-lg border p-4 text-sm">
                        <ShieldCheck className="text-primary mt-0.5 size-5 shrink-0" aria-hidden />
                        <p>
                            Only Grassroots Enterprise staff can see your answers. Organisations, funders and reports see totals only, and groups
                            smaller than 5 people are never shown. You can delete your answers at any time.
                        </p>
                    </div>
                    <Choice
                        name="gender"
                        legend="Gender"
                        options={options.gender}
                        value={form.data.gender}
                        onChange={(v) => form.setData('gender', v)}
                    />
                    <Choice
                        name="disability"
                        legend="Do you have a disability?"
                        options={options.disability}
                        value={form.data.disability}
                        onChange={(v) => form.setData('disability', v)}
                    />
                    {form.data.disability === 'yes' && (
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">Which kind? (optional, choose any)</legend>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {options.disability_types.map((o) => (
                                    <label key={o.value} className="flex min-h-11 items-center gap-3 rounded-lg border px-3 text-sm">
                                        <Checkbox
                                            checked={form.data.disability_types.includes(o.value)}
                                            onCheckedChange={() => toggleType(o.value)}
                                        />
                                        {o.label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}
                    <Choice
                        name="population_group"
                        legend="Population group (as used for B-BBEE and Employment Equity reporting)"
                        options={options.population_group}
                        value={form.data.population_group}
                        onChange={(v) => form.setData('population_group', v)}
                    />
                    <label className="flex items-start gap-3 rounded-lg border p-4 text-sm">
                        <Checkbox className="mt-0.5" checked={form.data.consent} onCheckedChange={(v) => form.setData('consent', v === true)} />
                        <span>
                            I agree that Grassroots Enterprise may keep these answers, which include special personal information under POPIA, to
                            report totals on who the platform reaches. I can withdraw this consent at any time, which deletes my answers.
                        </span>
                    </label>
                    <InputError message={form.errors.consent} />
                    <div className="flex flex-wrap gap-2">
                        <Button disabled={form.processing}>Save</Button>
                        {consented && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => router.delete(route('identity.settings.demographics.destroy'), { preserveScroll: true })}
                            >
                                Delete my answers
                            </Button>
                        )}
                    </div>
                </form>
            </SettingsLayout>
        </AppLayout>
    );
}
