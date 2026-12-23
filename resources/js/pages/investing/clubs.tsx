import { Head, Link, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';

interface Props {
    clubs: { slug: string; name: string; members: number; open: number }[];
    pooledMoney: string;
    syndicates: boolean;
}

/** S9-C1 My investment clubs, start one or join one (IN-16). */
export default function Clubs({ clubs, pooledMoney, syndicates }: Props) {
    const create = useForm({ name: '', description: '' });
    const join = useForm({ code: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'Investment clubs', href: '/investor/clubs' }]}>
            <Head title="Investment clubs" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Investing"
                    title="Investment clubs"
                    description="Pledge, propose ventures and vote together. Each member invests in their own name."
                />
                <p className="flex items-start gap-2 rounded-xl bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                    <ShieldCheck className="mt-0.5 size-4 shrink-0" aria-hidden /> {pooledMoney}
                </p>
                {clubs.length > 0 && (
                    <ul className="divide-y rounded-xl border text-sm">
                        {clubs.map((c) => (
                            <li key={c.slug} className="flex flex-wrap items-center gap-3 p-3">
                                <Link className="flex-1 font-medium underline" href={`/investor/clubs/${c.slug}`}>
                                    {c.name}
                                </Link>
                                <span className="text-muted-foreground">
                                    {plural(c.members, 'member')} · {plural(c.open, 'open vote')}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                <div className="grid gap-4 md:grid-cols-2">
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Start a club</h2>
                        <label className="block space-y-1">
                            <span>Name</span>
                            <Input value={create.data.name} onChange={(e) => create.setData('name', e.target.value)} />
                            <InputError message={create.errors.name} />
                        </label>
                        <label className="block space-y-1">
                            <span>What the club invests in (optional)</span>
                            <Textarea rows={2} value={create.data.description} onChange={(e) => create.setData('description', e.target.value)} />
                        </label>
                        <Button disabled={create.processing} onClick={() => create.post(route('investing.clubs.store'))}>
                            Start the club
                        </Button>
                    </section>
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Join with a code</h2>
                        <label className="block space-y-1">
                            <span>Invite code from the club chair</span>
                            <Input value={join.data.code} onChange={(e) => join.setData('code', e.target.value)} />
                            <InputError message={join.errors.code} />
                        </label>
                        <Button variant="outline" disabled={join.processing} onClick={() => join.post(route('investing.clubs.join'))}>
                            Join
                        </Button>
                    </section>
                </div>
                {syndicates && (
                    <p className="text-sm">
                        Investing together on one deal?{' '}
                        <Link className="underline" href="/investor/syndicates">
                            See syndicates
                        </Link>
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
