import { cn } from '@/lib/utils';

type Tone = 'brand' | 'success' | 'warning' | 'danger' | 'navy' | 'amber';

const toneClass: Record<Tone, string> = {
    brand: 'bg-emerald',
    success: 'bg-green-600',
    warning: 'bg-amber',
    danger: 'bg-red-600',
    navy: 'bg-navy',
    amber: 'bg-amber',
};

export interface ProgressBarProps {
    /** 0 to 100 */
    value: number;
    label: string;
    tone?: Tone;
    showValue?: boolean;
    className?: string;
}

/** Accessible progress bar used for readiness scores, goals and funding raised. */
export function ProgressBar({ value, label, tone = 'brand', showValue = false, className }: ProgressBarProps) {
    const clamped = Math.max(0, Math.min(100, Math.round(value)));

    return (
        <div className={cn('w-full', className)}>
            {showValue && (
                <div className="mb-1 flex justify-between text-sm">
                    <span>{label}</span>
                    <span className="font-semibold">{clamped}%</span>
                </div>
            )}
            <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={clamped} className="bg-secondary h-2 w-full overflow-hidden rounded-full">
                <div className={cn('h-full rounded-full transition-all', toneClass[tone])} style={{ width: `${clamped}%` }} />
            </div>
        </div>
    );
}
