import { Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

/** Switch between a venture's details, pitch and data room. */
export function VentureTabs({ slug, current }: { slug: string; current: 'setup' | 'pitch' | 'data-room' }) {
    const tabs = [
        { key: 'setup', label: 'Details', href: `/ventures/${slug}/setup/company` },
        { key: 'pitch', label: 'Pitch', href: `/ventures/${slug}/pitch` },
        { key: 'data-room', label: 'Data room', href: `/ventures/${slug}/data-room` },
    ];

    return (
        <nav aria-label="Venture sections" className="flex gap-1 overflow-x-auto border-b">
            {tabs.map((t) => (
                <Link
                    key={t.key}
                    href={t.href}
                    aria-current={t.key === current ? 'page' : undefined}
                    className={cn(
                        'inline-flex min-h-11 items-center border-b-2 px-4 text-sm font-medium whitespace-nowrap',
                        t.key === current ? 'border-primary text-primary' : 'text-muted-foreground border-transparent',
                    )}
                >
                    {t.label}
                </Link>
            ))}
        </nav>
    );
}
