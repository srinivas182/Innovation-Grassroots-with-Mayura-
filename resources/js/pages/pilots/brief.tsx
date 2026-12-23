import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { BriefCard, type BriefCardData } from '@/components/pilots/brief-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Application {
    id: number;
    name: string;
    slug: string | null;
    proposal: string | null;
    status: string;
    statusLabel: string;
    supplierReady: boolean;
    appliedOn: string | null;
}

interface Props {
    brief: BriefCardData & { problem: string; success: string; published: boolean };
    isAdmin: boolean;
    ventures: { id: number; name: string; supplierReady: boolean; applied: boolean }[];
    applications: Application[];
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S5-D1 A pilot brief: ventures apply; the organisation chooses. */
export default function Brief({ brief, isAdmin, ventures, applications }: Props) {
    const open = ventures.filter((v) => !v.applied);
    const form = useForm({ venture_id: open[0]?.id ?? '', proposal: '' });
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pilots', href: '/pilots' },
                { title: brief.title, href: `/pilots/briefs/${brief.slug}` },
            ]}
        >
            <Head title={brief.title} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <BriefCard brief={brief} />
                {isAdmin && !brief.published && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        <span className="flex-1">This brief is a draft. Ventures cannot see it yet.</span>
                        <Button size="sm" onClick={() => router.post(route('ecosystem.pilots.publish', brief.slug))}>
                            Publish
                        </Button>
                    </div>
                )}
                <section className="space-y-1">
                    <h2 className="font-semibold">The problem</h2>
                    <p className="text-sm whitespace-pre-line">{brief.problem}</p>
                </section>
                <section className="space-y-1">
                    <h2 className="font-semibold">What success looks like</h2>
                    <p className="text-sm whitespace-pre-line">{brief.success}</p>
                </section>

                {isAdmin ? (
                    <section className="space-y-3">
                        <h2 className="font-semibold">Applications ({applications.length})</h2>
                        {applications.length === 0 && <p className="text-muted-foreground text-sm">No applications yet.</p>}
                        {applications.map((a) => (
                            <article key={a.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="flex-1 font-semibold">{a.name}</p>
                                    {a.supplierReady && <Badge variant="success">Supplier ready</Badge>}
                                    <Badge variant="neutral">{a.statusLabel}</Badge>
                                </div>
                                {a.proposal && <p className="whitespace-pre-line">{a.proposal}</p>}
                                <div className="flex flex-wrap gap-2">
                                    {a.status === 'applied' && (
                                        <>
                                            <Button
                                                size="sm"
                                                onClick={() => router.post(route('ecosystem.pilots.decide', a.id), { decision: 'select' })}
                                            >
                                                Select for the pilot
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => router.post(route('ecosystem.pilots.decide', a.id), { decision: 'decline' })}
                                            >
                                                Not this time
                                            </Button>
                                        </>
                                    )}
                                    {a.status === 'running' && (
                                        <Button asChild size="sm" variant="outline">
                                            <Link href={`/pilots/${a.id}`}>Open the pilot</Link>
                                        </Button>
                                    )}
                                </div>
                            </article>
                        ))}
                    </section>
                ) : (
                    brief.open && (
                        <section className="bg-card space-y-3 rounded-xl border p-4">
                            <h2 className="font-semibold">Apply</h2>
                            {/* QA E2E-21 A clear confirmation after sending. */}
                            {flash?.status === 'pilot-applied' && (
                                <p
                                    role="status"
                                    className="rounded-lg bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950/40 dark:text-green-300"
                                >
                                    Application sent. The organisation has been told and will let you know; you can follow it under Pilots.
                                </p>
                            )}
                            {ventures.length === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    You apply as a venture. <Link href="/ventures/create">Create your venture</Link> first.
                                </p>
                            ) : open.length === 0 ? (
                                <p className="text-sm">You have applied. The organisation will let you know.</p>
                            ) : (
                                <>
                                    <label className="block space-y-1 text-sm">
                                        <span>Venture</span>
                                        <select
                                            className={selectClass}
                                            value={form.data.venture_id}
                                            onChange={(e) => form.setData('venture_id', Number(e.target.value))}
                                        >
                                            {open.map((v) => (
                                                <option key={v.id} value={v.id}>
                                                    {v.name}
                                                    {v.supplierReady ? ' (supplier ready)' : ''}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.venture_id} />
                                    </label>
                                    <label className="block space-y-1 text-sm">
                                        <span>How would you run the pilot? What would you deliver, by when?</span>
                                        <Textarea rows={6} value={form.data.proposal} onChange={(e) => form.setData('proposal', e.target.value)} />
                                        <InputError message={form.errors.proposal} />
                                    </label>
                                    <p className="text-muted-foreground text-xs">
                                        Organisations prefer suppliers with a complete supplier pack (tax PIN, B-BBEE, CSD and more).
                                    </p>
                                    <Button
                                        disabled={form.processing}
                                        onClick={() =>
                                            form.post(route('ecosystem.pilots.apply', brief.slug), {
                                                preserveScroll: true,
                                                onSuccess: () => form.reset('proposal'),
                                            })
                                        }
                                    >
                                        Send application
                                    </Button>
                                </>
                            )}
                        </section>
                    )
                )}
            </div>
        </AppLayout>
    );
}
