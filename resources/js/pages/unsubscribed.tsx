import { Head, Link } from '@inertiajs/react';

import PublicLayout from '@/layouts/public-layout';

/** Shown after the one-click unsubscribe link in a notification email (S6-A2). */
export default function Unsubscribed({ email }: { email: string }) {
    return (
        <PublicLayout>
            <Head title="Unsubscribed" />
            <div className="mx-auto max-w-lg space-y-4 px-4 py-16 text-center">
                <h1 className="text-2xl font-semibold">You are unsubscribed</h1>
                <p className="text-muted-foreground">
                    We will not send notification emails to {email}. Safeguarding alerts are the only exception. Your in-app notifications stay on.
                </p>
                <p className="text-sm">
                    Changed your mind? <Link href="/settings/notifications">Turn emails back on in your settings</Link>.
                </p>
            </div>
        </PublicLayout>
    );
}
