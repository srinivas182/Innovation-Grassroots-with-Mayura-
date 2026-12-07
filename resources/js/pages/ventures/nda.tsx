import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

export default function Nda({ venture, ndaText, accepted }: { venture: { slug: string; name: string }; ndaText: string; accepted: boolean }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [agree, setAgree] = useState(false);

    return (
        <AppLayout breadcrumbs={[{ title: venture.name, href: `/ventures/${venture.slug}/nda` }]}>
            <Head title={`NDA · ${venture.name}`} />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Confidentiality"
                    title={`${venture.name} data room`}
                    description="The founders ask you to accept this agreement before opening their documents."
                />
                <div className="bg-card rounded-xl border p-4 text-sm whitespace-pre-line">{ndaText}</div>
                {accepted ? (
                    <p className="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">
                        You have accepted this NDA. Go back and open the document again.
                    </p>
                ) : (
                    <>
                        <label className="flex items-start gap-3 text-sm">
                            <Checkbox className="mt-0.5" checked={agree} onCheckedChange={(v) => setAgree(v === true)} aria-label="I accept" />I have
                            read and accept this confidentiality agreement.
                        </label>
                        <InputError message={errors.agree} />
                        <Button disabled={!agree} onClick={() => router.post(route('ventures.nda.accept', venture.slug), { agree: true })}>
                            Accept and continue
                        </Button>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
