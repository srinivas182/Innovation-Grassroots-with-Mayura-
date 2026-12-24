import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { ReportButton } from '@/components/operations/report-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';
import { type SharedData } from '@/types';

interface Card {
    profileId: number;
    userId: number;
    name: string;
    skills: string[];
    lookingFor: string[];
    commitment: string;
    stage: string;
    pitch: string;
    sectors: string[];
    province: string | null;
}

interface Profile {
    active: boolean;
    skills: string[];
    lookingFor: string[];
    commitment: string;
    stage: string;
    pitch: string;
    sectors: string[];
    province: string | null;
}

interface Props {
    blocked: string | null;
    profile: Profile | null;
    suggestions: (Card & {
        fit: { score: number; theyBring: string[]; youBring: string[]; sectors: string[]; sameProvince: boolean };
        contacted: boolean;
    })[];
    received: (Partial<Card> & { id: number; name: string; message: string; at: string | null })[];
    connections: { id: number; name: string; conversation: number | null }[];
    sent: number;
    filters: { province?: string; skill?: string };
    options: {
        skills: Record<string, string>;
        commitments: Record<string, string>;
        stages: Record<string, string>;
        sectors: string[];
        provinces: { value: string; label: string }[];
    };
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const pretty = (s: string) => label(s);

function Chips({
    value,
    onChange,
    options,
    max,
}: {
    value: string[];
    onChange: (v: string[]) => void;
    options: Record<string, string>;
    max: number;
}) {
    return (
        <div className="flex flex-wrap gap-2">
            {Object.entries(options).map(([k, label]) => {
                const on = value.includes(k);
                return (
                    <button
                        type="button"
                        key={k}
                        aria-pressed={on}
                        onClick={() => onChange(on ? value.filter((x) => x !== k) : value.length < max ? [...value, k] : value)}
                        className={`min-h-9 rounded-full border px-3 text-sm ${on ? 'border-emerald bg-emerald-50 font-medium dark:bg-emerald-950/40' : ''}`}
                    >
                        {label}
                    </button>
                );
            })}
        </div>
    );
}

function ProfileForm({ profile, options }: { profile: Profile | null; options: Props['options'] }) {
    const form = useForm({
        active: profile?.active ?? true,
        skills: profile?.skills ?? [],
        looking_for: profile?.lookingFor ?? [],
        commitment: profile?.commitment ?? 'part_time',
        stage: profile?.stage ?? 'idea',
        pitch: profile?.pitch ?? '',
        sectors: profile?.sectors ?? [],
        province: profile?.province ?? '',
    });

    return (
        <section className="bg-card space-y-4 rounded-xl border p-4 text-sm">
            <h2 className="font-semibold">{profile ? 'Your co-founder profile' : 'Start: tell others what you bring'}</h2>
            <div className="space-y-1">
                <p>Skills you bring (up to 5)</p>
                <Chips value={form.data.skills} onChange={(v) => form.setData('skills', v)} options={options.skills} max={5} />
                <InputError message={form.errors.skills} />
            </div>
            <div className="space-y-1">
                <p>Skills you are looking for in a co-founder (up to 5)</p>
                <Chips value={form.data.looking_for} onChange={(v) => form.setData('looking_for', v)} options={options.skills} max={5} />
                <InputError message={form.errors.looking_for} />
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
                <label className="space-y-1">
                    <span>Where you are</span>
                    <select className={selectClass} value={form.data.stage} onChange={(e) => form.setData('stage', e.target.value)}>
                        {Object.entries(options.stages).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="space-y-1">
                    <span>Time you can give</span>
                    <select className={selectClass} value={form.data.commitment} onChange={(e) => form.setData('commitment', e.target.value)}>
                        {Object.entries(options.commitments).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="space-y-1">
                    <span>Province</span>
                    <select className={selectClass} value={form.data.province} onChange={(e) => form.setData('province', e.target.value)}>
                        <option value="">Not saying</option>
                        {options.provinces.map((p) => (
                            <option key={p.value} value={p.value}>
                                {p.label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <div className="space-y-1">
                <p>Sectors (up to 3)</p>
                <Chips
                    value={form.data.sectors}
                    onChange={(v) => form.setData('sectors', v)}
                    options={Object.fromEntries(options.sectors.map((s) => [s, pretty(s)]))}
                    max={3}
                />
            </div>
            <label className="block space-y-1">
                <span>What are you building, or want to build?</span>
                <Textarea rows={4} value={form.data.pitch} onChange={(e) => form.setData('pitch', e.target.value)} />
                <InputError message={form.errors.pitch} />
            </label>
            <label className="flex items-center gap-2">
                <Checkbox checked={form.data.active} onCheckedChange={(v) => form.setData('active', v === true)} aria-label="Show me to others" />
                Show me to others looking for a co-founder
            </label>
            <Button disabled={form.processing} onClick={() => form.put(route('mentorship.cofounders.save'), { preserveScroll: true })}>
                Save
            </Button>
        </section>
    );
}

function Suggestion({ s, options }: { s: Props['suggestions'][number]; options: Props['options'] }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ message: '' });
    const names = (keys: string[]) => keys.map((k) => options.skills[k] ?? k).join(', ');

    return (
        <article className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <p className="flex-1 font-semibold">{s.name}</p>
                <Badge variant="secondary">{options.stages[s.stage]}</Badge>
                <Badge variant="secondary">{options.commitments[s.commitment]}</Badge>
                {s.province && <Badge variant="secondary">{pretty(s.province)}</Badge>}
            </div>
            <p className="whitespace-pre-line">{s.pitch}</p>
            <ul className="text-muted-foreground space-y-0.5 text-xs">
                {s.fit.theyBring.length > 0 && <li>Brings what you need: {names(s.fit.theyBring)}</li>}
                {s.fit.youBring.length > 0 && <li>Needs what you bring: {names(s.fit.youBring)}</li>}
                {s.fit.sectors.length > 0 && <li>Same sector: {s.fit.sectors.map(pretty).join(', ')}</li>}
                {s.fit.sameProvince && <li>Same province</li>}
            </ul>
            <ReportButton type="cofounder_profile" id={s.profileId} />
            {s.contacted ? (
                <p className="text-muted-foreground text-xs">You are already in touch.</p>
            ) : open ? (
                <div className="space-y-2">
                    <Textarea
                        rows={3}
                        placeholder="Say who you are and why you would work well together."
                        value={form.data.message}
                        onChange={(e) => form.setData('message', e.target.value)}
                    />
                    <InputError message={form.errors.message} />
                    <Button
                        size="sm"
                        disabled={form.processing}
                        onClick={() => form.post(route('mentorship.cofounders.intro', s.userId), { preserveScroll: true })}
                    >
                        Send introduction
                    </Button>
                </div>
            ) : (
                <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                    Ask to be introduced
                </Button>
            )}
        </article>
    );
}

/** S6-B1 Co-founder matching (ST-19). */
export default function Cofounders(props: Props) {
    const { flash } = usePage<SharedData>().props;
    const filter = (key: string, value: string) => {
        const next: Record<string, string> = { ...props.filters, [key]: value };
        if (!value) delete next[key];
        router.get('/cofounders', next, { preserveState: true, preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Co-founders', href: '/cofounders' }]}>
            <Head title="Find a co-founder" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Talent"
                    title="Find a co-founder"
                    description="Suggestions put people whose skills fill your gaps first. Only first names show until you both agree to talk."
                />
                {props.blocked ? (
                    <p className="rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">{props.blocked}</p>
                ) : (
                    <>
                        {flash?.status === 'intro-sent' && <p className="text-sm text-green-700 dark:text-green-300">Introduction sent.</p>}
                        {props.received.length > 0 && (
                            <section className="space-y-2">
                                <h2 className="font-semibold">Introductions for you</h2>
                                {props.received.map((r) => (
                                    <article key={r.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                                        <p className="font-semibold">{r.name}</p>
                                        <p className="whitespace-pre-line">{r.message}</p>
                                        <div className="flex gap-2">
                                            <Button
                                                size="sm"
                                                onClick={() => router.post(route('mentorship.cofounders.respond', r.id), { decision: 'accept' })}
                                            >
                                                Accept and start talking
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => router.post(route('mentorship.cofounders.respond', r.id), { decision: 'decline' })}
                                            >
                                                No thanks
                                            </Button>
                                        </div>
                                    </article>
                                ))}
                            </section>
                        )}
                        {props.connections.length > 0 && (
                            <section className="space-y-2">
                                <h2 className="font-semibold">Your connections</h2>
                                <ul className="divide-y rounded-xl border text-sm">
                                    {props.connections.map((c) => (
                                        <li key={c.id} className="flex items-center gap-3 p-3">
                                            <span className="flex-1">{c.name}</span>
                                            {c.conversation && <Link href={`/messages/${c.conversation}`}>Message</Link>}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                        <ProfileForm profile={props.profile} options={props.options} />
                        {props.profile?.active && (
                            <section className="space-y-3">
                                <h2 className="font-semibold">Suggestions</h2>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <select
                                        className={selectClass}
                                        value={props.filters.province ?? ''}
                                        onChange={(e) => filter('province', e.target.value)}
                                        aria-label="Province"
                                    >
                                        <option value="">Any province</option>
                                        {props.options.provinces.map((p) => (
                                            <option key={p.value} value={p.value}>
                                                {p.label}
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        className={selectClass}
                                        value={props.filters.skill ?? ''}
                                        onChange={(e) => filter('skill', e.target.value)}
                                        aria-label="Skill"
                                    >
                                        <option value="">Any skill</option>
                                        {Object.entries(props.options.skills).map(([k, v]) => (
                                            <option key={k} value={k}>
                                                {v}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                {props.suggestions.length === 0 ? (
                                    <EmptyState
                                        icon={Users}
                                        title="No suggestions yet"
                                        description="Try other filters, or check back as more people join."
                                    />
                                ) : (
                                    props.suggestions.map((s) => <Suggestion key={s.userId} s={s} options={props.options} />)
                                )}
                            </section>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
