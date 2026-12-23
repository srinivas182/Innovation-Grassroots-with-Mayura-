import { Head, Link } from '@inertiajs/react';

import { AcademyBadge, type Academy } from '@/components/investing/academy-badge';
import PublicLayout from '@/layouts/public-layout';

/** S6-C2 and S7-C2 An investor's public portfolio: ventures always, amounts and stakes only if they choose. */
export default function Portfolio({
    name,
    holdings,
    showAmounts,
    showStakes,
    certificate,
    alumni,
}: {
    name: string;
    holdings: { venture: string; slug: string; amount: number | null; percent: number | null; closedOn: string; exit: string | null }[];
    showAmounts: boolean;
    showStakes: boolean;
    certificate: Academy['certificate'];
    alumni: boolean;
}) {
    return (
        <PublicLayout>
            <Head title={`${name} · portfolio`} />
            <div className="mx-auto max-w-3xl space-y-4 px-4 py-12">
                <h1 className="text-2xl font-semibold">{name}</h1>
                {alumni && (
                    <p className="text-sm font-medium text-emerald-800 dark:text-emerald-300">
                        Alumni founder: built a venture through to a confirmed exit
                    </p>
                )}
                {certificate && <AcademyBadge academy={{ certificate, courseUrl: null }} />}
                <p className="text-muted-foreground">Investments in rounds checked by the Grassroots Enterprise team.</p>
                {holdings.length === 0 ? (
                    <p className="text-sm">No verified investments yet.</p>
                ) : (
                    <ul className="divide-y rounded-xl border text-sm">
                        {holdings.map((h) => (
                            <li key={`${h.slug}-${h.closedOn}`} className="flex flex-wrap items-center gap-3 p-3">
                                <span className="flex-1 font-medium">{h.venture}</span>
                                {h.exit && (
                                    <span className="rounded bg-emerald-50 px-2 text-xs text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                                        {h.exit}
                                    </span>
                                )}
                                {showAmounts && h.amount !== null && <span>R{new Intl.NumberFormat('en-ZA').format(h.amount)}</span>}
                                {showStakes && h.percent !== null && <span>{h.percent}%</span>}
                                <span className="text-muted-foreground text-xs">Round closed {h.closedOn}</span>
                            </li>
                        ))}
                    </ul>
                )}
                <p className="text-xs">
                    <Link href="/">Grassroots Enterprise</Link>
                </p>
            </div>
        </PublicLayout>
    );
}
