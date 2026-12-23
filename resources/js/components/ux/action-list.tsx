import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

import { type InboxItem } from '@/components/ux/now-card';

/** S36 A list of things waiting, each a whole-row link with its action, urgent ones marked. */
export function ActionList({ items }: { items: InboxItem[] }) {
    return (
        <ul className="bg-card divide-y overflow-hidden rounded-2xl border">
            {items.map((i) => (
                <li key={i.key}>
                    <Link
                        href={i.href}
                        className="hover:bg-muted/50 focus-visible:bg-muted/50 flex min-h-16 items-center gap-3 px-4 py-3 focus-visible:outline-none"
                    >
                        <span
                            aria-hidden="true"
                            className={
                                i.urgent ? 'size-2.5 shrink-0 rounded-full bg-[#D9480F]' : 'bg-muted-foreground/30 size-2.5 shrink-0 rounded-full'
                            }
                        />
                        <span className="min-w-0 flex-1">
                            <span className="block font-medium">{i.title}</span>
                            {i.detail && <span className="text-muted-foreground line-clamp-2 block text-sm">{i.detail}</span>}
                        </span>
                        <span className="text-primary hidden shrink-0 text-sm font-semibold sm:inline">{i.action}</span>
                        <ChevronRight className="text-muted-foreground size-4 shrink-0" aria-hidden="true" />
                    </Link>
                </li>
            ))}
        </ul>
    );
}
