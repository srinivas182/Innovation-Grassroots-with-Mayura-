import { Head } from '@inertiajs/react';
import { ShieldAlert, ShieldCheck } from 'lucide-react';

import PublicLayout from '@/layouts/public-layout';

interface Props {
    code: string;
    record: {
        team: string;
        mentor: string;
        since: string;
        items: number;
        signed: number;
        sessions: number;
        hours: number;
        milestones: number;
        issuedAt: string;
        fingerprint: string;
        active: boolean;
    } | null;
}

/** S43 Anyone who scans the QR on a Mentorship Record sees that it is genuine: names, dates and counts only. */
export default function RecordCheck({ code, record }: Props) {
    return (
        <PublicLayout>
            <Head title={record ? `Mentorship Record · ${record.team}` : 'Record not found'}>
                <meta name="robots" content="noindex" />
            </Head>
            <div className="mx-auto max-w-2xl px-4 py-10 md:py-16">
                {record ? (
                    <div className="bg-card space-y-4 rounded-3xl border p-6 md:p-10">
                        <p className="flex items-center gap-2 font-semibold text-[#0b5f46] dark:text-emerald-200">
                            <ShieldCheck aria-hidden="true" className="size-5" /> Genuine Mentorship Record
                        </p>
                        <h1 className="font-display text-2xl font-semibold md:text-3xl">
                            {record.team} with {record.mentor}
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            Mentorship since {record.since}
                            {record.active ? ', still active' : ', ended'}. Record issued {record.issuedAt} (SAST).
                        </p>
                        <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {[
                                ['Signed by both', `${record.signed} of ${record.items}`],
                                ['Sessions', String(record.sessions)],
                                ['Hours', String(record.hours)],
                                ['Milestones done', String(record.milestones)],
                            ].map(([k, v]) => (
                                <div key={k} className="bg-muted/60 rounded-xl px-3 py-2.5">
                                    <dd className="text-xl font-bold tabular-nums">{v}</dd>
                                    <dt className="text-muted-foreground text-xs">{k}</dt>
                                </div>
                            ))}
                        </dl>
                        <p className="text-muted-foreground text-xs break-all">
                            Code {code} · fingerprint {record.fingerprint}. Amounts, bank and contact details are only in the PDF held by the team and
                            mentor.
                        </p>
                    </div>
                ) : (
                    <div className="bg-card space-y-2 rounded-3xl border p-6 text-center">
                        <ShieldAlert aria-hidden="true" className="mx-auto size-8 text-red-700 dark:text-red-300" />
                        <h1 className="text-xl font-semibold">No record with code {code}</h1>
                        <p className="text-muted-foreground text-sm">
                            Check the code on the PDF. If it was typed in, letters and numbers must match exactly.
                        </p>
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
