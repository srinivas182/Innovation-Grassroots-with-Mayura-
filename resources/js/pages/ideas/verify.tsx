import { Head } from '@inertiajs/react';

import PublicLayout from '@/layouts/public-layout';

/** S8-C1 Public check of an Idea Bank fingerprint. */
export default function IdeaVerify({ fingerprint, found }: { fingerprint: string; found: { title: string; registeredAt: string } | null }) {
    return (
        <PublicLayout appShell={{ title: 'Registration check', href: '/idea-bank/verify' }}>
            <Head title="Check an idea registration" />
            <div className="mx-auto max-w-2xl space-y-4 px-4 py-12">
                <h1 className="font-display text-3xl font-semibold">Check an idea registration</h1>
                <p className="text-muted-foreground text-sm">
                    Every idea in the Idea Bank gets a unique fingerprint when it is registered. Paste one here to see which idea it belongs to and
                    when it was registered.
                </p>
                <form method="get" className="space-y-1.5">
                    {/* QA GE-031 A visible label, an example and a hint, not a bare box. */}
                    <label htmlFor="fingerprint" className="text-sm font-medium">
                        Idea fingerprint
                    </label>
                    <div className="flex flex-wrap gap-2">
                        <input
                            id="fingerprint"
                            name="fingerprint"
                            defaultValue={fingerprint}
                            placeholder="e.g. 3f9a…c21e (64 letters and numbers)"
                            aria-describedby="fingerprint-hint"
                            className="border-input h-11 min-w-0 flex-1 rounded-md border px-3 font-mono text-xs"
                        />
                        <button className="bg-primary text-primary-foreground h-11 rounded-md px-4 text-sm">Check</button>
                    </div>
                    <p id="fingerprint-hint" className="text-muted-foreground text-xs">
                        You will find it on the idea's page, under "Registration fingerprint".
                    </p>
                </form>
                {fingerprint !== '' &&
                    (found ? (
                        <p className="rounded-xl bg-emerald-50 p-4 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                            “{found.title}” was registered on {found.registeredAt}.
                        </p>
                    ) : (
                        <p className="rounded-xl bg-amber-50 p-4 text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                            No idea with that fingerprint is registered.
                        </p>
                    ))}
            </div>
        </PublicLayout>
    );
}
