import { Head } from '@inertiajs/react';

import { EventForm } from '@/components/events/event-form';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

/** S6-D2 New event. */
export default function CreateEvent({
    kinds,
    organisations,
    isStaff,
}: {
    kinds: Record<string, string>;
    organisations: { id: number; name: string }[];
    isStaff: boolean;
}) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Events', href: '/events' },
                { title: 'New event', href: '/events/create' },
            ]}
        >
            <Head title="New event" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Events" title="New event" description="Add the pitching ventures to a demo day after saving." />
                <EventForm
                    initial={{
                        title: '',
                        kind: 'demo_day',
                        description: '',
                        starts_at: '',
                        ends_at: '',
                        location: '',
                        online: false,
                        stream_url: '',
                        capacity: '',
                        recording_url: '',
                        organisation_id: isStaff || organisations.length === 0 ? '' : String(organisations[0].id),
                        publish: false,
                    }}
                    kinds={kinds}
                    organisations={organisations}
                    submitUrl={route('ecosystem.events.store')}
                    method="post"
                    showRecording={false}
                />
            </div>
        </AppLayout>
    );
}
