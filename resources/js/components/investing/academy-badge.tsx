import { Award, GraduationCap } from 'lucide-react';

export interface Academy {
    certificate: { code: string; url: string; issuedOn: string } | null;
    courseUrl: string | null;
}

/** S8-B1 The Angel Investor Academy certificate, or an invitation to take the course. */
export function AcademyBadge({ academy }: { academy: Academy }) {
    if (academy.certificate) {
        return (
            <a
                href={academy.certificate.url}
                className="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300"
            >
                <Award className="size-4" aria-hidden /> Angel Investor Academy, {academy.certificate.issuedOn}
            </a>
        );
    }
    if (!academy.courseUrl) {
        return null;
    }

    return (
        <a href={academy.courseUrl} className="bg-card inline-flex items-center gap-2 rounded-xl border p-3 text-sm">
            <GraduationCap className="size-4" aria-hidden /> New to angel investing? Take the free Angel Investor Academy (optional, about 40
            minutes).
        </a>
    );
}
