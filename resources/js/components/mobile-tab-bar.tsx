import { cn } from '@/lib/utils';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

/** Bottom navigation for phones: up to five destinations, each a 44px+ target. */
export function MobileTabBar({ items, counts = {} }: { items: NavItem[]; counts?: Record<string, number> }) {
    const page = usePage();

    return (
        <nav aria-label="Main" className="bg-background fixed inset-x-0 bottom-0 z-40 border-t pb-[env(safe-area-inset-bottom)] md:hidden">
            <ul className="grid" style={{ gridTemplateColumns: `repeat(${Math.min(items.length, 5)}, minmax(0, 1fr))` }}>
                {items.slice(0, 5).map((item) => {
                    const path = page.url.split('?')[0];
                    const active = path === item.url || path.startsWith(item.url + '/');
                    const count = counts[item.url] ?? 0;
                    return (
                        <li key={item.title}>
                            <Link
                                href={item.url}
                                title={item.short ? item.title : undefined}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'relative flex min-h-14 flex-col items-center justify-center gap-1 px-1 text-[11px] leading-tight',
                                    active ? 'text-primary font-semibold' : 'text-muted-foreground',
                                )}
                            >
                                {item.icon && <item.icon aria-hidden="true" className="size-5" />}
                                {/* S36 What is waiting, on the tab itself. */}
                                {count > 0 && (
                                    <span className="absolute top-1.5 left-[calc(50%+4px)] min-w-4 rounded-full bg-[#c2413b] px-1 text-center text-[10px] leading-4 font-bold text-white">
                                        {count > 99 ? '99+' : count}
                                        <span className="sr-only"> waiting</span>
                                    </span>
                                )}
                                {/* S27 One line: the short name, cut with … if still too long. */}
                                <span className="block max-w-full truncate">{item.short ?? item.title}</span>
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
