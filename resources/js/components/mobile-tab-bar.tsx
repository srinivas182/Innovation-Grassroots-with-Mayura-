import { cn } from '@/lib/utils';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

/** Bottom navigation for phones: up to five destinations, each a 44px+ target. */
export function MobileTabBar({ items }: { items: NavItem[] }) {
    const page = usePage();

    return (
        <nav aria-label="Main" className="bg-background fixed inset-x-0 bottom-0 z-40 border-t pb-[env(safe-area-inset-bottom)] md:hidden">
            <ul className="grid" style={{ gridTemplateColumns: `repeat(${Math.min(items.length, 5)}, minmax(0, 1fr))` }}>
                {items.slice(0, 5).map((item) => {
                    const active = page.url.startsWith(item.url);
                    return (
                        <li key={item.title}>
                            <Link
                                href={item.url}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-14 flex-col items-center justify-center gap-1 text-xs',
                                    active ? 'text-primary font-semibold' : 'text-muted-foreground',
                                )}
                            >
                                {item.icon && <item.icon aria-hidden="true" className="size-5" />}
                                {item.title}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
