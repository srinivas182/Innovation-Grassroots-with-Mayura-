import { Link } from '@inertiajs/react';
import { ArrowRight, Check, Video } from 'lucide-react';
import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

import { AreaChart, Avatar, Bar, Chip, Donut, IconChip, Ring, SOLID, type Series, tone } from './kit';

/** S21 The panel types a role home can use. The server decides which panels each role gets. */
export type Ref = { label: string; href: string; primary?: boolean };
export type ChipData = { text: string; tone?: string } | null;
export type Item = { icon: string; tone?: string; title: string; text?: string | null; meta?: string | null; href?: string | null };

export type Panel =
    | ({ type: 'chart'; labels: string[]; series: Series[]; format?: 'rand' | 'number' } & Base)
    | ({ type: 'donut'; parts: { label: string; value: number; tone?: string }[]; center?: string; sub?: string; note?: string | null } & Base)
    | ({ type: 'cards'; cards: DealCard[] } & Base)
    | ({ type: 'journey'; steps: { label: string; sub: string; state: 'done' | 'now' | 'todo' }[] } & Base)
    | ({ type: 'raise'; pct: number; value: string; sub: string; stats: { value: string; label: string }[]; chip?: ChipData } & Base)
    | ({ type: 'funnel'; rows: { label: string; value: number; tone?: string }[] } & Base)
    | ({ type: 'tasks'; items: { text: string; done: boolean; href: string }[] } & Base)
    | ({ type: 'list'; items: Item[] } & Base)
    | ({ type: 'sessions'; days: { day: string; num: string; today: boolean; dot: boolean }[]; items: Session[] } & Base)
    | ({ type: 'requests'; chip?: ChipData; items: Request[]; actions?: Ref[] } & Base)
    | ({ type: 'health'; rows: HealthRow[] } & Base)
    | ({ type: 'stats'; items: { value: string; label: string }[] } & Base)
    | ({
          type: 'progress';
          items: { title: string; href: string; pct: number; text: string; chip?: ChipData }[];
          suggest?: { title: string; href: string; text: string }[];
      } & Base)
    | ({
          type: 'leaderboard';
          columns: string[];
          board: { rank: number; name: string; initials: string; tone: string; cells: string[]; points: number; me: boolean }[];
      } & Base);

type Base = { title: string; subtitle?: string | null; link?: Ref | null; empty?: string | null };
type DealCard = {
    name: string;
    line?: string | null;
    initials: string;
    tone: string;
    tags: { text: string; tone?: string }[];
    mentor?: string | null;
    detail?: string | null;
    raised?: number;
    target?: number;
    meta?: string | null;
    chip?: ChipData;
    href: string;
};
type Session = { time: string; when: string; title: string; text: string; chip?: ChipData; join?: string | null; href?: string | null };
type Request = { name: string; initials: string; tone: string; text: string; match: number | null; href: string; meta?: string | null };
type HealthRow = {
    name: string;
    initials: string;
    tone: string;
    stage: string;
    progress: number;
    progressText: string;
    last: string;
    chip: ChipData;
    href: string;
};

export const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(Math.round(n))}`;

export function Go({ href, children, className }: { href?: string | null; children: ReactNode; className?: string }) {
    if (!href) return <div className={className}>{children}</div>;
    return /^https?:\/\//.test(href) ? (
        <a href={href} target="_blank" rel="noreferrer" className={className}>
            {children}
        </a>
    ) : (
        <Link href={href} className={className}>
            {children}
        </Link>
    );
}

export function Card({
    title,
    subtitle,
    link,
    right,
    children,
    className,
}: {
    title?: string;
    subtitle?: string | null;
    link?: Ref | null;
    right?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('bg-card min-w-0 rounded-2xl border p-5 shadow-[0_1px_2px_rgb(11_27_43/0.04)]', className)} aria-label={title}>
            {title && (
                <div className="mb-4 flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <h2 className="font-display text-[15px] font-semibold">{title}</h2>
                        {subtitle && <p className="text-muted-foreground mt-0.5 text-xs">{subtitle}</p>}
                    </div>
                    {right}
                    {link && (
                        <Link
                            href={link.href}
                            className="text-primary -my-2.5 inline-flex shrink-0 items-center gap-1 py-2.5 text-[13px] font-semibold hover:underline"
                        >
                            {link.label} <ArrowRight className="size-3.5" />
                        </Link>
                    )}
                </div>
            )}
            {children}
        </section>
    );
}

function Empty({ text }: { text: string }) {
    return <p className="text-muted-foreground bg-muted/50 rounded-xl border border-dashed p-6 text-center text-sm">{text}</p>;
}

export function ItemRow({ item }: { item: Item }) {
    return (
        <Go href={item.href} className="group hover:bg-muted/60 -mx-2 flex items-center gap-3 rounded-xl px-2 py-2.5">
            <IconChip name={item.icon} t={item.tone} />
            <div className="min-w-0 flex-1">
                <div className="truncate text-[13px] font-semibold group-hover:underline">{item.title}</div>
                {item.text && <div className="text-muted-foreground truncate text-xs">{item.text}</div>}
            </div>
            {item.meta && <div className="text-muted-foreground shrink-0 text-xs">{item.meta}</div>}
        </Go>
    );
}

export function PanelView({ panel: p }: { panel: Panel }) {
    switch (p.type) {
        case 'chart': {
            const blank = !!p.empty;
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    {blank ? (
                        <Empty text={p.empty!} />
                    ) : (
                        <>
                            <AreaChart labels={p.labels} series={p.series} format={p.format} />
                            <div className="text-muted-foreground mt-2 flex flex-wrap gap-4 text-xs">
                                {p.series.map((s) => (
                                    <span key={s.name} className="inline-flex items-center gap-2">
                                        <i
                                            className="inline-block w-3"
                                            style={
                                                s.dashed
                                                    ? { borderTop: `2px dashed ${SOLID[tone(s.tone)]}` }
                                                    : { height: 3, background: SOLID[tone(s.tone)] }
                                            }
                                        />
                                        {s.name}
                                    </span>
                                ))}
                            </div>
                        </>
                    )}
                </Card>
            );
        }
        case 'donut': {
            const total = p.parts.reduce((a, x) => a + x.value, 0);
            const shares = wholePercents(p.parts.map((x) => x.value));
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    {p.parts.length === 0 ? (
                        <Empty text={p.empty ?? 'Nothing to show yet.'} />
                    ) : (
                        <div className="flex flex-wrap items-center gap-5">
                            <Donut parts={p.parts} center={p.center} sub={p.sub} />
                            <ul className="min-w-40 flex-1 space-y-2 text-xs">
                                {p.parts.map((x, i) => (
                                    <li key={x.label} className="flex items-center gap-2">
                                        <i className="size-2.5 rounded-[3px]" style={{ background: SOLID[tone(x.tone)] }} />
                                        <span className="flex-1">{x.label}</span>
                                        <b title={`${x.value} of ${total}`}>{shares[i]}%</b>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {p.note && <p className="tone-amber mt-4 rounded-xl bg-[var(--tone-soft)] p-3 text-xs text-[var(--tone)]">{p.note}</p>}
                </Card>
            );
        }
        case 'cards':
            return (
                <div className="min-w-0">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="font-display text-base font-semibold">{p.title}</h2>
                        {p.link && (
                            <Link
                                href={p.link.href}
                                className="text-primary -my-2.5 inline-flex items-center gap-1 py-2.5 text-[13px] font-semibold hover:underline"
                            >
                                {p.link.label} <ArrowRight className="size-3.5" />
                            </Link>
                        )}
                    </div>
                    {p.cards.length === 0 ? (
                        <Empty text={p.empty ?? 'Nothing here yet.'} />
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            {p.cards.map((c) => (
                                <DealCardView key={c.href} card={c} />
                            ))}
                        </div>
                    )}
                </div>
            );
        case 'journey':
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    <ol className="grid grid-cols-2 gap-y-5 sm:grid-cols-4 lg:flex lg:items-start">
                        {p.steps.map((s, i) => (
                            <li key={s.label} className="relative flex flex-1 flex-col items-center gap-2 text-center">
                                {i < p.steps.length - 1 && (
                                    <span
                                        aria-hidden
                                        className={cn(
                                            'absolute top-4 left-[calc(50%+20px)] hidden h-[3px] w-[calc(100%-40px)] rounded lg:block',
                                            s.state === 'done' ? 'bg-primary' : 'bg-muted',
                                        )}
                                    />
                                )}
                                <span
                                    className={cn(
                                        'z-10 grid size-8 place-items-center rounded-full text-xs font-bold',
                                        s.state === 'done' && 'bg-primary text-primary-foreground',
                                        s.state === 'now' && 'border-primary text-primary bg-card ring-primary/15 border-[3px] ring-4',
                                        s.state === 'todo' && 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {s.state === 'done' ? <Check className="size-4" /> : i + 1}
                                </span>
                                <span className="text-xs font-semibold">{s.label}</span>
                                <span className="text-muted-foreground -mt-1 px-1 text-[11px]">{s.sub}</span>
                            </li>
                        ))}
                    </ol>
                </Card>
            );
        case 'raise':
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link} right={p.chip ? <Chip t={p.chip.tone}>{p.chip.text}</Chip> : null}>
                    <div className="flex flex-wrap items-center gap-6">
                        <Ring pct={p.pct} size={116} />
                        <div className="min-w-48 flex-1">
                            <div className="font-display text-[26px] font-bold tracking-tight">{p.value}</div>
                            <div className="text-muted-foreground text-xs">{p.sub}</div>
                            <Bar pct={p.pct} className="my-3 h-2.5" />
                            <div className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-xs">
                                {p.stats.map((s) => (
                                    <span key={s.label}>
                                        <b className="text-foreground">{s.value}</b> {s.label}
                                    </span>
                                ))}
                            </div>
                        </div>
                    </div>
                </Card>
            );
        case 'funnel': {
            const max = Math.max(1, ...p.rows.map((r) => r.value));
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    {p.empty && <p className="text-muted-foreground mb-3 text-xs">{p.empty}</p>}
                    <div className="space-y-2.5">
                        {p.rows.map((r) => (
                            <div key={r.label} className="flex items-center gap-3">
                                <span className="text-muted-foreground w-32 shrink-0 text-xs">{r.label}</span>
                                <div className="flex-1">
                                    <div
                                        className="flex h-7 items-center rounded-lg px-2.5 text-xs font-bold text-white"
                                        style={{ width: `${Math.max(9, (r.value / max) * 100)}%`, background: SOLID[tone(r.tone)] }}
                                    >
                                        {r.value}
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </Card>
            );
        }
        case 'tasks': {
            const done = p.items.filter((t) => t.done).length;
            return (
                <Card
                    title={p.title}
                    subtitle={p.subtitle}
                    right={<span className="text-muted-foreground text-xs">{`${done} of ${p.items.length} done`}</span>}
                >
                    <Bar pct={(done / Math.max(1, p.items.length)) * 100} className="mb-2" />
                    <ul>
                        {p.items.map((t) => (
                            <li key={t.text} className="border-t first:border-t-0">
                                <Link href={t.href} className="hover:bg-muted/60 -mx-2 flex items-center gap-3 rounded-lg px-2 py-2.5 text-[13px]">
                                    <span
                                        className={cn(
                                            'grid size-5 shrink-0 place-items-center rounded-md border-2',
                                            t.done ? 'bg-primary border-primary text-white' : 'border-input',
                                        )}
                                    >
                                        {t.done && <Check className="size-3" strokeWidth={3} />}
                                    </span>
                                    <span className={cn('flex-1', t.done ? 'text-muted-foreground line-through' : 'font-medium')}>{t.text}</span>
                                    {!t.done && <ArrowRight className="text-muted-foreground size-3.5" />}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>
            );
        }
        case 'list':
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    {p.items.length === 0 ? (
                        <Empty text={p.empty ?? 'Nothing here yet.'} />
                    ) : (
                        p.items.map((it, i) => <ItemRow key={it.title + i} item={it} />)
                    )}
                </Card>
            );
        case 'sessions':
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    <div className="mb-3 grid grid-cols-7 gap-1.5">
                        {p.days.map((d) => (
                            <div
                                key={d.day}
                                className={cn(
                                    'rounded-xl border py-2 text-center text-[11px]',
                                    d.today ? 'bg-navy border-navy text-white/70' : 'text-muted-foreground',
                                )}
                            >
                                {d.day}
                                <b className={cn('font-display block text-base', d.today ? 'text-white' : 'text-foreground')}>{d.num}</b>
                                <i className={cn('mx-auto mt-0.5 block size-1.5 rounded-full', d.dot ? 'bg-primary' : 'bg-transparent')} />
                            </div>
                        ))}
                    </div>
                    {p.items.length === 0 ? (
                        <Empty text={p.empty ?? 'Nothing booked.'} />
                    ) : (
                        <div className="space-y-2">
                            {p.items.map((s) => (
                                <div key={s.time + s.title} className="bg-muted/40 flex items-center gap-3 rounded-xl border p-3">
                                    <div className="w-14 shrink-0 text-center">
                                        <b className="font-display block text-base">{s.time}</b>
                                        <span className="text-muted-foreground text-[11px]">{s.when}</span>
                                    </div>
                                    <Go href={s.href} className="min-w-0 flex-1">
                                        <div className="truncate text-[13px] font-semibold">{s.title}</div>
                                        <div className="text-muted-foreground truncate text-xs">{s.text}</div>
                                    </Go>
                                    {s.join ? (
                                        <a
                                            href={s.join}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="bg-primary text-primary-foreground inline-flex h-8 items-center gap-1.5 rounded-lg px-3 text-xs font-semibold"
                                        >
                                            <Video className="size-3.5" /> Join
                                        </a>
                                    ) : (
                                        s.chip && <Chip t={s.chip.tone}>{s.chip.text}</Chip>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </Card>
            );
        case 'requests':
            return (
                <Card title={p.title} subtitle={p.subtitle} right={p.chip ? <Chip t={p.chip.tone}>{p.chip.text}</Chip> : null}>
                    {p.items.length === 0 ? (
                        <Empty text={p.empty ?? 'Nothing waiting.'} />
                    ) : (
                        <div className="space-y-2.5">
                            {p.items.map((r) => (
                                <Link key={r.href} href={r.href} className="hover:border-primary/40 flex items-center gap-3 rounded-xl border p-3">
                                    <Avatar initials={r.initials} t={r.tone} />
                                    <div className="min-w-0 flex-1">
                                        <div className="truncate text-[13px] font-semibold">{r.name}</div>
                                        <div className="text-muted-foreground truncate text-xs">{r.text}</div>
                                        {r.meta && <div className="tone-amber mt-0.5 text-[11px] font-semibold text-[var(--tone)]">{r.meta}</div>}
                                    </div>
                                    {r.match !== null && (
                                        <div className="text-center">
                                            <Ring pct={r.match} size={46} t={r.match >= 75 ? 'green' : 'amber'} label={String(r.match)} />
                                            <div className="text-muted-foreground text-[10px]">match</div>
                                        </div>
                                    )}
                                </Link>
                            ))}
                        </div>
                    )}
                    {p.actions && (
                        <div className="mt-4 flex flex-wrap gap-2">
                            {p.actions.map((a) => (
                                <Link
                                    key={a.href}
                                    href={a.href}
                                    className={cn(
                                        'inline-flex h-9 flex-1 items-center justify-center rounded-lg px-3 text-[13px] font-semibold',
                                        a.primary ? 'bg-primary text-primary-foreground' : 'hover:bg-muted border',
                                    )}
                                >
                                    {a.label}
                                </Link>
                            ))}
                        </div>
                    )}
                </Card>
            );
        case 'health':
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    {p.rows.length === 0 ? (
                        <Empty text={p.empty ?? 'Nothing yet.'} />
                    ) : (
                        // QA GE-042 Fits the card: Stage and Last session fold under the team name when the card is narrow, so there is no sideways scroll bar.
                        <div className="@container">
                            <table className="w-full text-[13px]">
                                <thead>
                                    <tr className="text-muted-foreground text-left text-[11px] font-semibold tracking-wide">
                                        <th className="pb-2 font-semibold">Team</th>
                                        <th className="hidden pb-2 font-semibold @xl:table-cell">Stage</th>
                                        <th className="pb-2 font-semibold">Goals</th>
                                        <th className="hidden pb-2 font-semibold @xl:table-cell">Last session</th>
                                        <th className="pb-2 font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {p.rows.map((r) => (
                                        <tr key={r.href} className="border-t align-middle">
                                            <td className="py-2.5 pr-3">
                                                <Link href={r.href} className="flex items-center gap-2.5 font-semibold hover:underline">
                                                    <Avatar initials={r.initials} t={r.tone} size={28} />
                                                    <span className="min-w-0">
                                                        {r.name}
                                                        <span className="text-muted-foreground block text-[11px] font-normal @xl:hidden">
                                                            {r.stage} · {r.last}
                                                        </span>
                                                    </span>
                                                </Link>
                                            </td>
                                            <td className="hidden @xl:table-cell">{r.stage}</td>
                                            <td className="w-28 pr-3 @xl:w-36">
                                                <Bar pct={r.progress} t={r.progress >= 50 ? 'green' : 'amber'} />
                                                <span className="text-muted-foreground text-[11px]">{r.progressText}</span>
                                            </td>
                                            <td className="text-muted-foreground hidden @xl:table-cell">{r.last}</td>
                                            <td>{r.chip && <Chip t={r.chip.tone}>{r.chip.text}</Chip>}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            );
        case 'stats':
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    <div className="grid grid-cols-2 gap-2.5">
                        {p.items.map((s) => (
                            <div key={s.label} className="bg-muted/50 rounded-xl p-3">
                                <b className="font-display block text-[22px]">{s.value}</b>
                                <span className="text-muted-foreground text-xs">{s.label}</span>
                            </div>
                        ))}
                    </div>
                </Card>
            );
        case 'progress':
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    {p.items.length === 0 && <Empty text={p.empty ?? 'Nothing started yet.'} />}
                    <div className="space-y-1">
                        {p.items.map((c) => (
                            <Link key={c.href} href={c.href} className="hover:bg-muted/60 -mx-2 flex items-center gap-3 rounded-xl px-2 py-2.5">
                                <Ring pct={c.pct} size={44} label={`${c.pct}`} />
                                <div className="min-w-0 flex-1">
                                    <div className="truncate text-[13px] font-semibold">{c.title}</div>
                                    <div className="text-muted-foreground truncate text-xs">{c.text}</div>
                                </div>
                                {c.chip && <Chip t={c.chip.tone}>{c.chip.text}</Chip>}
                            </Link>
                        ))}
                    </div>
                    {p.suggest && p.suggest.length > 0 && (
                        <div className="mt-3 border-t pt-3">
                            <div className="text-muted-foreground mb-1 text-[11px] font-semibold tracking-wide">SUGGESTED NEXT</div>
                            {p.suggest.map((s) => (
                                <ItemRow key={s.href} item={{ icon: 'book', tone: 'blue', title: s.title, text: s.text, href: s.href }} />
                            ))}
                        </div>
                    )}
                </Card>
            );
        case 'leaderboard':
            return (
                <Card title={p.title} subtitle={p.subtitle} link={p.link}>
                    {p.board.length === 0 ? (
                        <Empty text={p.empty ?? 'No ambassadors yet.'} />
                    ) : (
                        <>
                            {/* S41a On phones the leaderboard is a ranked list, not a table. */}
                            <ol className="divide-y sm:hidden">
                                {p.board.map((r) => (
                                    <li key={r.rank} className={cn('flex items-center gap-3 py-2.5', r.me && 'bg-primary/5 -mx-2 rounded-lg px-2')}>
                                        <span className="w-5 text-center font-bold">{r.rank}</span>
                                        <Avatar initials={r.initials} t={r.tone} size={32} />
                                        <span className="min-w-0 flex-1">
                                            <span className="flex items-center gap-1.5 font-semibold">
                                                {r.name}
                                                {r.me && <Chip t="green">You</Chip>}
                                            </span>
                                            <span className="text-muted-foreground block text-xs">
                                                {p.columns
                                                    .slice(1, 1 + r.cells.length)
                                                    .map((c, i) => `${r.cells[i]} ${c.toLowerCase()}`)
                                                    .join(' · ')}
                                            </span>
                                        </span>
                                        <span className="font-display text-lg font-bold">{r.points}</span>
                                    </li>
                                ))}
                            </ol>
                            <table className="hidden w-full text-[13px] sm:table">
                                <thead>
                                    <tr className="text-muted-foreground text-left text-[11px] font-semibold">
                                        <th className="pb-2">#</th>
                                        {p.columns.map((c) => (
                                            <th key={c} className="pb-2 font-semibold">
                                                {c}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {p.board.map((r) => (
                                        <tr key={r.rank} className={cn('border-t', r.me && 'bg-primary/5')}>
                                            <td className="py-2.5 font-bold">{r.rank}</td>
                                            <td className="flex items-center gap-2 py-2.5 font-semibold">
                                                <Avatar initials={r.initials} t={r.tone} size={26} />
                                                {r.name}
                                                {r.me && <Chip t="green">You</Chip>}
                                            </td>
                                            {r.cells.map((c, i) => (
                                                <td key={i}>{c}</td>
                                            ))}
                                            <td className="font-display font-bold">{r.points}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </>
                    )}
                </Card>
            );
    }
}

function DealCardView({ card: c }: { card: DealCard }) {
    const col = SOLID[tone(c.tone)];
    const pct = c.target ? Math.min(100, Math.round(((c.raised ?? 0) / c.target) * 100)) : 0;
    return (
        <Link
            href={c.href}
            className="group bg-card flex flex-col overflow-hidden rounded-2xl border transition hover:-translate-y-0.5 hover:shadow-lg"
        >
            <div className="relative h-20" style={{ background: `linear-gradient(120deg, ${col}, ${col}99)` }}>
                {c.chip && (
                    <Chip t={c.chip.tone} className="absolute top-2.5 right-2.5 shadow-sm">
                        {c.chip.text}
                    </Chip>
                )}
                <Avatar initials={c.initials} t={c.tone} size={44} className="border-card absolute -bottom-5 left-4 border-[3px]" />
            </div>
            <div className="flex flex-1 flex-col gap-2 px-4 pt-7 pb-4">
                <div className="font-display text-[15px] font-bold group-hover:underline">{c.name}</div>
                {c.line && <div className="text-muted-foreground -mt-1.5 line-clamp-1 text-xs">{c.line}</div>}
                <div className="flex flex-wrap gap-1.5">
                    {c.tags.map((t) => (
                        <Chip key={t.text} t={t.tone}>
                            {t.text}
                        </Chip>
                    ))}
                </div>
                {c.mentor && (
                    <div className="text-muted-foreground flex items-center gap-1.5 text-xs">
                        <Avatar
                            initials={c.mentor
                                .split(' ')
                                .map((w) => w[0])
                                .join('')
                                .slice(0, 2)}
                            t="green"
                            size={20}
                        />
                        Mentor-approved by <b className="text-foreground">{c.mentor}</b>
                    </div>
                )}
                {c.detail && <div className="text-muted-foreground line-clamp-1 text-xs">{c.detail}</div>}
                {c.target ? (
                    <div className="mt-auto pt-1">
                        <Bar pct={pct} />
                        <div className="text-muted-foreground mt-1.5 flex justify-between text-xs">
                            <span>
                                <b className="text-foreground">{rand(c.raised ?? 0)}</b> of {rand(c.target)}
                            </span>
                            <span>{c.meta}</span>
                        </div>
                    </div>
                ) : (
                    c.meta && <div className="text-muted-foreground mt-auto text-xs">{c.meta}</div>
                )}
            </div>
        </Link>
    );
}

/** QA GE-017 Whole percentages that always add up to 100 (largest remainder), so a chart never shows 99%. */
function wholePercents(values: number[]): number[] {
    const total = values.reduce((a, v) => a + v, 0);
    if (total === 0) return values.map(() => 0);
    const raw = values.map((v) => (v / total) * 100);
    const out = raw.map(Math.floor);
    let left = 100 - out.reduce((a, v) => a + v, 0);
    raw.map((r, i) => [r - Math.floor(r), i] as const)
        .sort((a, b) => b[0] - a[0])
        .forEach(([, i]) => {
            if (left > 0) {
                out[i] += 1;
                left -= 1;
            }
        });
    return out;
}
