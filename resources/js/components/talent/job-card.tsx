import { Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';

export interface JobCardData {
    slug: string;
    title: string;
    kind: string;
    kindLabel: string;
    venture: string;
    payAmount: number;
    payPeriod: string;
    province: string | null;
    remote: boolean;
    skills: string[];
    seta: string | null;
    closesOn: string;
}

export const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
export const pretty = (s: string) => s.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

/** A job, internship or learnership in a list. Pay always shows. */
export function JobCard({ job: j, link = true }: { job: JobCardData; link?: boolean }) {
    return (
        <article className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            {link ? (
                <Link href={`/jobs/${j.slug}`} className="font-semibold hover:underline">
                    {j.title}
                </Link>
            ) : (
                <p className="font-semibold">{j.title}</p>
            )}
            <p className="text-muted-foreground">{j.venture}</p>
            <div className="flex flex-wrap gap-1.5 text-xs">
                <Badge variant="info">{j.kindLabel}</Badge>
                <Badge variant="success">
                    {zar(j.payAmount)} {j.payPeriod}
                </Badge>
                {j.remote && <Badge variant="secondary">Remote</Badge>}
                {j.province && <Badge variant="secondary">{pretty(j.province)}</Badge>}
                {j.seta && <Badge variant="secondary">{j.seta}</Badge>}
                <Badge variant="neutral">Closes {j.closesOn}</Badge>
            </div>
        </article>
    );
}
