import { Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';

export interface MilestoneView {
    id: number;
    position: number;
    title: string;
    evidence: string;
    percent: number;
    dueOn: string | null;
    status: string;
    statusLabel: string;
    atRisk?: boolean;
    decideBy?: string | null;
    releasedOn?: string | null;
}

export interface PlanView {
    status: string;
    publishedOn: string | null;
    milestones: MilestoneView[];
}

const tone = (status: string) =>
    status === 'released' ? 'success' : ['rejected', 'voting', 'refunded'].includes(status) ? 'warning' : status === 'pending' ? 'neutral' : 'info';

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/**
 * S15 The milestone plan: what each stage needs and how much of the money it releases. As a tracker
 * (S15.2) it also shows review dates, the at-risk flag, links to each review and what was released.
 */
export function MilestonePlan({ plan, amount, links, parts }: { plan: PlanView; amount?: number; links?: boolean; parts?: Record<string, number> }) {
    return (
        <ol className="divide-y rounded-xl border text-sm">
            {plan.milestones.map((m) => (
                <li key={m.id} className="space-y-1 p-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="flex-1 font-medium">
                            {links && m.position > 1 ? (
                                <Link href={`/milestones/${m.id}`} className="underline">
                                    {m.position}. {m.title}
                                </Link>
                            ) : (
                                <>
                                    {m.position}. {m.title}
                                </>
                            )}
                        </span>
                        <span>
                            {m.percent}%{amount ? ` · ${zar(Math.round((amount * m.percent) / 100))}` : ''}
                        </span>
                        {m.atRisk && <Badge variant="warning">At risk: monthly update late</Badge>}
                        <Badge variant={tone(m.status)}>{m.statusLabel}</Badge>
                    </div>
                    <p className="text-muted-foreground">
                        {m.evidence}
                        {m.dueOn && <> · by {m.dueOn}</>}
                        {m.decideBy && <> · our team decides by {m.decideBy}</>}
                        {m.releasedOn && <> · released {m.releasedOn}</>}
                        {parts?.[String(m.id)] !== undefined && <> · {zar(parts[String(m.id)])} of your money released</>}
                    </p>
                </li>
            ))}
        </ol>
    );
}
