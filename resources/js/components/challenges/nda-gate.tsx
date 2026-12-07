import { router } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

import { Button } from '@/components/ui/button';

/** Organisation admins and judges accept the challenge NDA before seeing entries. */
export function NdaGate({ slug, text }: { slug: string; text: string | null }) {
    return (
        <section className="bg-card space-y-3 rounded-xl border p-4">
            <h2 className="flex items-center gap-2 font-semibold">
                <ShieldCheck className="text-emerald size-5" /> Confidentiality agreement
            </h2>
            <p className="text-sm">
                Entries to this challenge are protected. Accept the terms below to see them. Your acceptance is recorded with the time.
            </p>
            {text && <p className="bg-muted rounded-md p-3 text-sm whitespace-pre-line">{text}</p>}
            <Button onClick={() => router.post(route('ecosystem.challenges.nda', slug), {}, { preserveScroll: true })}>I accept</Button>
        </section>
    );
}
