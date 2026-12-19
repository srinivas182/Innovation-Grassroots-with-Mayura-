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
        <div className={cn('@container flex min-w-0 flex-col rounded-2xl border p-4', dark ? 'bg-navy border-navy-600 text-white' : 'bg-card', className)}>
            {/* QA GE-046 The label takes the spare height, so figures line up across a row even when one label wraps. */}
            <div className={cn('flex-1 text-sm', dark ? 'text-[#c7d3dc]' : 'text-muted-foreground')}>{label}</div>
            {/* QA GE-016 The figure shrinks with its tile (container query) and never runs past the border. */}
            <div className="font-display mt-1 text-2xl font-bold tracking-tight whitespace-nowrap @[11rem]:text-3xl">{value}</div>
            {hint && <div className={cn('mt-1 text-xs font-semibold', trendClass)}>{hint}</div>}
        </div>
    );
}
