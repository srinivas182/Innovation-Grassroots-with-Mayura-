import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BadgeCheck, FolderLock, Send, Sparkles, Star } from 'lucide-react';

import { AiDraft } from '@/components/ai/ai-draft';
import { Button } from '@/components/ui/button';
import { type Listing, ListingCard } from '@/components/ventures/listing-card';
import AppLayout from '@/layouts/app-layout';

interface Props {
    slug: string;
    listing: Listing;
    watching: boolean;
    conflicts: string[];
    linked: boolean;
    dataRoom: { canOpen: boolean; locked: string | null; ndaRequired: boolean; ndaAccepted: boolean; documents: number | null };
    summary: { id: number; text: string; at: string | null; kept: boolean } | null;
    workspace: string;
    /** S54 The team sent this pitch to you. */
    introduction?: { message: string | null; sentOn: string | null } | null;
    certificate?: { url: string; issuedOn: string } | null;
}

/** S5-C1 Pitch detail for investors, with the data room and the AI summary (S5-C2). */
export default function Pitch({ slug, listing, watching, conflicts, dataRoom, summary, workspace, introduction, certificate }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pitches', href: '/investor/pitches' },
                { title: listing.name, href: `/investor/pitches/${slug}` },
            ]}
        >
            <Head title={listing.name} />
            <div className="mx-auto grid w-full max-w-6xl gap-6 p-4 md:p-6 lg:grid-cols-[1fr_20rem]">
                <div className="min-w-0 space-y-4">
                    {conflicts.length > 0 && (
                        <div
                            role="note"
                            className="flex gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300"
                        >
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                            <div>
                                <p className="font-medium">Possible conflict of interest</p>
                                <ul className="list-disc pl-4">
                                    {conflicts.map((c) => (
                                        <li key={c}>{c}</li>
                                    ))}
                                </ul>
                            </div>
                        </div>
                    )}
                    {introduction && (
                        <div
                            role="note"
                            className="flex gap-3 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-100"
                        >
                            <Send className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            <div className="space-y-1">
                                <p className="font-medium">The team sent you this pitch{introduction.sentOn && ` on ${introduction.sentOn}`}</p>
                                {introduction.message && <p>“{introduction.message}”</p>}
                                <p className="text-xs">
                                    Say if you are interested or not under “Questions, meetings and decision”. Your contact details are not shared.
                                </p>
                            </div>
                        </div>
                    )}
                    {certificate && (
                        <a
                            href={certificate.url}
                            className="inline-flex items-center gap-1.5 rounded-full border border-emerald-300 px-3 py-1 text-xs font-medium text-emerald-900 hover:underline dark:text-emerald-100"
                        >
                            <BadgeCheck className="size-3.5" aria-hidden="true" /> Venture Builder certified on {certificate.issuedOn}: check it
                        </a>
                    )}
                    <ListingCard listing={listing} />
                </div>
                <aside className="space-y-4">
                    <Button asChild className="w-full">
                        <Link href={workspace}>Questions, meetings and decision</Link>
                    </Button>
                    <Button
                        className="w-full"
                        variant={watching ? 'secondary' : 'outline'}
                        aria-pressed={watching}
                        onClick={() => router.post(route('investing.pitches.watch', slug), {}, { preserveScroll: true })}
                    >
                        <Star className={watching ? 'fill-amber-400 text-amber-500' : ''} />
                        {watching ? 'On your watchlist' : 'Add to watchlist'}
                    </Button>

                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <FolderLock className="size-4" /> Data room
                        </h2>
                        {!dataRoom.canOpen ? (
                            <>
                                <p className="text-muted-foreground">{dataRoom.locked}</p>
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/investor/membership">See the member plan</Link>
                                </Button>
                            </>
                        ) : (
                            <>
                                <p className="text-muted-foreground">
                                    {dataRoom.ndaRequired && !dataRoom.ndaAccepted
                                        ? 'The founders ask you to sign an NDA first. You confirm it with a code sent to your phone.'
                                        : `${dataRoom.documents ?? 0} documents. Every download carries your name, email and the time.`}
                                </p>
                                {/* QA E2E-31 The NDA status is always stated. */}
                                <p className="text-xs">
                                    {dataRoom.ndaRequired
                                        ? dataRoom.ndaAccepted
                                            ? 'NDA: signed by you.'
                                            : 'NDA: required, not signed yet.'
                                        : 'NDA: not required by these founders.'}
                                </p>
                                <Button asChild size="sm">
                                    <Link href={route('investing.pitches.data-room', slug)}>
                                        {dataRoom.ndaRequired && !dataRoom.ndaAccepted ? 'Sign the NDA' : 'Open the data room'}
                                    </Link>
                                </Button>
                            </>
                        )}
                    </section>

                    {dataRoom.canOpen && (
                        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                            <h2 className="flex items-center gap-2 font-semibold">
                                <Sparkles className="size-4" /> Summary and questions to ask
                            </h2>
                            {summary ? (
                                <>
                                    <AiDraft
                                        key={summary.id}
                                        id={summary.id}
                                        text={summary.text}
                                        kept={summary.kept}
                                        label={`Written by AI for you only${summary.at ? ` on ${summary.at}` : ''}. Check it against the documents and edit it. It is not investment advice.`}
                                    />
                                    <div className="flex gap-2">
                                        <Button size="sm" variant="outline" onClick={() => router.post(route('investing.pitches.summary', slug))}>
                                            Write again
                                        </Button>
                                    </div>
                                </>
                            ) : (
                                <>
                                    <p className="text-muted-foreground">
                                        AI reads the pitch, the due-diligence summary and the list of documents, then suggests questions for the
                                        founders. Only you see it.
                                    </p>
                                    <Button size="sm" variant="outline" onClick={() => router.post(route('investing.pitches.summary', slug))}>
                                        Write a summary
                                    </Button>
                                </>
                            )}
                        </section>
                    )}
                </aside>
            </div>
        </AppLayout>
    );
}
