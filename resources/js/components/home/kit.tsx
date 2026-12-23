import { cn } from '@/lib/utils';
import {
    Bell,
    BookOpen,
    Briefcase,
    CalendarDays,
    CheckCircle2,
    CircleDollarSign,
    Clock,
    Eye,
    FileText,
    Flag,
    Flame,
    Heart,
    IdCard,
    KeyRound,
    Lightbulb,
    LineChart,
    type LucideIcon,
    MessageSquare,
    PenLine,
    PieChart,
    Rocket,
    ShieldCheck,
    Star,
    Target,
    Users,
} from 'lucide-react';
import { type ReactNode } from 'react';

/** S21 Shared pieces for the role home pages: tones, icons, chips and small SVG charts. */
export type Tone = 'green' | 'teal' | 'blue' | 'violet' | 'amber' | 'orange' | 'rose' | 'red' | 'slate';

export const ICONS: Record<string, LucideIcon> = {
    pie: PieChart,
    coin: CircleDollarSign,
    eye: Eye,
    check: CheckCircle2,
    pen: PenLine,
    shield: ShieldCheck,
    doc: FileText,
    msg: MessageSquare,
    rocket: Rocket,
    users: Users,
    brief: Briefcase,
    clock: Clock,
    chart: LineChart,
    calendar: CalendarDays,
    star: Star,
    target: Target,
    book: BookOpen,
    spark: Flame,
    key: KeyRound,
    bulb: Lightbulb,
    flag: Flag,
    heart: Heart,
    id: IdCard,
    bell: Bell,
};

/** Solid chart colours that read on light and dark cards. */
export const SOLID: Record<Tone, string> = {
    green: '#0b7f67',
    teal: '#0e7f7f',
    blue: '#2f6bd6',
    violet: '#7a5de6',
    amber: '#e5a02a',
    orange: '#e2683b',
    rose: '#d4497f',
    red: '#d4524b',
    slate: '#5f7282',
};

export const tone = (t?: string | null): Tone => (t && t in SOLID ? (t as Tone) : 'slate');

export function Icon({ name, className }: { name: string; className?: string }) {
    const C = ICONS[name] ?? Bell;
    return <C aria-hidden className={cn('size-4', className)} />;
}

export function IconChip({ name, t, size = 'md' }: { name: string; t?: string; size?: 'sm' | 'md' }) {
    return (
        <span
            className={cn(
                `tone-${tone(t)} inline-grid shrink-0 place-items-center bg-[var(--tone-soft)] text-[var(--tone)]`,
                size === 'sm' ? 'size-7 rounded-lg' : 'size-9 rounded-xl',
            )}
        >
            <Icon name={name} className={size === 'sm' ? 'size-3.5' : 'size-4'} />
        </span>
    );
}

export function Chip({ t, children, className }: { t?: string; children: ReactNode; className?: string }) {
    return (
        <span
            className={cn(
                `tone-${tone(t)} inline-flex items-center gap-1 rounded-full bg-[var(--tone-soft)] px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap text-[var(--tone)]`,
                className,
            )}
        >
            {children}
        </span>
    );
}

export function Avatar({ initials, t, size = 36, className }: { initials: string; t?: string; size?: number; className?: string }) {
    const c = SOLID[tone(t)];
    return (
        <span
            aria-hidden
            className={cn('font-display inline-grid shrink-0 place-items-center font-bold text-white', className)}
            style={{
                width: size,
                height: size,
                borderRadius: size * 0.28,
                background: `linear-gradient(135deg, ${c}, ${c}cc)`,
                fontSize: size * 0.36,
            }}
        >
            {initials}
        </span>
    );
}

export function Bar({ pct, t = 'green', className, label }: { pct: number; t?: string; className?: string; label?: string }) {
    return (
        <div
            className={cn('bg-muted h-2 overflow-hidden rounded-full', className)}
            role="progressbar"
            aria-label={label ?? `${Math.round(pct)}% complete`}
            aria-valuenow={Math.round(pct)}
            aria-valuemin={0}
            aria-valuemax={100}
        >
            <div className="h-full rounded-full" style={{ width: `${Math.max(0, Math.min(100, pct))}%`, background: SOLID[tone(t)] }} />
        </div>
    );
}

export function Sparkline({ values, t = 'green', width = 96, height = 30 }: { values: number[]; t?: string; width?: number; height?: number }) {
    if (values.length < 2 || values.every((v) => v === values[0])) {
        return null;
    }
    const max = Math.max(...values);
    const min = Math.min(...values);
    const pts = values.map((v, i) => [(i * width) / (values.length - 1), height - 3 - ((v - min) / (max - min || 1)) * (height - 6)]);
    const d = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join(' ');
    const c = SOLID[tone(t)];
    return (
        <svg width={width} height={height} viewBox={`0 0 ${width} ${height}`} aria-hidden className="shrink-0">
            <path d={`${d} L${width} ${height} L0 ${height}Z`} fill={c} opacity={0.14} />
            <path d={d} fill="none" stroke={c} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

export const formatValue = (v: number, format: 'rand' | 'number') => {
    if (format === 'rand') {
        if (v >= 1_000_000) return `R${(v / 1_000_000).toFixed(1).replace(/\.0$/, '')}m`;
        if (v >= 1000) return `R${Math.round(v / 1000)}k`;
        return `R${Math.round(v)}`;
    }
    return v >= 1000 ? `${(v / 1000).toFixed(1).replace(/\.0$/, '')}k` : `${Math.round(v)}`;
};

export interface Series {
    name: string;
    values: number[];
    tone?: string;
    dashed?: boolean;
}

/** A responsive area chart with a dashed comparison line. Pure SVG: no chart library to load. */
export function AreaChart({ labels, series, format = 'number' }: { labels: string[]; series: Series[]; format?: 'rand' | 'number' }) {
    const w = 640;
    const h = 220;
    const pl = 46;
    const pb = 24;
    const iw = w - pl - 10;
    const ih = h - pb - 10;
    const all = series.flatMap((s) => s.values);
    const max = Math.max(1, ...all) * 1.15;
    const n = Math.max(2, labels.length);
    const x = (i: number) => pl + (i * iw) / (n - 1);
    const y = (v: number) => 10 + ih - (v / max) * ih;
    const path = (vs: number[]) => vs.map((v, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(v).toFixed(1)}`).join(' ');
    const id = `g${series.map((s) => s.name).join('').length}${labels.length}`;
    const main = series.find((s) => !s.dashed) ?? series[0];
    const mc = SOLID[tone(main?.tone)];
    const last = (main?.values.length ?? 1) - 1;

    return (
        <svg viewBox={`0 0 ${w} ${h}`} className="w-full" role="img" aria-label={`${main?.name ?? 'Chart'} over time`}>
            <defs>
                <linearGradient id={id} x1="0" x2="0" y1="0" y2="1">
                    <stop offset="0" stopColor={mc} stopOpacity={0.25} />
                    <stop offset="1" stopColor={mc} stopOpacity={0} />
                </linearGradient>
            </defs>
            {[0, 1, 2, 3, 4].map((k) => {
                const v = (max * k) / 4;
                return (
                    <g key={k}>
                        <line x1={pl} x2={w - 10} y1={y(v)} y2={y(v)} className="stroke-border" />
                        <text x={pl - 8} y={y(v) + 4} fontSize={10.5} textAnchor="end" className="fill-muted-foreground">
                            {formatValue(v, format)}
                        </text>
                    </g>
                );
            })}
            {labels.map((l, i) => (
                <text key={l + i} x={x(i)} y={h - 6} fontSize={10.5} textAnchor="middle" className="fill-muted-foreground">
                    {l}
                </text>
            ))}
            {series
                .filter((s) => s.dashed)
                .map((s) => (
                    <path key={s.name} d={path(s.values)} fill="none" stroke={SOLID[tone(s.tone)]} strokeWidth={2} strokeDasharray="5 5" />
                ))}
            {main && (
                <>
                    <path d={`${path(main.values)} L${x(last)} ${10 + ih} L${pl} ${10 + ih}Z`} fill={`url(#${id})`} />
                    <path d={path(main.values)} fill="none" stroke={mc} strokeWidth={2.5} strokeLinejoin="round" />
                    <circle cx={x(last)} cy={y(main.values[last] ?? 0)} r={5} className="fill-card" stroke={mc} strokeWidth={2.5} />
                </>
            )}
        </svg>
    );
}

export function Donut({
    parts,
    center,
    sub,
    size = 150,
}: {
    parts: { label: string; value: number; tone?: string }[];
    center?: string;
    sub?: string;
    size?: number;
}) {
    const th = 22;
    const r = (size - th) / 2;
    const c = 2 * Math.PI * r;
    const total = parts.reduce((a, p) => a + p.value, 0) || 1;
    let off = 0;
    return (
        <svg
            width={size}
            height={size}
            role="img"
            aria-label={parts.map((p) => `${p.label} ${Math.round((p.value / total) * 100)}%`).join(', ')}
            className="shrink-0"
        >
            <circle cx={size / 2} cy={size / 2} r={r} fill="none" className="stroke-muted" strokeWidth={th} />
            {parts.map((p) => {
                const len = (p.value / total) * c;
                const el = (
                    <circle
                        key={p.label}
                        cx={size / 2}
                        cy={size / 2}
                        r={r}
                        fill="none"
                        stroke={SOLID[tone(p.tone)]}
                        strokeWidth={th}
                        strokeDasharray={`${Math.max(0, len - (parts.length > 1 ? 2 : 0))} ${c}`}
                        strokeDashoffset={-off}
                        transform={`rotate(-90 ${size / 2} ${size / 2})`}
                    />
                );
                off += len;
                return el;
            })}
            <text x="50%" y="48%" textAnchor="middle" fontSize={19} fontWeight={700} className="fill-foreground font-display">
                {center}
            </text>
            <text x="50%" y="62%" textAnchor="middle" fontSize={10.5} className="fill-muted-foreground">
                {sub}
            </text>
        </svg>
    );
}

export function Ring({ pct, size = 64, t = 'green', label }: { pct: number; size?: number; t?: string; label?: string }) {
    const th = Math.max(5, size / 10);
    const r = (size - th) / 2;
    const c = 2 * Math.PI * r;
    return (
        <svg width={size} height={size} role="img" aria-label={`${pct}%`} className="shrink-0">
            <circle cx={size / 2} cy={size / 2} r={r} fill="none" className="stroke-muted" strokeWidth={th} />
            <circle
                cx={size / 2}
                cy={size / 2}
                r={r}
                fill="none"
                stroke={SOLID[tone(t)]}
                strokeWidth={th}
                strokeLinecap="round"
                strokeDasharray={`${(c * Math.min(100, pct)) / 100} ${c}`}
                transform={`rotate(-90 ${size / 2} ${size / 2})`}
            />
            <text x="50%" y="55%" textAnchor="middle" fontSize={size / 4.6} fontWeight={700} className="fill-foreground font-display">
                {label ?? `${pct}%`}
            </text>
        </svg>
    );
}
