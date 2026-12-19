import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';

import { ProtectionNotice } from '@/components/ideas/idea-bank-extras';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';

interface Idea {
    slug: string;
    title: string;
    teaser: string;
    sector: string;
    owner: string;
    readiness: string;
    interest: string | null;
}

function Offer({ idea, roles, isMentor }: { idea: Idea; roles: Record<string, string>; isMentor: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ role: isMentor ? 'mentor' : 'cofounder', message: '' });
    if (idea.interest) {
        return <Badge variant="neutral">You offered: {idea.interest}</Badge>;
    }
    if (!open) {
        return (
            <Button size="sm" onClick={() => setOpen(true)}>
                Offer to build it
            </Button>
        );
    }
    return (
        <div className="space-y-2">
            <select
                aria-label="As"
                className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                value={form.data.role}
                onChange={(e) => form.setData('role', e.target.value)}
            >
                {Object.entries(roles)
                    .filter(([k]) => isMentor || k !== 'mentor')
                    .map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
            </select>
            <Textarea
                aria-label="What you would bring"
                rows={3}
                placeholder="What you would bring: skills, time, money towards the prototype"
                value={form.data.message}
                onChange={(e) => form.setData('message', e.target.value)}
            />
            <InputError message={form.errors.message} />
            <Button
                size="sm"
                disabled={form.processing}
                onClick={() => form.post(route('ventures.idea-teams.interest', idea.slug), { preserveScroll: true })}
            >
                Send
            </Button>
        </div>
    );
}

/** S19.4 Ideas whose innovators would rather build than sell: offer to join as a co-founder or mentor. */
export default function IdeaTeams({
    ideas,
    roles,
    isMentor,
    protection,
}: {
    ideas: Idea[];
    roles: Record<string, string>;
    isMentor: boolean;
    protection: string;
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Ideas looking for a team', href: '/idea-teams' }]}>
            <Head title="Ideas looking for a team" />
            <div className="mx-auto max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Idea Bank"
                    title="Ideas looking for a team"
                    description="These innovators want co-founders or a mentor to build with, not a buyer. Say what you would bring; they choose."
                />
                <ProtectionNotice text={protection} />
                {ideas.length === 0 ? (
                    <p className="text-muted-foreground text-sm">None right now.</p>
                ) : (
                    <ul className="space-y-3">
                        {ideas.map((i) => (
                            <li key={i.slug} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                                <p className="font-semibold">{i.title}</p>
                                <p className="text-muted-foreground text-xs">
                                    {label(i.sector)} · {i.readiness} · by {i.owner}
                                </p>
                                <p>{i.teaser}</p>
                                <Offer idea={i} roles={roles} isMentor={isMentor} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
