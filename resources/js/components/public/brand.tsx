import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';

/** S63 Brand colours for the public site, in order: leaf green, sun, sky, berry. */
export const BRAND = { green: '#0b5f46', leaf: '#1fa971', sun: '#f7b32b', sky: '#2f80ed', berry: '#d6336c', ink: '#10233a' };
const BAND = [BRAND.sun, BRAND.berry, BRAND.sky, BRAND.leaf];

/** A row of small coloured triangles that ties every public page together (decorative). */
export function PatternBand({ className }: { className?: string }) {
    return (
        <svg className={cn('block h-3 w-full', className)} aria-hidden preserveAspectRatio="none" viewBox="0 0 480 12">
            {Array.from({ length: 40 }, (_, i) => (
                <path key={i} d={`M${i * 12} 12 L${i * 12 + 6} 0 L${i * 12 + 12} 12 Z`} fill={BAND[i % 4]} />
            ))}
        </svg>
    );
}

/** Coloured top band for public pages, the same green as the home page, with the pattern band under it. */
export function PageHero({ kicker, title, children }: { kicker: string; title: string; children?: ReactNode }) {
    return (
        <section className="relative overflow-hidden bg-[linear-gradient(135deg,#0b5f46,#0d7a58)] text-white">
            <svg className="absolute -top-24 -right-24 hidden size-80 opacity-90 md:block" viewBox="0 0 100 100" aria-hidden>
                <circle cx="50" cy="50" r="50" fill={BRAND.sun} opacity=".9" />
                <circle cx="50" cy="50" r="36" fill="#ffc94d" />
            </svg>
            <div className="relative mx-auto max-w-6xl px-4 py-12 md:px-6 md:py-16">
                <p className="inline-flex rounded-full bg-white/10 px-3 py-1 text-sm font-medium text-[#ffd36b]">{kicker}</p>
                <h1 className="font-display mt-4 max-w-3xl text-4xl font-semibold tracking-tight md:text-5xl">{title}</h1>
                {children && <div className="mt-4 max-w-2xl text-lg text-white/85">{children}</div>}
            </div>
            <PatternBand />
        </section>
    );
}

/** Illustrated hero: founders around a solar prototype under the sun (decorative; real photos can replace it). */
export function HeroIllustration() {
    return (
        <svg viewBox="0 0 520 420" className="h-auto w-full" aria-hidden>
            <circle cx="320" cy="190" r="170" fill={BRAND.sun} />
            <circle cx="320" cy="190" r="120" fill="#ffc94d" />
            <path d="M0 330 Q260 270 520 320 L520 420 L0 420 Z" fill={BRAND.leaf} />
            <path d="M0 360 Q280 320 520 370 L520 420 L0 420 Z" fill="#17935f" />
            {/* solar panel prototype */}
            <g transform="translate(250 180) skewX(-14)">
                <rect width="130" height="80" rx="6" fill={BRAND.sky} />
                <path d="M43 0v80M87 0v80M0 27h130M0 53h130" stroke="#bcd7ff" strokeWidth="2" />
            </g>
            <rect x="294" y="260" width="8" height="70" fill={BRAND.ink} />
            <rect x="330" y="292" width="58" height="34" rx="6" fill="#fff" />
            {/* founder in berry */}
            <circle cx="150" cy="232" r="22" fill="#8a4b2a" />
            <path d="M150 226a22 22 0 0 1 22 6h-44a22 22 0 0 1 22-6z" fill={BRAND.ink} />
            <path d="M112 330c0-50 18-78 38-78s38 28 38 78z" fill={BRAND.berry} />
            {/* founder in ink with a phone */}
            <circle cx="218" cy="250" r="20" fill="#5a3418" />
            <path d="M184 330c0-42 14-62 34-62s34 20 34 62z" fill={BRAND.ink} />
            <rect x="232" y="282" width="26" height="18" rx="3" fill="#fff" />
            {/* mentor in sun */}
            <circle cx="452" cy="244" r="20" fill="#6b3d1e" />
            <path d="M432 240a20 20 0 0 1 40 0v4h-40z" fill={BRAND.ink} />
            <path d="M418 330c0-46 14-70 34-70s34 24 34 70z" fill="#f2a516" />
        </svg>
    );
}

/** One stop on the colour-coded journey. */
export function JourneyCard({
    icon: Icon,
    title,
    text,
    who,
    tone,
}: {
    icon: LucideIcon;
    title: string;
    text: string;
    who: string;
    tone: 'sun' | 'berry' | 'sky' | 'leaf' | 'ink';
}) {
    const tones = {
        sun: ['bg-[#fff4dc]', 'bg-[#f7b32b] text-[#10233a]', 'bg-white text-[#10233a]'],
        berry: ['bg-[#fde8ef]', 'bg-[#d6336c] text-white', 'bg-white text-[#10233a]'],
        sky: ['bg-[#e8f1fd]', 'bg-[#2f80ed] text-white', 'bg-white text-[#10233a]'],
        leaf: ['bg-[#e4f5ec]', 'bg-[#1fa971] text-white', 'bg-white text-[#10233a]'],
        ink: ['bg-[#10233a] text-white', 'bg-[#f7b32b] text-[#10233a]', 'bg-[#f7b32b] text-[#10233a]'],
    }[tone];
    return (
        <li className={cn('relative flex flex-col rounded-3xl p-5', tones[0])}>
            <span className={cn('flex size-12 items-center justify-center rounded-full', tones[1])}>
                <Icon className="size-6" aria-hidden />
            </span>
            <h3 className="font-display mt-4 text-lg font-semibold">{title}</h3>
            <p className={cn('mt-1.5 flex-1 text-sm', tone === 'ink' ? 'text-white/85' : 'text-[#3d4d5c]')}>{text}</p>
            <span className={cn('mt-4 self-start rounded-full px-3 py-1 text-xs font-semibold', tones[2])}>{who}</span>
        </li>
    );
}

/** A number tile in one of the brand tints. */
export function StatTile({ label, value, tone }: { label: string; value: ReactNode; tone: 'sun' | 'berry' | 'sky' | 'leaf' | 'ink' }) {
    const bar = { sun: BRAND.sun, berry: BRAND.berry, sky: BRAND.sky, leaf: BRAND.leaf, ink: BRAND.ink }[tone];
    return (
        <div className="bg-card relative flex flex-col-reverse overflow-hidden rounded-2xl border p-5 pt-6">
            <span className="absolute inset-x-0 top-0 h-1.5" style={{ background: bar }} aria-hidden />
            <dt className="text-muted-foreground text-sm">{label}</dt>
            <dd className="font-display text-4xl font-semibold tracking-tight">{value}</dd>
        </div>
    );
}
