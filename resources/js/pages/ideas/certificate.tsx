import { Head } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';

/** S8-C1 Certificate of registration: the fingerprint and time, never the idea itself. */
export default function IdeaCertificate({
    idea,
    verifyUrl,
}: {
    idea: { title: string; owner: string; fingerprint: string; registeredAt: string };
    verifyUrl: string;
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Certificate of registration', href: '#' }]}>
            <Head title="Certificate of registration" />
            <div className="mx-auto w-full max-w-2xl p-4 md:p-6">
                <article className="bg-card space-y-4 rounded-xl border p-8 text-center">
                    <p className="text-primary text-xs font-semibold tracking-widest uppercase">Grassroots Enterprise Idea Bank</p>
                    <h1 className="font-display text-3xl font-semibold">Certificate of registration</h1>
                    <p>
                        <strong>{idea.title}</strong> was registered by <strong>{idea.owner}</strong> on {idea.registeredAt}.
                    </p>
                    <p className="text-sm">SHA-256 fingerprint of the registered text:</p>
                    <p className="font-mono text-xs break-all">{idea.fingerprint}</p>
                    <p className="text-muted-foreground text-xs">
                        Anyone can check this fingerprint at {verifyUrl}. The fingerprint proves what was registered and when; it does not reveal the
                        idea.
                    </p>
                    <Button variant="outline" onClick={() => window.print()}>
                        Print
                    </Button>
                </article>
            </div>
        </AppLayout>
    );
}
