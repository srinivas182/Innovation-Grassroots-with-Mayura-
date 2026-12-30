import { router, useForm } from '@inertiajs/react';
import { Award, Check, Download, FileCheck2, PenLine, Plus, QrCode } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Ring, StatTiles } from '@/components/ux/charts';
import { type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';
import { cn } from '@/lib/utils';

type Signer = { name: string; at: string; current: boolean } | null;
interface Item {
    key: string;
    group: string;
    title: string;
    statement: string;
    signable: boolean;
    team: Signer;
    mentor: Signer;
    note: string | null;
    complete: boolean;
    needsPrototype?: boolean;
}
interface Props extends WorkspaceFrame {
    side: 'team' | 'mentor' | null;
    groups: Record<string, string>;
    items: Item[];
    summary: { items: number; signed: number; sessions: number; hours: number; milestones: number };
    records: { code: string; issuedAt: string; signed: number; items: number; checkUrl: string }[];
    certificates: { type: string; label: string; title: string; holder: string; code: string; issuedAt: string; mine: boolean }[];
    acceptance: string | null;
}

/** S42–S43 The signed evidence of the mentorship, item by item, and the Mentorship Record PDF with a QR check. */
export default function Record({ side, groups, items, summary, records, certificates, acceptance, ...frame }: Props) {
    const percent = summary.items ? Math.round((summary.signed / summary.items) * 100) : 0;

    return (
        <WorkspaceShell frame={frame} title="Record">
            <section className="bg-card space-y-3 rounded-2xl border p-4 md:flex md:items-center md:gap-4 md:space-y-0 md:p-5">
                <div className="flex min-w-0 flex-1 items-center gap-4">
                    <Ring percent={percent} size={64} label="Items signed by both" />
                    <div className="min-w-0 flex-1">
                        <h2 className="font-semibold">Mentorship Record</h2>
                        <p className="text-muted-foreground text-sm">
                            {summary.signed} of {summary.items} items signed by both of you. The PDF has every item, who signed it and when, and a QR
                            code anyone can scan to check it.
                        </p>
                    </div>
                </div>
                {side && (
                    <Button className="w-full md:w-auto" onClick={() => router.post(route('mentorship.workspace.record.issue', frame.team.slug))}>
                        <Download className="size-4" /> Download the record
                    </Button>
                )}
            </section>

            {/* S53 Minutes 28 Dec: each project document on its own, or all of them in one ZIP. */}
            <section className="bg-card space-y-3 rounded-2xl border p-4" aria-labelledby="downloads">
                <div>
                    <h2 id="downloads" className="font-semibold">
                        Download project documents
                    </h2>
                    <p className="text-muted-foreground text-sm">Bank details are never included.</p>
                </div>
                <div className="grid gap-2 sm:grid-cols-3">
                    {[
                        ['agreement', 'Project agreement', 'PDF with both signatures'],
                        ['plan', 'Project plan', 'PDF: milestones, tasks, dates'],
                        ['everything', 'Everything (ZIP)', 'Agreement, plan, sessions, records, files, receipts'],
                    ].map(([key, label, hint]) => (
                        <a
                            key={key}
                            href={route(`mentorship.workspace.record.${key}`, frame.team.slug)}
                            className="hover:bg-muted flex min-h-14 items-start gap-2 rounded-xl border p-3 text-sm"
                        >
                            <Download aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-[#0b5f46] dark:text-emerald-200" />
                            <span>
                                <span className="block font-medium">{label}</span>
                                <span className="text-muted-foreground block text-xs">{hint}</span>
                            </span>
                        </a>
                    ))}
                </div>
            </section>

            <StatTiles
                items={[
                    { label: 'Sessions', value: String(summary.sessions) },
                    { label: 'Hours', value: String(summary.hours) },
                    { label: 'Milestones done', value: String(summary.milestones) },
                ]}
            />

            {Object.entries(groups).map(([g, label]) => {
                const list = items.filter((i) => i.group === g);
                if (list.length === 0) return null;
                return (
                    <section key={g} id={g} className="scroll-mt-20 space-y-2" aria-labelledby={`g-${g}`}>
                        <h2 id={`g-${g}`} className="font-semibold">
                            {label}
                        </h2>
                        <ul className="space-y-2">
                            {list.map((i) => (
                                <ItemCard key={i.key} item={i} side={side} slug={frame.team.slug} />
                            ))}
                        </ul>
                    </section>
                );
            })}

            {/* S47 Certificates of the journey: each has a code anyone can check. */}
            <section className="space-y-2" aria-labelledby="certs">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="certs" className="font-semibold">
                        Certificates
                    </h2>
                    {acceptance && (
                        <a
                            className="inline-flex min-h-10 items-center gap-1 text-sm font-medium text-[#0b5f46] underline dark:text-emerald-200"
                            href={acceptance}
                        >
                            <Download aria-hidden="true" className="size-4" /> Acceptance certificate (PDF)
                        </a>
                    )}
                </div>
                {certificates.length === 0 ? (
                    <p className="text-muted-foreground bg-card rounded-2xl border p-4 text-sm">
                        Certificates appear here as you go: profile complete, mentor onboarding, mentorship accepted, each milestone, prototype
                        complete and the move to Venture Builder.
                    </p>
                ) : (
                    <>
                        {/* Issues 24 Dec: your own certificates first, in your name; then the team's and the mentor's, each named. */}
                        {[
                            { key: 'mine', title: 'Yours', list: certificates.filter((c) => c.mine) },
                            { key: 'others', title: 'The team and mentor', list: certificates.filter((c) => !c.mine) },
                        ]
                            .filter((g) => g.list.length > 0)
                            .map((g) => (
                                <div key={g.key} className="space-y-1.5">
                                    <h3 className="text-muted-foreground text-xs font-semibold">{g.title}</h3>
                                    <ul className="bg-card divide-y rounded-2xl border text-sm">
                                        {g.list.map((c) => (
                                            <li key={c.code} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5">
                                                <Award aria-hidden="true" className="size-4 shrink-0 text-[#b45309] dark:text-amber-300" />
                                                <span className="min-w-0 flex-1">
                                                    <span className="block font-medium">
                                                        {c.label}
                                                        {!c.mine && <span className="text-muted-foreground font-normal"> · {c.holder}</span>}
                                                    </span>
                                                    <span className="text-muted-foreground block text-xs">
                                                        {c.mine ? `In your name, ${c.holder}` : `In ${c.holder}'s name`} · {c.issuedAt} · {c.title}
                                                    </span>
                                                </span>
                                                <a
                                                    className="inline-flex min-h-10 items-center text-xs font-medium text-[#0b5f46] underline dark:text-emerald-200"
                                                    href={`/certificates/${c.code}`}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    aria-label={`Open ${c.label} for ${c.holder}`}
                                                >
                                                    Open <span className="ml-1 font-mono">{c.code}</span>
                                                </a>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                    </>
                )}
            </section>

            {records.length > 0 && (
                <section className="space-y-2" aria-labelledby="issued">
                    <h2 id="issued" className="font-semibold">
                        Records issued
                    </h2>
                    <ul className="bg-card divide-y rounded-2xl border text-sm">
                        {records.map((r) => (
                            <li key={r.code} className="flex flex-wrap items-center gap-3 px-4 py-2.5">
                                <FileCheck2 aria-hidden="true" className="size-4 text-[#0b7f67]" />
                                <span className="min-w-0 flex-1">
                                    {r.issuedAt} · {r.signed}/{r.items} signed · code <span className="font-mono">{r.code}</span>
                                </span>
                                <a
                                    className="inline-flex min-h-10 items-center gap-1 font-medium text-[#0b5f46] underline dark:text-emerald-200"
                                    href={`/teams/${frame.team.slug}/workspace/record/${r.code}`}
                                >
                                    <Download aria-hidden="true" className="size-4" /> PDF
                                </a>
                                <a
                                    className="inline-flex min-h-10 items-center gap-1 font-medium text-[#0b5f46] underline dark:text-emerald-200"
                                    href={r.checkUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <QrCode aria-hidden="true" className="size-4" /> Check
                                </a>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </WorkspaceShell>
    );
}

function SignedBy({ who, s }: { who: string; s: Signer }) {
    return (
        <span className={cn('inline-flex items-center gap-1 text-xs', s?.current ? 'text-[#0b5f46] dark:text-emerald-200' : 'text-muted-foreground')}>
            {s?.current ? <Check aria-hidden="true" className="size-3.5" /> : <PenLine aria-hidden="true" className="size-3.5" />}
            {who}: {s ? `${s.name}, ${s.at}${s.current ? '' : ' (before a change)'}` : 'not signed yet'}
        </span>
    );
}

function ItemCard({ item: i, side, slug }: { item: Item; side: Props['side']; slug: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ item: string; confirm: boolean }>({ item: i.key, confirm: false });
    const mine = side ? i[side] : null;
    const canSign = i.signable && side !== null && !mine?.current;
    const investment = i.key.startsWith('investment:');

    return (
        <li className={cn('bg-card rounded-2xl border p-3', canSign && 'border-[#E8A33D]')}>
            <button type="button" className="flex w-full items-start gap-3 text-left" onClick={() => setOpen(!open)} aria-expanded={open}>
                <span
                    className={cn(
                        'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full',
                        i.complete ? 'bg-[#0b7f67] text-white' : 'bg-muted',
                    )}
                    aria-label={i.complete ? 'Signed by both' : 'Not complete'}
                >
                    {i.complete && <Check className="size-4" aria-hidden="true" />}
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block text-sm font-medium">{i.title}</span>
                    <span className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                        {!investment && <SignedBy who="Team" s={i.team} />}
                        <SignedBy who="Mentor" s={i.mentor} />
                    </span>
                    {i.note && <span className="text-muted-foreground mt-1 block text-xs">{i.note}</span>}
                </span>
            </button>
            {/* S58 Issues 30 Dec: the team adds its prototype right here; the mentor sees who it is waiting for. */}
            {i.needsPrototype && side === 'team' && <PrototypeForm slug={slug} />}
            {(open || canSign) && (
                <div className="mt-3 space-y-2 border-t pt-3">
                    <p className="bg-muted/50 rounded-xl p-3 text-sm whitespace-pre-line">{i.statement}</p>
                    {canSign && (
                        <form
                            className="space-y-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(route('mentorship.workspace.record.sign', slug), { preserveScroll: true });
                            }}
                        >
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1 size-4"
                                    checked={form.data.confirm}
                                    onChange={(e) => form.setData('confirm', e.target.checked)}
                                />
                                I have read this and it is correct.
                            </label>
                            <InputError message={form.errors.confirm} />
                            <Button type="submit" size="sm" disabled={!form.data.confirm || form.processing}>
                                <PenLine className="size-4" /> Sign
                            </Button>
                        </form>
                    )}
                </div>
            )}
        </li>
    );
}

const LEVELS: [number, string][] = [
    [3, 'Working prototype: it does the main job'],
    [4, 'Tested with real users'],
    [5, 'Used by paying customers'],
];

/** S58 The team records its working prototype so both sides can sign "Prototype complete". */
function PrototypeForm({ slug }: { slug: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ level: number; users_tested: number | ''; summary: string; media_url: string }>({
        level: 3,
        users_tested: '',
        summary: '',
        media_url: '',
    });
    if (!open) {
        return (
            <div className="mt-3 flex flex-wrap items-center gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                <span className="min-w-0 flex-1">Add your working prototype here. Then you and your mentor both sign it.</span>
                <Button size="sm" onClick={() => setOpen(true)}>
                    <Plus className="size-4" /> Add your prototype
                </Button>
            </div>
        );
    }
    return (
        <form
            className="mt-3 space-y-3 border-t pt-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('mentorship.workspace.record.prototype', slug), { preserveScroll: true, onSuccess: () => setOpen(false) });
            }}
        >
            <fieldset className="space-y-1.5">
                <legend className="text-sm font-medium">How far has it come?</legend>
                {LEVELS.map(([value, text]) => (
                    <label key={value} className="flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="radio"
                            name="level"
                            className="size-4"
                            checked={form.data.level === value}
                            onChange={() => form.setData('level', value)}
                        />
                        {text}
                    </label>
                ))}
                <InputError message={form.errors.level} />
            </fieldset>
            <div className="grid gap-1.5">
                <Label htmlFor="proto-summary">What did you build, and what did you learn?</Label>
                <Textarea
                    id="proto-summary"
                    rows={3}
                    value={form.data.summary}
                    onChange={(e) => form.setData('summary', e.target.value)}
                    placeholder="e.g. A solar water pump that fills 200 litres a day. Farmers asked for a stronger hose."
                />
                <InputError message={form.errors.summary} />
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="proto-users">People who tried it</Label>
                    <Input
                        id="proto-users"
                        type="number"
                        min={0}
                        inputMode="numeric"
                        value={form.data.users_tested}
                        onChange={(e) => form.setData('users_tested', e.target.value === '' ? '' : Number(e.target.value))}
                    />
                    <InputError message={form.errors.users_tested} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="proto-link">Photo or video link (optional)</Label>
                    <Input
                        id="proto-link"
                        type="url"
                        placeholder="https://"
                        value={form.data.media_url}
                        onChange={(e) => form.setData('media_url', e.target.value)}
                    />
                    <InputError message={form.errors.media_url} />
                </div>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    Add the prototype
                </Button>
                <Button type="button" size="sm" variant="ghost" onClick={() => setOpen(false)}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}
