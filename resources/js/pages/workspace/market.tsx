import { Link, useForm } from '@inertiajs/react';
import { BadgeCheck, Briefcase, Building2, CheckCircle2, Circle, HandCoins, Lightbulb, Lock, MessageCircleQuestion, Send } from 'lucide-react';
import { type ReactNode, useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';

interface Match {
    id: number;
    name: string;
    revealed: boolean;
    met: number;
    of: number;
    reasons: string[];
    focus: string[];
    sentOn: string | null;
    viewed: boolean;
    decision: string | null;
}

interface InvestorReply {
    id: number;
    name: string;
    decision: string;
    response: string | null;
    reason: string | null;
}

interface Props {
    frame: WorkspaceFrame;
    certificate: { code: string; issuedOn: string; url: string } | null;
    unlocked: boolean;
    journey: { label: string; done: boolean }[];
    company: {
        venture: { slug: string; name: string; status: string; legalName: string | null; cipc: string | null } | null;
        quotes: { id: number; provider: string; status: string; amount: number | null }[];
    };
    pitch: { status: string; listed: boolean; amount: number | null; editUrl: string; investorsUrl: string } | null;
    matches: Match[];
    replies: {
        interested: InvestorReply[];
        passed: { reason: string; comment: string | null }[];
        questionsWaiting: number;
        meetingsWaiting: number;
        sent: number;
    } | null;
    ideas: {
        slug: string;
        title: string;
        status: string;
        visible: boolean;
        offers: { id: number; amount: number; deal: string; status: string; statusLabel: string; url: string }[];
    }[];
    canAct: boolean;
}

const rand = (n: number | null) => (n === null ? '' : `R${n.toLocaleString('en-ZA')}`);

/**
 * S54 Minutes 28 Dec: from the Venture Builder certificate to the market. Register the company with a provider,
 * list the pitch, send it to matched investors, answer them, accept or decline interest, and see idea buyer offers.
 */
/** S58 Issues 30 Dec: say plainly where the venture stands and who checks it. */
const VENTURE_STATUS: Record<string, string> = {
    draft: 'draft, not sent yet',
    in_review: 'sent to HQ, being checked',
    live: 'checked by HQ and live',
    closed: 'closed',
};

export default function Market(props: Props) {
    const { frame, certificate, unlocked, journey, company, pitch, matches, replies, ideas, canAct } = props;
    const slug = frame.team.slug;

    return (
        <WorkspaceShell frame={frame} title="Investors & buyers">
            {certificate ? (
                <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-emerald-300 bg-emerald-50 p-4 text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-100">
                    <BadgeCheck className="size-8 shrink-0" aria-hidden="true" />
                    <div className="flex-1">
                        <p className="font-semibold">Venture Builder certified</p>
                        <p className="text-sm">Since {certificate.issuedOn}. Investors and idea buyers can now see your team.</p>
                    </div>
                    <a href={certificate.url} className="text-sm font-medium underline underline-offset-4">
                        Check the certificate
                    </a>
                </div>
            ) : unlocked ? (
                <div className="flex items-center gap-3 rounded-2xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-100">
                    <BadgeCheck className="size-6 shrink-0" aria-hidden="true" />
                    <p>
                        HQ approved this venture as an existing business, so investors and idea buyers can see it without the Venture Builder
                        certificate.
                    </p>
                </div>
            ) : (
                <section className="space-y-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                    <div className="flex items-start gap-3">
                        <Lock className="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                        <div>
                            <h2 className="font-semibold">Investors and idea buyers open with the Venture Builder certificate</h2>
                            <p className="text-sm">
                                It shows your mentor approved the prototype and it is ready for the market. Until then nobody outside your team can
                                see it.
                            </p>
                        </div>
                    </div>
                    <ul className="space-y-1.5 text-sm">
                        {journey.map((j) => (
                            <li key={j.label} className="flex items-start gap-2">
                                {j.done ? (
                                    <CheckCircle2 className="mt-0.5 size-4 text-emerald-700" aria-label="Done" />
                                ) : (
                                    <Circle className="mt-0.5 size-4" aria-label="Not yet" />
                                )}
                                {j.label}
                            </li>
                        ))}
                    </ul>
                    <Button asChild size="sm" variant={!journey[0]?.done && canAct ? 'default' : 'outline'}>
                        <Link href={`/teams/${slug}/workspace/record#journey`}>
                            {!journey[0]?.done ? (canAct ? 'Add your prototype' : 'Open the Record tab') : 'Sign on the Record tab'}
                        </Link>
                    </Button>
                </section>
            )}

            <Step n={1} icon={<Building2 className="size-5" />} title="Register your company and get help">
                {company.venture ? (
                    <p className="text-sm">
                        <span className="font-medium">{company.venture.name}</span>
                        {company.venture.cipc ? ` · CIPC ${company.venture.cipc}` : ' · not registered with CIPC yet'}
                        {' · '}
                        {VENTURE_STATUS[company.venture.status] ?? company.venture.status}
                    </p>
                ) : canAct ? (
                    <p className="text-sm">
                        Register your venture so you can build a pitch for investors. The team registers it; Grassroots Enterprise HQ checks it.
                    </p>
                ) : (
                    <p className="text-sm">
                        The team registers the venture here, not the mentor. Grassroots Enterprise HQ checks it. You will see it here once the team
                        has registered it.
                    </p>
                )}
                <p className="text-muted-foreground text-sm">
                    Verified service providers register companies, do accounts, tax, legal and design. Ask for quotes and compare.
                </p>
                {company.quotes.length > 0 && (
                    <ul className="divide-y rounded-xl border text-sm">
                        {company.quotes.map((q) => (
                            <li key={q.id} className="flex items-center justify-between gap-2 p-2.5">
                                <span>{q.provider}</span>
                                <span className="text-muted-foreground">
                                    {q.status}
                                    {q.amount ? ` · ${rand(q.amount)}` : ''}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button asChild size="sm">
                        <Link href="/providers">Find a service provider</Link>
                    </Button>
                    {company.quotes.length > 0 && (
                        <Button asChild size="sm" variant="outline">
                            <Link href="/quotes">My quotes</Link>
                        </Button>
                    )}
                    {!company.venture && canAct && (
                        <Button asChild size="sm" variant="outline">
                            <Link href="/ventures/create">Register your venture</Link>
                        </Button>
                    )}
                </div>
            </Step>

            <Step n={2} icon={<Briefcase className="size-5" />} title="Your pitch">
                {!pitch ? (
                    <p className="text-muted-foreground text-sm">Register your venture first (step 1).</p>
                ) : pitch.listed ? (
                    <p className="text-sm">
                        <Badge variant="success">Listed</Badge> Investors who fit can see it{pitch.amount ? `. Raising ${rand(pitch.amount)}.` : '.'}
                    </p>
                ) : (
                    <p className="text-sm">
                        <Badge variant="warning">{pitch.status === 'none' ? 'Not started' : pitch.status}</Badge> Finish the pitch and send it to HQ.
                        Once HQ lists it you can send it to investors.
                    </p>
                )}
                {pitch && (
                    <Button asChild size="sm" variant="outline">
                        <Link href={pitch.editUrl}>Open the pitch</Link>
                    </Button>
                )}
            </Step>

            <Step n={3} icon={<HandCoins className="size-5" />} title="Investors who fit">
                {!unlocked ? (
                    <p className="text-muted-foreground text-sm">Locked until the Venture Builder certificate.</p>
                ) : matches.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No matching investors yet. We match on sector, stage, province and deal type.</p>
                ) : (
                    <ul className="space-y-2">
                        {matches.map((m) => (
                            <MatchCard key={m.id} slug={slug} match={m} canSend={canAct && !!pitch?.listed} />
                        ))}
                    </ul>
                )}
                {unlocked && pitch && !pitch.listed && matches.length > 0 && (
                    <p className="text-muted-foreground text-xs">You can send your pitch once HQ has listed it.</p>
                )}
            </Step>

            <Step n={4} icon={<MessageCircleQuestion className="size-5" />} title="Replies from investors">
                {!replies ? (
                    <p className="text-muted-foreground text-sm">Replies show here once investors see your pitch.</p>
                ) : (
                    <>
                        <div className="flex flex-wrap gap-2 text-sm">
                            <Badge variant="neutral">Pitch sent to {replies.sent}</Badge>
                            <Badge variant={replies.questionsWaiting > 0 ? 'warning' : 'neutral'}>
                                {replies.questionsWaiting} questions to answer
                            </Badge>
                            <Badge variant={replies.meetingsWaiting > 0 ? 'warning' : 'neutral'}>{replies.meetingsWaiting} meeting requests</Badge>
                        </div>
                        {replies.interested.length > 0 && (
                            <ul className="divide-y rounded-xl border">
                                {replies.interested.map((r) => (
                                    <Reply key={r.id} slug={slug} reply={r} canAct={canAct} />
                                ))}
                            </ul>
                        )}
                        {replies.passed.length > 0 && (
                            <div className="text-sm">
                                <p className="font-medium">Not for them ({replies.passed.length})</p>
                                <ul className="text-muted-foreground list-disc pl-5">
                                    {replies.passed.map((p, i) => (
                                        <li key={i}>
                                            {p.reason}
                                            {p.comment && `: ${p.comment}`}
                                        </li>
                                    ))}
                                </ul>
                                <p className="text-muted-foreground text-xs">Names stay private when an investor says no.</p>
                            </div>
                        )}
                        {pitch && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={pitch.investorsUrl}>Answer questions and book meetings</Link>
                            </Button>
                        )}
                    </>
                )}
            </Step>

            <Step n={5} icon={<Lightbulb className="size-5" />} title="Idea buyers">
                <p className="text-muted-foreground text-sm">
                    Buyers can see your listed ideas in the Idea Bank, with a Venture Builder badge. They can ask to buy or licence them.
                </p>
                {ideas.length === 0 ? (
                    <Button asChild size="sm" variant="outline">
                        <Link href="/ideas">Register an idea</Link>
                    </Button>
                ) : (
                    <ul className="space-y-2">
                        {ideas.map((i) => (
                            <li key={i.slug} className="space-y-1.5 rounded-xl border p-3 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="flex-1 font-medium">{i.title}</span>
                                    <Badge variant={i.visible ? 'success' : 'neutral'}>
                                        {i.visible ? 'Buyers can see it' : 'Hidden from buyers'}
                                    </Badge>
                                </div>
                                {i.offers.length === 0 ? (
                                    <p className="text-muted-foreground text-xs">No offers yet.</p>
                                ) : (
                                    i.offers.map((o) => (
                                        <Link
                                            key={o.id}
                                            href={o.url}
                                            className="hover:bg-muted flex items-center justify-between rounded-lg border p-2"
                                        >
                                            <span>
                                                {o.deal === 'licence' ? 'Licence' : o.deal === 'royalty' ? 'Royalty' : 'Buy'} offer · {rand(o.amount)}
                                            </span>
                                            <span className="text-xs">{o.statusLabel}</span>
                                        </Link>
                                    ))
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </Step>
        </WorkspaceShell>
    );
}

function Step({ n, icon, title, children }: { n: number; icon: ReactNode; title: string; children: ReactNode }) {
    return (
        <section className="bg-card space-y-3 rounded-2xl border p-4" aria-labelledby={`step-${n}`}>
            <h2 id={`step-${n}`} className="flex items-center gap-2 font-semibold">
                <span className="flex size-8 items-center justify-center rounded-full bg-[#0b5f46] text-white" aria-hidden="true">
                    {icon}
                </span>
                <span>
                    <span className="text-muted-foreground block text-xs font-normal">Step {n}</span>
                    {title}
                </span>
            </h2>
            {children}
        </section>
    );
}

function MatchCard({ slug, match, canSend }: { slug: string; match: Match; canSend: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ investor_id: match.id, message: '' });

    return (
        <li className="space-y-2 rounded-xl border p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <span className="flex-1 font-medium">{match.name}</span>
                {match.of > 0 && (
                    <Badge variant={match.met === match.of ? 'success' : 'info'}>
                        Fits {match.met} of {match.of}
                    </Badge>
                )}
            </div>
            <ul className="space-y-0.5">
                {match.reasons.map((r) => (
                    <li key={r} className="flex items-start gap-1.5">
                        <CheckCircle2 className="mt-0.5 size-3.5 shrink-0 text-emerald-700" aria-hidden="true" />
                        {r}
                    </li>
                ))}
            </ul>
            {match.focus.length > 0 && <p className="text-muted-foreground text-xs">Focus: {match.focus.join(', ')}</p>}
            {match.sentOn ? (
                <p className="text-xs font-medium text-emerald-800 dark:text-emerald-200">
                    Pitch sent on {match.sentOn}
                    {match.viewed ? ' · opened' : ' · not opened yet'}
                    {match.decision === 'pass' ? ' · not for them' : match.decision ? ' · interested' : ''}
                </p>
            ) : !open ? (
                <Button size="sm" disabled={!canSend} onClick={() => setOpen(true)}>
                    <Send className="size-4" /> Send pitch
                </Button>
            ) : (
                <form
                    className="space-y-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('mentorship.workspace.market.send', slug), { preserveScroll: true, onSuccess: () => setOpen(false) });
                    }}
                >
                    <Textarea
                        aria-label="Note to the investor"
                        rows={3}
                        maxLength={600}
                        placeholder="A short note: why your venture fits them (optional)"
                        value={form.data.message}
                        onChange={(e) => form.setData('message', e.target.value)}
                    />
                    <InputError message={form.errors.investor_id || form.errors.message} />
                    <div className="flex gap-2">
                        <Button type="submit" size="sm" disabled={form.processing}>
                            Send pitch
                        </Button>
                        <Button type="button" size="sm" variant="ghost" onClick={() => setOpen(false)}>
                            Not now
                        </Button>
                    </div>
                </form>
            )}
        </li>
    );
}

function Reply({ slug, reply, canAct }: { slug: string; reply: InvestorReply; canAct: boolean }) {
    const [declining, setDeclining] = useState(false);
    const form = useForm({ response: 'accepted', reason: '' });
    const send = (response: 'accepted' | 'declined') => {
        form.transform((d) => ({ ...d, response }));
        form.post(route('mentorship.workspace.market.respond', [slug, reply.id]), { preserveScroll: true });
    };

    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <span className="flex-1 font-medium">{reply.name}</span>
                <Badge variant="success">{reply.decision}</Badge>
            </div>
            {reply.response === 'accepted' && (
                <p className="text-xs font-medium text-emerald-800 dark:text-emerald-200">You accepted. They can now ask for a meeting.</p>
            )}
            {reply.response === 'declined' && <p className="text-muted-foreground text-xs">You declined{reply.reason ? `: ${reply.reason}` : ''}.</p>}
            {!reply.response && canAct && !declining && (
                <div className="flex gap-2">
                    <Button size="sm" disabled={form.processing} onClick={() => send('accepted')}>
                        Accept
                    </Button>
                    <Button size="sm" variant="outline" onClick={() => setDeclining(true)}>
                        Decline
                    </Button>
                </div>
            )}
            {declining && (
                <form
                    className="space-y-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        send('declined');
                    }}
                >
                    <Textarea
                        aria-label="Reason for declining"
                        rows={2}
                        placeholder="Why not? The investor sees this."
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                    <InputError message={form.errors.reason} />
                    <div className="flex gap-2">
                        <Button type="submit" size="sm" variant="destructive" disabled={form.processing}>
                            Decline
                        </Button>
                        <Button type="button" size="sm" variant="ghost" onClick={() => setDeclining(false)}>
                            Back
                        </Button>
                    </div>
                </form>
            )}
        </li>
    );
}
