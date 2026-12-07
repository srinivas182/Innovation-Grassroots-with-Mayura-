import { Head } from '@inertiajs/react';
import { FileText, Stamp } from 'lucide-react';

import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Doc {
    id: number;
    name: string;
    size: number;
    uploadedAt: string;
    url: string;
    stamped: boolean;
}

const kb = (bytes: number) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

/** S5-C2 The data room as an investor sees it. */
export default function InvestorDataRoom({
    venture,
    folders,
    checklist,
}: {
    venture: { slug: string; name: string };
    folders: { name: string; documents: Doc[] }[];
    checklist: { done: number; total: number };
}) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pitches', href: '/investor/pitches' },
                { title: venture.name, href: `/investor/pitches/${venture.slug}` },
                { title: 'Data room', href: `/investor/pitches/${venture.slug}/data-room` },
            ]}
        >
            <Head title={`Data room · ${venture.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Data room"
                    title={venture.name}
                    description={`${checklist.done} of ${checklist.total} required documents uploaded. PDFs and pictures carry your name, email and the time; other files are named for you. Every download is recorded.`}
                />
                {folders.length === 0 && <p className="text-muted-foreground text-sm">The founders have not uploaded documents yet.</p>}
                {folders.map((f) => (
                    <section key={f.name} className="space-y-2">
                        <h2 className="font-semibold">{f.name}</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {f.documents.map((d) => (
                                <li key={d.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <FileText className="text-muted-foreground size-4" />
                                    <a className="min-w-0 flex-1 truncate hover:underline" href={d.url}>
                                        {d.name}
                                    </a>
                                    {d.stamped && (
                                        <span className="text-muted-foreground inline-flex items-center gap-1 text-xs">
                                            <Stamp className="size-3" /> Watermarked
                                        </span>
                                    )}
                                    <span className="text-muted-foreground text-xs">
                                        {kb(d.size)} · {d.uploadedAt}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
