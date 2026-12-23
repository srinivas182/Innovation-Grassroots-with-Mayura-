import { Head } from '@inertiajs/react';
import { Award, ShieldAlert } from 'lucide-react';

import AppLogoIcon from '@/components/app-logo-icon';
import PublicLayout from '@/layouts/public-layout';

interface Props {
    code: string;
    certificate: { name: string; course: string; issuedAt: string; kind: string; issuer: string; subject: string | null; revoked: boolean } | null;
}

export default function CertificateCheck({ code, certificate }: Props) {
    return (
        <PublicLayout>
            <Head title={certificate ? `${certificate.kind} · ${certificate.course}` : 'Certificate not found'}>
                <meta name="robots" content="noindex" />
            </Head>
            <div className="mx-auto max-w-2xl px-4 py-10 md:py-16">
                {certificate ? (
                    <div className="relative overflow-hidden rounded-3xl border-2 border-[#0B1B2B] bg-white p-8 text-center text-[#0B1B2B] shadow-sm md:p-12">
                        <div className="bg-emerald/10 absolute -top-20 -left-20 size-60 rounded-full" aria-hidden />
                        <div className="bg-amber/20 absolute -right-16 -bottom-16 size-48 rounded-full" aria-hidden />
                        <div className="relative space-y-4">
                            <span className="bg-primary mx-auto flex size-12 items-center justify-center rounded-xl">
                                <AppLogoIcon className="size-7 text-white" />
                            </span>
                            <p className="text-xs font-semibold tracking-[0.2em] uppercase">{certificate.kind}</p>
                            <h1 className="font-display text-3xl font-semibold md:text-4xl">{certificate.name}</h1>
                            {certificate.subject && <p className="text-sm text-slate-600 dark:text-slate-200">{certificate.subject}</p>}
                            <p className="text-sm text-slate-600 dark:text-slate-200">
                                {certificate.kind === 'Course certificate' ? 'completed' : 'is recognised for'}
                            </p>
                            <p className="text-xl font-semibold">{certificate.course}</p>
                            <p className="text-sm text-slate-600 dark:text-slate-200">
                                on {certificate.issuedAt} · {certificate.issuer}
                            </p>
                            {certificate.revoked ? (
                                <p className="inline-flex items-center gap-2 rounded-full bg-red-50 px-4 py-2 text-sm font-medium text-red-800 dark:bg-red-950/40 dark:text-red-300">
                                    <ShieldAlert className="size-4" aria-hidden /> Withdrawn · {code}
                                </p>
                            ) : (
                                <p className="inline-flex items-center gap-2 rounded-full bg-green-50 px-4 py-2 text-sm font-medium text-green-800 dark:bg-green-950/40 dark:text-green-300">
                                    <Award className="size-4" aria-hidden /> Verified · {code}
                                </p>
                            )}
                        </div>
                    </div>
                ) : (
                    <div className="flex flex-col items-center gap-3 rounded-2xl border p-10 text-center">
                        <ShieldAlert className="size-10 text-red-600 dark:text-red-300" aria-hidden />
                        <h1 className="text-xl font-semibold">We could not find this certificate</h1>
                        <p className="text-muted-foreground text-sm">Check the code ({code}) and try again.</p>
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
