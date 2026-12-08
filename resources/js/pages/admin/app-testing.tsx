import { Head, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    links: { testflight: string | null; play: string | null; note: string | null };
    testers: { name: string; source: string; invited: string; usingApp: boolean }[];
    phones: { ios: number; android: number; push: number; versions: Record<string, number> };
    pilotPeople: number;
}

/** S17.4 Test the app with the pilot cohort before it is listed in the stores. */
export default function AppTesting({ links, testers, phones, pilotPeople }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ testflight: links.testflight ?? '', play: links.play ?? '', note: links.note ?? '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'App testing', href: '/admin/app-testing' }]}>
            <Head title="App testing" />
            <div className="space-y-6 p-4 text-sm md:p-6">
                <PageHeader
                    title="App testing"
                    description="Before public listing, the pilot cohort and staff test the iPhone app through TestFlight and the Android app through Google Play internal testing. Add the links from App Store Connect and the Play Console, then invite everyone in one step."
                />
                <div className="grid gap-3 sm:grid-cols-4">
                    <StatTile label="iPhones signed in" value={String(phones.ios)} />
                    <StatTile label="Android phones signed in" value={String(phones.android)} />
                    <StatTile label="Phones with notifications" value={String(phones.push)} />
                    <StatTile label="People in pilot cohorts" value={String(pilotPeople)} />
                </div>
                {Object.keys(phones.versions).length > 0 && (
                    <p className="text-muted-foreground">
                        App versions in use:{' '}
                        {Object.entries(phones.versions)
                            .map(([v, n]) => `${v} (${n})`)
                            .join(', ')}
                    </p>
                )}
                <form
                    className="max-w-xl space-y-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(route('platform.admin.app-testing.save'), { preserveScroll: true });
                    }}
                >
                    <h2 className="font-semibold">Testing links</h2>
                    <label className="block space-y-1">
                        <span>TestFlight public link (iPhone)</span>
                        <Input
                            value={form.data.testflight}
                            onChange={(e) => form.setData('testflight', e.target.value)}
                            placeholder="https://testflight.apple.com/join/…"
                        />
                        <InputError message={form.errors.testflight} />
                    </label>
                    <label className="block space-y-1">
                        <span>Google Play testing link (Android)</span>
                        <Input
                            value={form.data.play}
                            onChange={(e) => form.setData('play', e.target.value)}
                            placeholder="https://play.google.com/apps/testing/…"
                        />
                        <InputError message={form.errors.play} />
                    </label>
                    <label className="block space-y-1">
                        <span>Note for testers (what to try this round)</span>
                        <Input value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                    </label>
                    <Button type="submit" disabled={form.processing}>
                        Save links
                    </Button>
                </form>
                <div className="flex flex-wrap items-center gap-3">
                    <Button onClick={() => router.post(route('platform.admin.app-testing.invite'), {}, { preserveScroll: true })}>
                        Invite the pilot cohort and staff
                    </Button>
                    <span className="text-muted-foreground">
                        Only people not invited yet get the invitation (in the app, by email and by WhatsApp or push as they chose).
                    </span>
                    {typeof flash?.status === 'string' && flash.status.endsWith('invited') && <Badge variant="success">{flash.status}</Badge>}
                </div>
                <section className="space-y-2">
                    <h2 className="font-semibold">Testers</h2>
                    {testers.length === 0 && <p className="text-muted-foreground">Nobody invited yet.</p>}
                    <ul className="divide-y rounded-xl border">
                        {testers.map((t, i) => (
                            <li key={i} className="flex flex-wrap items-center gap-2 p-3">
                                <span className="flex-1 font-medium">{t.name}</span>
                                <Badge variant="info">{t.source === 'pilot' ? 'Pilot cohort' : 'Staff'}</Badge>
                                <Badge variant={t.usingApp ? 'success' : 'neutral'}>{t.usingApp ? 'Using the app' : 'Not signed in yet'}</Badge>
                                <span className="text-muted-foreground">Invited {t.invited}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
