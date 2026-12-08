import { Head, Link } from '@inertiajs/react';

import PublicLayout from '@/layouts/public-layout';

/** S7-A2 Shown for pages of a module an administrator switched off. */
export default function ModuleOff({ module }: { module: string }) {
    return (
        <PublicLayout>
            <Head title="Not available" />
            <div className="mx-auto max-w-lg space-y-3 px-4 py-16 text-center">
                <h1 className="text-2xl font-semibold">{module} is not available right now</h1>
                <p className="text-muted-foreground">This part of Grassroots Enterprise is switched off for the moment.</p>
                <Link href="/dashboard" className="underline">
                    Back to your dashboard
                </Link>
            </div>
        </PublicLayout>
    );
}
