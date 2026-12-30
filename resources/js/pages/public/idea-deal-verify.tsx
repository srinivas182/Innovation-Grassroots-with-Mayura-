import { Head } from '@inertiajs/react';
import { BadgeCheck, CircleAlert } from 'lucide-react';

import PublicLayout from '@/layouts/public-layout';

interface Props {
    code: string;
    deal: { idea: string; kind: string; completed: string | null; reference: string | null } | null;
}

/** S59 Anyone who scans a transaction completion certificate sees whether it is real. No names are shown. */
export default function IdeaDealVerify({ code, deal }: Props) {
    return (
        <PublicLayout>
            <Head title="Check a completion certificate" />
            <div className="mx-auto max-w-xl px-4 py-16">
                {deal ? (
                    <div className="rounded-2xl border-2 border-emerald-600/40 bg-emerald-50 p-6 dark:bg-emerald-950/30">
                        <BadgeCheck className="size-10 text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                        <h1 className="mt-3 text-2xl font-semibold">This certificate is real</h1>
                        <p className="mt-2">
                            The {deal.kind} of the idea “{deal.idea}” was completed through Grassroots Enterprise on {deal.completed}.
                        </p>
                        <p className="text-muted-foreground mt-3 text-sm">
                            Certificate {code} · escrow reference {deal.reference}. The names of the buyer and the seller are not shown here.
                        </p>
                    </div>
                ) : (
                    <div className="rounded-2xl border-2 border-red-600/30 bg-red-50 p-6 dark:bg-red-950/30">
                        <CircleAlert className="size-10 text-red-700 dark:text-red-300" aria-hidden="true" />
                        <h1 className="mt-3 text-2xl font-semibold">We could not find this certificate</h1>
                        <p className="mt-2">
                            Check the code ({code}) and try again, or ask the person who gave it to you to contact Grassroots Enterprise.
                        </p>
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
