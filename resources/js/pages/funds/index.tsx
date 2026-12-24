import { Head, Link, router, useForm } from '@inertiajs/react';
import { HandCoins, ShieldAlert } from 'lucide-react';
import { useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

interface FundRow {
    id: number;
    name: string;
    funder: string;
    kind: 'organisation' | 'individual';
    status: string;
    pledged: number;
    spent: number;
    mentors: number;
}
interface Props {
    funds: FundRow[];
    memberships: { id: number; status: 'invited' | 'active'; fund: string; funder: string; purpose: string }[];
    organisations: { id: number; name: string }[];
    isMentor: boolean;
    legal: string;
}

/** S44 Funds: funders see theirs and set one up; mentors see invitations and the fund they work for. */
export default function Funds({ funds, memberships, organisations, isMentor, legal }: Props) {
    const zar = useMoney();
    const [creating, setCreating] = useState(funds.length === 0 && memberships.length === 0);

    return (
        <AppLayout breadcrumbs={[{ title: 'Funds', href: '/funds' }]}>
            <Head title="Funds" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Funds"
                    description="Back a group of mentors and see who spent how much, on which team and for what."
                    actions={
                        !creating && (
                            <Button onClick={() => setCreating(true)}>
                                <HandCoins className="size-4" /> New fund
                            </Button>
                        )
                    }
                />
                <p className="flex gap-2 rounded-2xl bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                    <ShieldAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" /> {legal}
                </p>

                {memberships.length > 0 && (
                    <section className="space-y-2" aria-labelledby="mine">
                        <h2 id="mine" className="font-semibold">
                            {isMentor ? 'Funds you mentor for' : 'Your invitations'}
                        </h2>
                        <ul className="space-y-2">
                            {memberships.map((m) => (
                                <li
                                    key={m.id}
                                    className={cn('bg-card space-y-2 rounded-2xl border p-4 text-sm', m.status === 'invited' && 'border-[#E8A33D]')}
                                >
                                    <p className="font-semibold">
                                        {m.fund} <span className="text-muted-foreground font-normal">· {m.funder}</span>
                                    </p>
                                    <p className="text-muted-foreground">{m.purpose}</p>
                                    {m.status === 'invited' ? (
                                        <>
                                            <p>
                                                If you join, money you spend on teams counts against this fund, and any stake you earn under agreed
                                                terms is held by <strong>{m.funder}</strong>, not by you.
                                            </p>
                                            <div className="flex gap-2">
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(
                                                            route('mentorship.funds.respond', m.id),
                                                            { decision: 'accept' },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    Join the fund
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            route('mentorship.funds.respond', m.id),
                                                            { decision: 'decline' },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    Decline
                                                </Button>
                                            </div>
                                        </>
                                    ) : (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-[#0b5f46] dark:bg-emerald-950/40 dark:text-emerald-200">
                                                You mentor for this fund
                                            </span>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={async () =>
                                                    (await askConfirm('Leave this fund? Spending after today counts as your own money.', {
                                                        destructive: true,
                                                    })) &&
                                                    router.post(
                                                        route('mentorship.funds.respond', m.id),
                                                        { decision: 'leave' },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                Leave
                                            </Button>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {creating && <NewFund organisations={organisations} onCancel={() => setCreating(false)} />}

                {funds.length > 0 ? (
                    <section className="space-y-2" aria-labelledby="yours">
                        <h2 id="yours" className="font-semibold">
                            Funds you manage
                        </h2>
                        <ul className="bg-card divide-y rounded-2xl border">
                            {funds.map((f) => (
                                <li key={f.id}>
                                    <Link
                                        href={`/funds/${f.id}`}
                                        className="hover:bg-muted/50 flex min-h-16 flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-sm"
                                    >
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold">{f.name}</span>
                                            <span className="text-muted-foreground block text-xs">
                                                {f.funder} · {f.mentors} {f.mentors === 1 ? 'mentor' : 'mentors'}
                                                {f.status === 'closed' && ' · closed'}
                                            </span>
                                        </span>
                                        <span className="text-right tabular-nums">
                                            <span className="block font-semibold">{zar(f.spent)}</span>
                                            <span className="text-muted-foreground block text-xs">of {zar(f.pledged)}</span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                ) : (
                    !creating &&
                    memberships.length === 0 && (
                        <EmptyState
                            icon={HandCoins}
                            title="No funds yet"
                            description="Set up a fund to back mentors from your organisation, a department or your own pocket."
                            action={<Button onClick={() => setCreating(true)}>New fund</Button>}
                        />
                    )
                )}
            </div>
        </AppLayout>
    );
}

function NewFund({ organisations, onCancel }: { organisations: Props['organisations']; onCancel: () => void }) {
    const form = useForm({
        funder_kind: organisations.length > 0 ? 'organisation' : 'individual',
        organisation_id: organisations[0]?.id ?? ('' as number | ''),
        department: '',
        name: '',
        purpose: '',
        pledged: '',
    });

    return (
        <form
            className="bg-card space-y-4 rounded-2xl border p-4 md:p-5"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('mentorship.funds.store'));
            }}
        >
            <h2 className="font-semibold">New fund</h2>
            <fieldset className="grid gap-2 sm:grid-cols-2">
                <legend className="mb-1 text-sm font-medium">Who funds it?</legend>
                {[
                    ['organisation', 'An organisation or department', 'Any stake is held in its name.'],
                    ['individual', 'Me, personally', 'Any stake is held in your name, not the mentors’.'],
                ].map(([value, label, hint]) => (
                    <label
                        key={value}
                        className={cn(
                            'flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm',
                            form.data.funder_kind === value && 'border-[#0b7f67] ring-1 ring-[#0b7f67]',
                            value === 'organisation' && organisations.length === 0 && 'opacity-60',
                        )}
                    >
                        <input
                            type="radio"
                            className="mt-1 size-4"
                            disabled={value === 'organisation' && organisations.length === 0}
                            checked={form.data.funder_kind === value}
                            onChange={() => form.setData('funder_kind', value)}
                        />
                        <span>
                            <span className="block font-medium">{label}</span>
                            <span className="text-muted-foreground block text-xs">
                                {value === 'organisation' && organisations.length === 0 ? 'You are not an admin of an organisation.' : hint}
                            </span>
                        </span>
                    </label>
                ))}
            </fieldset>
            {form.data.funder_kind === 'organisation' && (
                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="space-y-1">
                        <Label htmlFor="org">Organisation</Label>
                        <select
                            id="org"
                            className="border-input bg-background h-11 w-full rounded-md border px-3 text-sm"
                            value={form.data.organisation_id}
                            onChange={(e) => form.setData('organisation_id', Number(e.target.value))}
                        >
                            {organisations.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.organisation_id} />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="dept">Department (optional)</Label>
                        <Input
                            id="dept"
                            value={form.data.department}
                            placeholder="Enterprise development"
                            onChange={(e) => form.setData('department', e.target.value)}
                        />
                    </div>
                </div>
            )}
            <div className="space-y-1">
                <Label htmlFor="fname">Name of the fund</Label>
                <Input
                    id="fname"
                    value={form.data.name}
                    placeholder="Township prototypes 2027"
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <InputError message={form.errors.name} />
            </div>
            <div className="space-y-1">
                <Label htmlFor="purpose">What it pays for</Label>
                <Textarea
                    id="purpose"
                    rows={2}
                    value={form.data.purpose}
                    placeholder="Prototype parts and testing for teams in Gauteng"
                    onChange={(e) => form.setData('purpose', e.target.value)}
                />
                <InputError message={form.errors.purpose} />
            </div>
            <div className="space-y-1">
                <Label htmlFor="pledged">Amount set aside (R)</Label>
                <Input
                    id="pledged"
                    type="number"
                    inputMode="numeric"
                    min={0}
                    value={form.data.pledged}
                    onChange={(e) => form.setData('pledged', e.target.value)}
                />
                <InputError message={form.errors.pledged} />
            </div>
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    Create the fund
                </Button>
                <Button type="button" variant="ghost" onClick={onCancel}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}
