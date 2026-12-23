import { cn } from '@/lib/utils';

export interface ActivityRow {
    who: string | null;
    text: string;
    at: string;
    mentor: boolean;
}

export interface MilestoneCard {
    id: number;
    title: string;
    status: 'todo' | 'doing' | 'review' | 'done';
    progress: number;
    position: number;
    tasksDone: number;
    tasksTotal: number;
    due: string | null;
    dueLabel: string | null;
    starts: string;
    late: boolean;
    owner: string | null;
    ownerId: number | null;
    comments: number;
    files: number;
    teamSigned: string | null;
    mentorSigned: string | null;
    changesAsked: boolean;
}

export interface Person {
    id: number;
    name: string;
    mentor: boolean;
}

export const STATUS_TONE: Record<MilestoneCard['status'], string> = {
    todo: 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-100',
    doing: 'bg-blue-50 text-blue-900 dark:bg-blue-950/50 dark:text-blue-100',
    review: 'bg-amber-50 text-amber-900 dark:bg-amber-950/50 dark:text-amber-100',
    done: 'bg-emerald-50 text-[#0b5f46] dark:bg-emerald-950/50 dark:text-emerald-100',
};

export function initials(name: string | null): string {
    return (name ?? '?')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase())
        .join('');
}

export function Avatar({ name, mentor = false }: { name: string | null; mentor?: boolean }) {
    return (
        <span
            title={name ?? undefined}
            className={cn(
                'inline-flex size-7 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold',
                mentor ? 'bg-[#2f6bd6] text-white' : 'bg-[#0b7f67] text-white',
            )}
        >
            {initials(name)}
        </span>
    );
}

/** S41b Who did what on the plan, newest first. */
export function ActivityFeed({ rows, empty }: { rows: ActivityRow[]; empty: string }) {
    if (rows.length === 0) {
        return <p className="text-muted-foreground bg-card rounded-2xl border p-4 text-sm">{empty}</p>;
    }

    return (
        <ol className="bg-card divide-y rounded-2xl border">
            {rows.map((a, i) => (
                <li key={i} className="flex items-start gap-3 px-4 py-2.5 text-sm">
                    <Avatar name={a.who ?? 'Plan'} mentor={a.mentor} />
                    <p className="min-w-0 flex-1">
                        {a.who && <span className="font-medium">{a.who} </span>}
                        {a.text}
                        <span className="text-muted-foreground block text-xs">{a.at}</span>
                    </p>
                </li>
            ))}
        </ol>
    );
}
