import { cn } from '@/lib/utils';

export interface StatTileProps {
    label: string;
    value: string;
    hint?: string;
    trend?: 'up' | 'down' | 'neutral';
    dark?: boolean;
    className?: string;
}

/** A single headline number with a label, used on dashboards and portfolios. */
export function StatTile({ label, value, hint, trend = 'neutral', dark = false, className }: StatTileProps) {
    const trendClass = trend === 'up' ? 'text-success' : trend === 'down' ? 'text-danger' : dark ? 'text-[#9fb3c2]' : 'text-muted-foreground';

    return (
        <div className={cn('rounded-2xl border p-4', dark ? 'bg-navy border-navy-600 text-white' : 'bg-card', className)}>
            <div className={cn('text-sm', dark ? 'text-[#c7d3dc]' : 'text-muted-foreground')}>{label}</div>
            <div className="font-display mt-1 text-3xl font-bold tracking-tight">{value}</div>
            {hint && <div className={cn('mt-1 text-xs font-semibold', trendClass)}>{hint}</div>}
        </div>
    );
}
