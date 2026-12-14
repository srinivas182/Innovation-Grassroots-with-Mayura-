import { Icon } from '@/components/home/kit';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { navGroups, type NavContext } from '@/lib/role-navigation';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { CornerDownLeft, Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

type Result = { group: string; title: string; text?: string | null; href: string; icon?: string; Icon?: React.ElementType };

/** S21.1 Search everything from the top bar: menu pages instantly, then ventures, mentors, courses, challenges, events and ideas. */
export function CommandSearch() {
    const { nav, modules } = usePage<SharedData & { modules: Record<string, boolean>; nav: NavContext | null }>().props;
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const [remote, setRemote] = useState<Result[]>([]);
    const [index, setIndex] = useState(0);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setOpen((o) => !o);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const pages: Result[] = useMemo(
        () =>
            navGroups(nav, modules).flatMap((g) =>
                g.items.map((i) => ({ group: 'Pages', title: i.title, text: g.label, href: i.url, Icon: i.icon ?? undefined })),
            ),
        [nav, modules],
    );

    useEffect(() => {
        window.clearTimeout(timer.current);
        if (q.trim().length < 2) {
            setRemote([]);
            return;
        }
        timer.current = window.setTimeout(() => {
            fetch(`/search?q=${encodeURIComponent(q.trim())}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => (r.ok ? r.json() : { results: [] }))
                .then((d: { results: Result[] }) => setRemote(d.results ?? []))
                .catch(() => setRemote([]));
        }, 200);
    }, [q]);

    const needle = q.trim().toLowerCase();
    const results = [...pages.filter((p) => !needle || p.title.toLowerCase().includes(needle)).slice(0, needle ? 6 : 8), ...remote];
    useEffect(() => setIndex(0), [q, remote.length]);

    const go = (r: Result | undefined) => {
        if (!r) return;
        setOpen(false);
        setQ('');
        router.visit(r.href);
    };

    let lastGroup = '';
    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="text-muted-foreground bg-muted/50 hover:bg-muted hidden h-10 w-full max-w-sm items-center gap-2 rounded-xl border px-3 text-sm md:flex"
            >
                <Search className="size-4" />
                <span className="flex-1 text-left">Search ventures, people, ideas…</span>
                <kbd className="bg-background rounded-md border px-1.5 text-[10.5px] font-medium">Ctrl K</kbd>
            </button>
            <button
                type="button"
                onClick={() => setOpen(true)}
                aria-label="Search"
                className="hover:bg-muted inline-flex size-11 items-center justify-center rounded-md md:hidden"
            >
                <Search className="size-5" />
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="top-[12%] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl">
                    <DialogTitle className="sr-only">Search</DialogTitle>
                    <div className="flex items-center gap-2 border-b px-4">
                        <Search className="text-muted-foreground size-4" />
                        <input
                            autoFocus
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'ArrowDown') {
                                    e.preventDefault();
                                    setIndex((i) => Math.min(results.length - 1, i + 1));
                                } else if (e.key === 'ArrowUp') {
                                    e.preventDefault();
                                    setIndex((i) => Math.max(0, i - 1));
                                } else if (e.key === 'Enter') {
                                    go(results[index]);
                                }
                            }}
                            placeholder="Search pages, ventures, mentors, courses…"
                            aria-label="Search"
                            className="h-13 flex-1 bg-transparent text-sm outline-none"
                        />
                    </div>
                    <ul className="max-h-[60vh] overflow-y-auto p-2" role="listbox">
                        {results.length === 0 && <li className="text-muted-foreground p-6 text-center text-sm">No matches for “{q}”.</li>}
                        {results.map((r, i) => {
                            const header = r.group !== lastGroup ? r.group : null;
                            lastGroup = r.group;
                            return (
                                <li key={r.group + r.href + i}>
                                    {header && (
                                        <div className="text-muted-foreground px-2 pt-2 pb-1 text-[11px] font-semibold tracking-wide uppercase">
                                            {header}
                                        </div>
                                    )}
                                    <button
                                        type="button"
                                        role="option"
                                        aria-selected={i === index}
                                        onMouseEnter={() => setIndex(i)}
                                        onClick={() => go(r)}
                                        className={cn('flex w-full items-center gap-3 rounded-lg px-2 py-2 text-left', i === index && 'bg-muted')}
                                    >
                                        <span className="bg-muted text-muted-foreground grid size-8 shrink-0 place-items-center rounded-lg">
                                            {r.Icon ? <r.Icon className="size-4" /> : <Icon name={r.icon ?? 'bell'} />}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-medium">{r.title}</span>
                                            {r.text && <span className="text-muted-foreground block truncate text-xs">{r.text}</span>}
                                        </span>
                                        {i === index && <CornerDownLeft className="text-muted-foreground size-3.5" />}
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </DialogContent>
            </Dialog>
        </>
    );
}
