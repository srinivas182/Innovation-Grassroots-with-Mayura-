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
}

export interface PlanView {
    status: string;
    publishedOn: string | null;
    milestones: MilestoneView[];
}

const tone = (status: string) =>
    status === 'released' ? 'success' : ['rejected', 'voting', 'refunded'].includes(status) ? 'warning' : status === 'pending' ? 'neutral' : 'info';

/** S15 The milestone plan: what each stage needs and how much of the money it releases. */
export function MilestonePlan({ plan, amount }: { plan: PlanView; amount?: number }) {
    return (
        <ol className="divide-y rounded-xl border text-sm">
            {plan.milestones.map((m) => (
                <li key={m.id} className="space-y-1 p-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="flex-1 font-medium">
                            {m.position}. {m.title}
                        </span>
                        <span>
                            {m.percent}%{amount ? ` · R${new Intl.NumberFormat('en-ZA').format(Math.round((amount * m.percent) / 100))}` : ''}
                        </span>
                        <Badge variant={tone(m.status)}>{m.statusLabel}</Badge>
                    </div>
                    <p className="text-muted-foreground">
                        {m.evidence}
                        {m.dueOn && <> · by {m.dueOn}</>}
                    </p>
                </li>
            ))}
        </ol>
    );
}
