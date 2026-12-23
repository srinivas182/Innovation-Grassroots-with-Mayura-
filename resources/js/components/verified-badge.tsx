import { BadgeCheck } from 'lucide-react';

import { cn } from '@/lib/utils';

/** Shown next to a name once staff have approved the person's identity check. */
export function VerifiedBadge({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300',
                className,
            )}
        >
            <BadgeCheck className="size-3.5" aria-hidden /> Verified
        </span>
    );
}
