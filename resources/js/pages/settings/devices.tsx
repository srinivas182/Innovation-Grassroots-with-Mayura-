import { Head, router } from '@inertiajs/react';

import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

interface Device {
    id: number;
    name: string;
    platform: string;
    version: string | null;
    lastUsed: string | null;
    since: string;
}

/** S16.1 Phones signed in to the Grassroots Enterprise app, with a way to sign each one out. */
export default function Devices({ devices }: { devices: Device[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Signed-in phones', href: '/settings/devices' }]}>
            <Head title="Signed-in phones" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Signed-in phones"
                        description="Phones signed in to the app. A phone is signed out by itself after 90 days without use. Sign out any phone you lost or do not recognise."
                    />
                    {devices.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No phones are signed in.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {devices.map((d) => (
                                <li key={d.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <div className="flex-1">
                                        <p className="font-medium">{d.name}</p>
                                        <p className="text-muted-foreground text-xs">
                                            {d.platform}
                                            {d.version && <> · app {d.version}</>} · signed in {d.since} · last used {d.lastUsed}
                                        </p>
                                    </div>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.delete(route('devices.destroy', d.id), { preserveScroll: true })}
                                    >
                                        Sign out
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
