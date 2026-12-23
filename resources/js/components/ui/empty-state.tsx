import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

export interface EmptyStateProps {
    icon?: LucideIcon;
    title: string;
    description: string;
    /** The one next step, usually a Button or Link. */
    action?: ReactNode;
}

/** Shown when a list is empty: says what belongs here and the next step to take. */
export function EmptyState({ icon: Icon, title, description, action }: EmptyStateProps) {
    return (
        <div className="bg-surface flex flex-col items-center rounded-2xl border border-dashed px-6 py-12 text-center">
            {Icon && (
                <span className="bg-emerald-50 text-emerald-700 mb-4 flex size-12 items-center justify-center rounded-xl dark:bg-emerald-950/40 dark:text-emerald-300">
                    <Icon aria-hidden="true" className="size-6" />
                </span>
            )}
            <h3 className="text-lg font-semibold">{title}</h3>
            <p className="text-muted-foreground mt-1 max-w-md text-sm">{description}</p>
            {action && <div className="mt-5">{action}</div>}
        </div>
    );
}
