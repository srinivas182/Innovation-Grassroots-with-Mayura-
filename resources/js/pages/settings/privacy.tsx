import { Head, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';

import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type SharedData } from '@/types';

export default function Privacy() {
    const { auth } = usePage<SharedData>().props;
    const lowData = Boolean(auth.user.low_data_mode);

    return (
        <AppLayout breadcrumbs={[{ title: 'Privacy and data', href: '/settings/privacy' }]}>
            <Head title="Privacy and data" />
            <SettingsLayout>
                <div className="space-y-10">
                    <section className="space-y-4">
                        <HeadingSmall title="Low-data mode" description="Lessons show text instead of video, and large images are not loaded." />
                        <label className="flex min-h-11 items-center gap-3 text-sm">
                            <Checkbox
                                checked={lowData}
                                onCheckedChange={(v) =>
                                    router.patch(route('identity.settings.preferences'), { low_data_mode: v === true }, { preserveScroll: true })
                                }
                                aria-label="Low-data mode"
                            />
                            Save mobile data
                        </label>
                    </section>
                    <section className="space-y-4">
                        <HeadingSmall
                            title="Download my data"
                            description="Under POPIA you can get a copy of the personal information we hold about you."
                        />
                        <Button asChild variant="outline">
                            <a href={route('identity.settings.privacy.download')}>
                                <Download className="size-4" /> Download (JSON)
                            </a>
                        </Button>
                    </section>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
