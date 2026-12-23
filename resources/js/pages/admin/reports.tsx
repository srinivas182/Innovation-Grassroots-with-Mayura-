import { Head, Link } from '@inertiajs/react';
import { Award, Download, ExternalLink } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Report = {
    title: string;
    shows: string;
    audience: string;
    url: string | null;
    export: string | null;
    formats: string;
    filters: string;
    where?: string;
};
interface Props {
    groups: { group: string; reports: Report[] }[];
    certificates: { label: string; count: number }[];
}

const generic = (path: string | null) => path !== null && path.includes('{');

/** S22.5 Every management report in one place, with who sees it, its filters and its export. */
export default function Reports({ groups, certificates }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Reports', href: '/admin/reports' }]}>
            <Head title="Reports" />
            <div className="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Operate"
                    title="Reports"
                    description="Every management report the platform produces. Reports marked “per organisation” or “per cohort” open from that organisation’s own pages."
                />
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Certificates issued</h2>
                    <div className="grid gap-3 sm:grid-cols-3">
                        {certificates.map((c) => (
                            <div key={c.label} className="flex items-center gap-3 rounded-xl border p-3 text-sm">
                                <Award className="text-amber size-6 shrink-0" aria-hidden />
                                <span className="flex-1">{c.label}</span>
                                <span className="text-lg font-semibold tabular-nums">{c.count}</span>
                            </div>
                        ))}
                    </div>
                    <p className="text-muted-foreground text-xs">Anyone can check a certificate by its code at /certificates/&lt;code&gt;.</p>
                </section>
                {groups.map((g) => (
                    <section key={g.group} className="space-y-2">
                        <h2 className="text-lg font-semibold">{g.group}</h2>
                        <ul className="divide-y rounded-xl border">
                            {g.reports.map((r) => (
                                <li key={r.title} className="space-y-1 p-4 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h3 className="flex-1 font-medium">{r.title}</h3>
                                        <Badge variant="neutral">{r.formats}</Badge>
                                        {r.url && !generic(r.url) && (
                                            <Link href={r.url} className="text-primary -my-2.5 inline-flex items-center gap-1 py-2.5 underline">
                                                Open <ExternalLink className="size-3" aria-hidden />
                                            </Link>
                                        )}
                                        {r.export && !generic(r.export) && (
                                            <a href={r.export} className="text-primary -my-2.5 inline-flex items-center gap-1 py-2.5 underline">
                                                Export <Download className="size-3" aria-hidden />
                                            </a>
                                        )}
                                    </div>
                                    <p>{r.shows}</p>
                                    <p className="text-muted-foreground text-xs">
                                        Who sees it: {r.audience} · Filters: {r.filters}
                                        {r.where && ` · ${r.where}`}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
