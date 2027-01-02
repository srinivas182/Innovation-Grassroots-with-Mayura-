import { Icon } from '@/components/home/kit';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { type NavContext } from '@/lib/role-navigation';
import { pageIndex, readRecent, saveRecent, scorePage, type Recent } from '@/lib/search-index';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Clock, CornerDownLeft, Loader2, Search, X } from 'lucide-react';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';

type Result = {
    group: string;
    title: string;
    text?: string | null;
    href: string;
    icon?: string;
    Icon?: React.ElementType;
    role?: string;
    roleLabel?: string;
};

/** Bold the parts of a title that match what was typed. */
function Highlight({ text, query }: { text: string; query: string }) {
    const terms = query
        .trim()
        .split(/\s+/)
        .filter((t) => t.length > 0)
        .map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    if (!terms.length) return <>{text}</>;
    const parts = text.split(new RegExp(`(${terms.join('|')})`, 'ig'));
    return (
        <>
            {parts.map((p, i) =>
                i % 2 === 1 ? (
                    <mark
                        key={i}
                        className="text-foreground bg-transparent font-semibold underline decoration-[#f7b32b] decoration-2 underline-offset-2"
                    >
                        {p}
                    </mark>
                ) : (
                    <Fragment key={i}>{p}</Fragment>
                ),
            )}
        </>
    );
}

/**
 * S21.1 Search everything from the top bar. S67 Pages from every role the person holds (a page of another role switches
 * to it), everyday words ("money", "bank", "verify"), settings and help, recently opened items, and the platform's
 * ventures, mentors, courses, challenges, events, ideas and (for staff) people, organisations and reviews.
 */
export function CommandSearch() {
    const { nav, modules } = usePage<SharedData & { modules: Record<string, boolean>; nav: NavContext | null }>().props;
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const [remote, setRemote] = useState<Result[]>([]);
    const [loading, setLoading] = useState(false);
    const [recent, setRecent] = useState<Recent[]>([]);
    const [index, setIndex] = useState(0);
    const timer = useRef<number | undefined>(undefined);
    const list = useRef<HTMLUListElement>(null);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            const typing =
                e.target instanceof HTMLElement && (e.target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName));
            if (((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') || (e.key === '/' && !typing)) {
                e.preventDefault();
                setOpen((o) => !o);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    useEffect(() => {
        if (open) setRecent(readRecent());
    }, [open]);

    const index_ = useMemo(() => pageIndex(nav, modules), [nav, modules]);
    const needle = q.trim();

    useEffect(() => {
        window.clearTimeout(timer.current);
        if (needle.length < 2) {
            setRemote([]);
            setLoading(false);
            return;
        }
        setLoading(true);
        timer.current = window.setTimeout(() => {
            fetch(`/search?q=${encodeURIComponent(needle)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => (r.ok ? r.json() : { results: [] }))
                .then((d: { results: Result[] }) => setRemote(d.results ?? []))
                .catch(() => setRemote([]))
                .finally(() => setLoading(false));
        }, 180);
    }, [needle]);

    const results: Result[] = useMemo(() => {
        if (!needle) {
            const recents: Result[] = recent.map((r) => ({ group: 'Recent', title: r.title, text: r.text, href: r.href, Icon: Clock }));
            const main = index_.filter((p) => !p.role).slice(0, 8);
            return [
                ...recents,
                ...main
                    .filter((p) => !recent.some((r) => r.href === p.href))
                    .map((p) => ({ group: 'Go to', title: p.title, text: p.where, href: p.href, Icon: p.Icon })),
            ];
        }
        const pages = index_
            .map((p) => ({ p, s: scorePage(p, needle) }))
            .filter((x) => x.s > 0)
            .sort((a, b) => b.s - a.s)
            .slice(0, 8)
            .map(({ p }) => ({
                group: 'Pages',
                title: p.title,
                text: p.role ? `${p.where} · as ${p.roleLabel} (switches role)` : p.where,
                href: p.href,
                Icon: p.Icon,
                role: p.role,
                roleLabel: p.roleLabel,
            }));
        return [...pages, ...remote];
    }, [needle, index_, remote, recent]);

    useEffect(() => setIndex(0), [needle, remote.length]);
    useEffect(() => {
        list.current?.querySelector<HTMLElement>(`[data-i="${index}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [index]);

    const go = (r: Result | undefined) => {
        if (!r) return;
        saveRecent({
            title: r.title,
            href: r.href,
            text: r.group === 'Recent' ? r.text : r.group === 'Pages' || r.group === 'Go to' ? r.text : `${r.group}${r.text ? ' · ' + r.text : ''}`,
        });
        setOpen(false);
        setQ('');
        if (r.role && nav && r.role !== nav.role) {
            router.patch('/settings/roles', { active_role: r.role }, { preserveScroll: true, onSuccess: () => router.visit(r.href) });
            return;
        }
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
                <span className="flex-1 text-left">Search pages, people, ideas…</span>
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
                <DialogContent className="top-0 flex h-dvh max-h-dvh translate-y-0 flex-col gap-0 overflow-hidden rounded-none p-0 sm:top-[10%] sm:h-auto sm:max-h-[80vh] sm:max-w-2xl sm:rounded-xl [&>button:last-child]:hidden">
                    <DialogTitle className="sr-only">Search</DialogTitle>
                    <div className="flex items-center gap-2 border-b px-4">
                        {loading ? (
                            <Loader2 className="text-muted-foreground size-4 animate-spin" />
                        ) : (
                            <Search className="text-muted-foreground size-4" />
                        )}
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
                            placeholder="Type a page, a person, an idea, a course… or words like “money” or “verify”"
                            aria-label="Search"
                            role="combobox"
                            aria-expanded
                            aria-controls="search-results"
                            className="h-14 flex-1 bg-transparent text-base outline-none sm:text-sm"
                        />
                        <button type="button" onClick={() => setOpen(false)} className="hover:bg-muted rounded-md p-2" aria-label="Close search">
                            <X className="size-4" />
                        </button>
                    </div>
                    <ul ref={list} id="search-results" className="flex-1 overflow-y-auto p-2 sm:max-h-[60vh]" role="listbox">
                        {results.length === 0 && !loading && (
                            <li className="text-muted-foreground p-6 text-center text-sm">
                                Nothing found for “{q}”. Try fewer words, or a word like “mentor”, “idea”, “money” or “settings”.
                            </li>
                        )}
                        {results.map((r, i) => {
                            const header = r.group !== lastGroup ? r.group : null;
                            lastGroup = r.group;
                            return (
                                <li key={r.group + r.href + i}>
                                    {header && <div className="text-muted-foreground px-2 pt-3 pb-1 text-xs font-semibold">{header}</div>}
                                    <button
                                        type="button"
                                        role="option"
                                        data-i={i}
                                        aria-selected={i === index}
                                        onMouseEnter={() => setIndex(i)}
                                        onClick={() => go(r)}
                                        className={cn('flex w-full items-center gap-3 rounded-lg px-2 py-2.5 text-left', i === index && 'bg-muted')}
                                    >
                                        <span className="bg-muted text-muted-foreground grid size-9 shrink-0 place-items-center rounded-lg">
                                            {r.Icon ? <r.Icon className="size-4" /> : <Icon name={r.icon ?? 'bell'} />}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-medium">
                                                <Highlight text={r.title} query={needle} />
                                            </span>
                                            {r.text && <span className="text-muted-foreground block truncate text-xs">{r.text}</span>}
                                        </span>
                                        {i === index && <CornerDownLeft className="text-muted-foreground hidden size-3.5 sm:block" />}
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                    <div className="text-muted-foreground hidden items-center gap-4 border-t px-4 py-2 text-xs sm:flex">
                        <span>↑ ↓ to move</span>
                        <span>Enter to open</span>
                        <span>Esc to close</span>
                        <span className="ml-auto">Press / or Ctrl K anywhere</span>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
