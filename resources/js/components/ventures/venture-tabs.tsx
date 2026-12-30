import { Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

/** Switch between a venture's details, pitch, data room, supplier pack, AI copilot and review status. */
export function VentureTabs({
    slug,
    current,
}: {
    slug: string;
    current:
        | 'setup'
        | 'grow'
        | 'pitch'
        | 'data-room'
        | 'supplier'
        | 'jobs'
        | 'investors'
        | 'milestones'
        | 'updates'
        | 'cap-table'
        | 'copilot'
        | 'review';
}) {
    const tabs = [
        { key: 'setup', label: 'Details', href: `/ventures/${slug}/setup/company` },
        { key: 'grow', label: 'Grow', href: `/ventures/${slug}/grow` },
        { key: 'pitch', label: 'Pitch', href: `/ventures/${slug}/pitch` },
        { key: 'data-room', label: 'Data room', href: `/ventures/${slug}/data-room` },
        { key: 'supplier', label: 'Supplier pack', href: `/ventures/${slug}/supplier` },
        { key: 'jobs', label: 'Hiring', href: `/ventures/${slug}/jobs` },
        { key: 'investors', label: 'Investors', href: `/ventures/${slug}/investors` },
        { key: 'milestones', label: 'Milestones', href: `/ventures/${slug}/milestones` },
        { key: 'updates', label: 'Monthly updates', href: `/ventures/${slug}/updates` },
        { key: 'cap-table', label: 'Cap table', href: `/ventures/${slug}/cap-table` },
        { key: 'copilot', label: 'AI copilot', href: `/ventures/${slug}/copilot` },
        { key: 'review', label: 'Review', href: `/ventures/${slug}/review` },
    ];

    return (
        // QA GE-024 Tabs wrap onto a second line instead of hiding behind a sideways scroll bar.
        <nav aria-label="Venture sections" className="flex flex-wrap gap-x-1 border-b">
            {tabs.map((t) => (
                <Link
                    key={t.key}
                    href={t.href}
                    aria-current={t.key === current ? 'page' : undefined}
                    className={cn(
                        '-mb-px inline-flex min-h-11 items-center border-b-2 px-3 text-sm font-medium whitespace-nowrap',
                        t.key === current ? 'border-primary text-primary' : 'text-muted-foreground border-transparent',
                    )}
                >
                    {t.label}
                </Link>
            ))}
        </nav>
    );
}
