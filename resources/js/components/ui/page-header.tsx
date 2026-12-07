import { type ReactNode } from 'react';

export interface PageHeaderProps {
    title: string;
    description?: string;
    eyebrow?: string;
    actions?: ReactNode;
}

/** Page title block: wraps its actions underneath on phones. */
export function PageHeader({ title, description, eyebrow, actions }: PageHeaderProps) {
    return (
        <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div className="min-w-0">
                {eyebrow && <div className="text-primary text-xs font-bold tracking-widest uppercase">{eyebrow}</div>}
                <h1 className="mt-1 text-2xl font-bold tracking-tight md:text-3xl">{title}</h1>
                {description && <p className="text-muted-foreground mt-1 text-sm md:text-base">{description}</p>}
            </div>
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </div>
    );
}
