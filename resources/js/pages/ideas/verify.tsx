import { Head } from '@inertiajs/react';

import PublicLayout from '@/layouts/public-layout';

/** S8-C1 Public check of an Idea Bank fingerprint. */
export default function IdeaVerify({ fingerprint, found }: { fingerprint: string; found: { title: string; registeredAt: string } | null }) {
    return (
        <PublicLayout>
            <Head title="Check an idea registration" />
            <div className="mx-auto max-w-2xl space-y-4 px-4 py-12">
                <h1 className="font-display text-3xl font-semibold">Check an idea registration</h1>
                <form method="get" className="flex gap-2">
                    <label htmlFor="fingerprint" className="sr-only">
                        Fingerprint
                    </label>
                    <input
                        id="fingerprint"
                        name="fingerprint"
                        defaultValue={fingerprint}
                        className="border-input h-11 flex-1 rounded-md border px-3 font-mono text-xs"
                    />
                    <button className="bg-primary text-primary-foreground rounded-md px-4 text-sm">Check</button>
                </form>
                {fingerprint !== '' &&
                    (found ? (
                        <p className="rounded-xl bg-emerald-50 p-4 text-emerald-900">
                            “{found.title}” was registered on {found.registeredAt}.
                        </p>
                    ) : (
                        <p className="rounded-xl bg-amber-50 p-4 text-amber-900">No idea with that fingerprint is registered.</p>
                    ))}
            </div>
        </PublicLayout>
    );
}
