import { Link } from '@inertiajs/react';
import {
    BadgeCheck,
    Car,
    CircuitBoard,
    Droplets,
    Factory,
    GraduationCap,
    HardHat,
    HeartPulse,
    Landmark,
    Leaf,
    Lightbulb,
    type LucideIcon,
    Palette,
    Pickaxe,
    Plane,
    Scale,
    Shirt,
    ShoppingBag,
    Sparkles,
    Sprout,
    Star,
    Sun,
    Truck,
    Utensils,
    Wrench,
} from 'lucide-react';

import { cn } from '@/lib/utils';

export interface IdeaCardData {
    slug: string;
    title: string;
    teaser: string;
    sector: string;
    sectorSlug: string;
    deal: string;
    askingPrice: number | null;
    registeredOn: string | null;
    kind: 'idea' | 'prototype' | string;
    readiness: string;
    featured: boolean;
    prototypeChecked: boolean;
    certified: boolean;
    reasons?: string[];
    unlock?: string | null;
}

/** S55 Each category has its own colour and icon, so a shelf of ideas is easy to scan. */
const LOOK: Record<string, [LucideIcon, string]> = {
    agriculture: [Sprout, 'bg-lime-100 text-lime-900 dark:bg-lime-950 dark:text-lime-200'],
    agro_processing: [Factory, 'bg-lime-100 text-lime-900 dark:bg-lime-950 dark:text-lime-200'],
    automotive: [Car, 'bg-slate-100 text-slate-900 dark:bg-slate-800 dark:text-slate-100'],
    beauty: [Sparkles, 'bg-pink-100 text-pink-900 dark:bg-pink-950 dark:text-pink-200'],
    construction: [HardHat, 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'],
    creative: [Palette, 'bg-fuchsia-100 text-fuchsia-900 dark:bg-fuchsia-950 dark:text-fuchsia-200'],
    education: [GraduationCap, 'bg-indigo-100 text-indigo-900 dark:bg-indigo-950 dark:text-indigo-200'],
    energy: [Sun, 'bg-yellow-100 text-yellow-900 dark:bg-yellow-950 dark:text-yellow-200'],
    environment: [Leaf, 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'],
    fashion: [Shirt, 'bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-200'],
    finance: [Landmark, 'bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200'],
    health: [HeartPulse, 'bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200'],
    hospitality: [Utensils, 'bg-orange-100 text-orange-900 dark:bg-orange-950 dark:text-orange-200'],
    ict: [CircuitBoard, 'bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-200'],
    technology: [CircuitBoard, 'bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-200'],
    legal: [Scale, 'bg-stone-100 text-stone-900 dark:bg-stone-800 dark:text-stone-100'],
    logistics: [Truck, 'bg-cyan-100 text-cyan-900 dark:bg-cyan-950 dark:text-cyan-200'],
    transport: [Truck, 'bg-cyan-100 text-cyan-900 dark:bg-cyan-950 dark:text-cyan-200'],
    manufacturing: [Wrench, 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100'],
    mining: [Pickaxe, 'bg-stone-100 text-stone-900 dark:bg-stone-800 dark:text-stone-100'],
    retail: [ShoppingBag, 'bg-orange-100 text-orange-900 dark:bg-orange-950 dark:text-orange-200'],
    fmcg: [ShoppingBag, 'bg-orange-100 text-orange-900 dark:bg-orange-950 dark:text-orange-200'],
    tourism: [Plane, 'bg-teal-100 text-teal-900 dark:bg-teal-950 dark:text-teal-200'],
    water_sanitation: [Droplets, 'bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-200'],
};

export function categoryLook(slug: string): [LucideIcon, string] {
    return LOOK[slug] ?? [Lightbulb, 'bg-emerald-50 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'];
}

export const rand = (n: number | null) => (n === null ? 'Price on request' : `R${n.toLocaleString('en-ZA')}`);

/** S55 One idea or prototype in the marketplace: category, shelf, badges, teaser, price and how it is sold. Never the seller's name. */
export function IdeaCard({ idea, href }: { idea: IdeaCardData; href: string }) {
    const [Icon, tone] = categoryLook(idea.sectorSlug);

    return (
        <Link
            href={href}
            className={cn(
                'group bg-card focus-visible:ring-ring flex h-full flex-col overflow-hidden rounded-2xl border transition hover:-translate-y-0.5 hover:shadow-md focus-visible:ring-2 focus-visible:outline-none',
                idea.featured && 'border-amber-300 ring-1 ring-amber-200 dark:border-amber-700 dark:ring-amber-900',
            )}
        >
            <div className={cn('flex items-center gap-2 px-4 py-2.5 text-xs font-medium', tone)}>
                <Icon className="size-4" aria-hidden="true" />
                <span className="flex-1 truncate">{idea.sector}</span>
                {idea.featured && (
                    <span className="inline-flex items-center gap-1 rounded-full bg-amber-400 px-2 py-0.5 text-[11px] font-semibold text-amber-950">
                        <Star className="size-3" aria-hidden="true" /> Featured
                    </span>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-2 p-4">
                <div className="flex flex-wrap gap-1.5 text-[11px] font-medium">
                    <span
                        className={cn('rounded-full px-2 py-0.5', idea.kind === 'prototype' ? 'bg-[#0b5f46] text-white' : 'bg-muted text-foreground')}
                    >
                        {idea.kind === 'prototype' ? 'Prototype' : 'Idea'}
                    </span>
                    {idea.prototypeChecked && (
                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                            <BadgeCheck className="size-3" aria-hidden="true" /> Checked by HQ
                        </span>
                    )}
                    {idea.certified && (
                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
                            <BadgeCheck className="size-3" aria-hidden="true" /> Venture Builder
                        </span>
                    )}
                    {idea.unlock === 'unlocked' && (
                        <span className="rounded-full bg-sky-100 px-2 py-0.5 text-sky-900 dark:bg-sky-950 dark:text-sky-200">Unlocked</span>
                    )}
                </div>
                <h3 className="leading-snug font-semibold group-hover:underline">{idea.title}</h3>
                <p className="text-muted-foreground line-clamp-3 text-sm">{idea.teaser}</p>
                {idea.reasons && idea.reasons.length > 0 && (
                    <p className="text-xs font-medium text-emerald-800 dark:text-emerald-200">{idea.reasons.slice(0, 2).join(' · ')}</p>
                )}
                <div className="mt-auto flex items-end justify-between gap-2 pt-2">
                    <div>
                        <p className="font-semibold">{rand(idea.askingPrice)}</p>
                        <p className="text-muted-foreground text-xs">{idea.deal}</p>
                    </div>
                    {idea.registeredOn && <p className="text-muted-foreground text-right text-[11px]">Registered {idea.registeredOn}</p>}
                </div>
            </div>
        </Link>
    );
}
