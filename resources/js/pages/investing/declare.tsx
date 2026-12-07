import { Head, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** ★ Before an investor opens a pitch, they say whether they are linked to the venture or its founders. */
export default function Declare({
    venture,
    relationships,
}: {
    venture: { slug: string; name: string; tagline: string | null };
    relationships: Record<string, string>;
}) {
    const form = useForm<{ linked: boolean | null; relationship: string; details: string }>({ linked: null, relationship: '', details: '' });
    const submit = () => form.post(route('investing.pitches.link', venture.slug));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pitches', href: '/investor/pitches' },
                { title: venture.name, href: `/investor/pitches/${venture.slug}` },
            ]}
        >
            <Head title={venture.name} />
            <div className="mx-auto w-full max-w-xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Before you open this pitch"
                    title={venture.name}
                    description="Are you linked to this venture or any of its founders? For example family, a shareholding, a job or a paid advisory role."
                />
                <fieldset className="space-y-2">
                    <legend className="sr-only">Are you linked?</legend>
                    {[
                        { value: false, text: 'No, I have no link to this venture or its founders' },
                        { value: true, text: 'Yes, I am linked' },
                    ].map((o) => (
                        <label key={String(o.value)} className="flex items-center gap-3 rounded-lg border p-3 text-sm">
                            <input
                                type="radio"
                                name="linked"
                                checked={form.data.linked === o.value}
                                onChange={() => form.setData('linked', o.value)}
                            />
                            {o.text}
                        </label>
                    ))}
                    <InputError message={form.errors.linked} />
                </fieldset>
                {form.data.linked === true && (
                    <div className="space-y-3">
                        <label className="block space-y-1 text-sm">
                            <span>How are you linked?</span>
                            <select
                                className={selectClass}
                                value={form.data.relationship}
                                onChange={(e) => form.setData('relationship', e.target.value)}
                            >
                                <option value="">Choose</option>
                                {Object.entries(relationships).map(([value, text]) => (
                                    <option key={value} value={value}>
                                        {text}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.relationship} />
                        </label>
                        <label className="block space-y-1 text-sm">
                            <span>Details (optional)</span>
                            <Textarea value={form.data.details} onChange={(e) => form.setData('details', e.target.value)} maxLength={1000} />
                        </label>
                        <p className="text-muted-foreground text-sm">
                            You can still read the pitch. Your link is recorded and shown to you on the pitch, and our team can see it.
                        </p>
                    </div>
                )}
                <Button disabled={form.data.linked === null || form.processing} onClick={submit}>
                    Continue to the pitch
                </Button>
            </div>
        </AppLayout>
    );
}
