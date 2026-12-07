import { Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

/** Previous / next links for a Laravel paginator. */
export function Pager<T>({ page }: { page: Paginated<T> }) {
    if (page.last_page <= 1) {
        return null;
    }
    return (
        <nav className="flex items-center justify-between gap-2 text-sm" aria-label="Pages">
            <Button asChild size="sm" variant="outline" disabled={!page.prev_page_url}>
                {page.prev_page_url ? <Link href={page.prev_page_url}>Previous</Link> : <span>Previous</span>}
            </Button>
            <span className="text-muted-foreground">
                Page {page.current_page} of {page.last_page} · {page.total} in total
            </span>
            <Button asChild size="sm" variant="outline" disabled={!page.next_page_url}>
                {page.next_page_url ? <Link href={page.next_page_url}>Next</Link> : <span>Next</span>}
            </Button>
        </nav>
    );
}
