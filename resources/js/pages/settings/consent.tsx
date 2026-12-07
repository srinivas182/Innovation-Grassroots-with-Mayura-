import { Head, router } from '@inertiajs/react';

import HeadingSmall from '@/components/heading-small';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

interface Props {
    optional: { purpose: string; label: string; granted: boolean }[];
    fields: { field: string; visibility: 'public' | 'members' | 'private' }[];
    conduct: { role: string; label: string; accepted: boolean }[];
    version: string;
}

const FIELD_LABELS: Record<string, string> = {
    headline: 'Headline',
    bio: 'Bio',
    province: 'Province',
    languages: 'Languages',
    skills: 'Skills',
    interests: 'Interests',
};
const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';

export default function ConsentSettings({ optional, fields, conduct, version }: Props) {
    const opts = { preserveScroll: true };
    const setVisibility = (field: string, visibility: string) =>
        router.patch(
            route('identity.settings.privacy-fields'),
            { fields: Object.fromEntries(fields.map((f) => [f.field, f.field === field ? visibility : f.visibility])) },
            opts,
        );

    return (
        <AppLayout breadcrumbs={[{ title: 'Consent and conduct', href: '/settings/consent' }]}>
            <Head title="Consent and conduct" />
            <SettingsLayout>
                <div className="space-y-10">
                    <section className="space-y-4">
                        <HeadingSmall title="Your consents" description={`You can change these at any time. Version ${version}.`} />
                        {optional.map((c) => (
                            <label key={c.purpose} className="flex min-h-11 items-start gap-3 text-sm">
                                <Checkbox
                                    className="mt-0.5"
                                    checked={c.granted}
                                    onCheckedChange={(v) =>
                                        router.patch(route('identity.settings.consent.update'), { purpose: c.purpose, granted: v === true }, opts)
                                    }
                                    aria-label={c.label}
                                />
                                {c.label}
                            </label>
                        ))}
                        <p className="text-muted-foreground text-xs">
                            Read the{' '}
                            <a href="/privacy" className="text-primary underline">
                                privacy notice
                            </a>
                            .
                        </p>
                    </section>
                    <section className="space-y-4">
                        <HeadingSmall
                            title="Who sees your profile"
                            description="Public: anyone. Members: signed-in members. Private: only you and staff."
                        />
                        <ul className="divide-y rounded-lg border">
                            {fields.map((f) => (
                                <li key={f.field} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                    <label htmlFor={`vis-${f.field}`}>{FIELD_LABELS[f.field] ?? f.field}</label>
                                    <select
                                        id={`vis-${f.field}`}
                                        className={selectClass}
                                        value={f.visibility}
                                        onChange={(e) => setVisibility(f.field, e.target.value)}
                                    >
                                        <option value="public">Public</option>
                                        <option value="members">Members</option>
                                        <option value="private">Private</option>
                                    </select>
                                </li>
                            ))}
                        </ul>
                    </section>
                    <section className="space-y-4">
                        <HeadingSmall title="Code of conduct" description="Each role has commitments. Mentors must accept before applying." />
                        <ul className="divide-y rounded-lg border">
                            {conduct.map((c) => (
                                <li key={c.role} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                    <span>{c.label}</span>
                                    {c.accepted ? (
                                        <Badge variant="success">Accepted</Badge>
                                    ) : (
                                        <Button size="sm" onClick={() => router.post(route('identity.settings.conduct'), { role: c.role }, opts)}>
                                            I accept
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        <a href="/code-of-conduct" className="text-primary text-sm underline">
                            Read the code of conduct
                        </a>
                    </section>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
