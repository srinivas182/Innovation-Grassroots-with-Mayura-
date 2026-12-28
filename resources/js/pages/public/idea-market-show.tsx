import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Lock } from 'lucide-react';

import { categoryLook, type IdeaCardData, rand } from '@/components/ideas/idea-card';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

/** S55 A public teaser: what it is and the problem it solves. The full idea and the seller stay private. */
export default function IdeaMarketShow({
    idea,
    protection,
    signedIn,
}: {
    idea: IdeaCardData & { problem: string | null; fingerprint: string | null; interviews: number };
    protection: string;
    signedIn: boolean;
}) {
    const [Icon, tone] = categoryLook(idea.sectorSlug);

    return (
        <PublicLayout>
            <Head title={idea.title} />
            <div className="mx-auto max-w-3xl space-y-6 px-4 py-10">
                <Link href="/idea-market" className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline">
                    <ArrowLeft className="size-4" aria-hidden="true" /> All ideas
                </Link>
                <div className={cn('inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm font-medium', tone)}>
                    <Icon className="size-4" aria-hidden="true" /> {idea.sector} · {idea.kind === 'prototype' ? 'Prototype' : 'Idea'}
                    {idea.prototypeChecked && ' · checked by HQ'}
                </div>
                <h1 className="font-display text-3xl font-semibold md:text-4xl">{idea.title}</h1>
                <p className="text-lg">{idea.teaser}</p>
                {idea.problem && (
                    <div className="space-y-1">
                        <h2 className="font-semibold">The problem it solves</h2>
                        <p className="text-muted-foreground">{idea.problem}</p>
                    </div>
                )}
                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[
                        ['Price', rand(idea.askingPrice)],
                        ['Offered as', idea.deal],
                        ['Readiness', idea.readiness],
                        ['Registered', idea.registeredOn ?? '—'],
                    ].map(([k, v]) => (
                        <div key={k} className="bg-card rounded-xl border p-3">
                            <dt className="text-muted-foreground text-xs">{k}</dt>
                            <dd className="text-sm font-medium">{v}</dd>
                        </div>
                    ))}
                </dl>
                <div className="space-y-3 rounded-2xl border border-dashed p-5">
                    <p className="flex items-center gap-2 font-semibold">
                        <Lock className="size-4" aria-hidden="true" /> The full idea is private
                    </p>
                    <p className="text-muted-foreground text-sm">
                        Sign in and sign a one-time non-disclosure agreement to read how it works and make an offer.
                    </p>
                    <Button asChild>
                        <Link href={signedIn ? `/idea-bank/${idea.slug}` : '/register'}>
                            {signedIn ? 'Unlock in the Idea Bank' : 'Join free to unlock'}
                        </Link>
                    </Button>
                </div>
                <p className="text-muted-foreground text-xs">{protection}</p>
            </div>
        </PublicLayout>
    );
}
