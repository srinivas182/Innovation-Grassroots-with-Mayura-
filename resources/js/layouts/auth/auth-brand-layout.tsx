import { Link } from '@inertiajs/react';
import { BadgeCheck, GraduationCap, HandCoins, Lock, ShieldCheck, Users } from 'lucide-react';
import { type ReactNode } from 'react';

import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

function Brand({ light = false }: { light?: boolean }) {
    return (
        <Link href={route('home')} className={cn('inline-flex items-center gap-2.5 font-semibold', light ? 'text-white' : 'text-foreground')}>
            <span className="bg-primary flex size-9 items-center justify-center rounded-xl shadow-sm">
                <AppLogoIcon className="size-5 text-white" />
            </span>
            <span className="font-display text-lg tracking-tight">Grassroots Enterprise</span>
        </Link>
    );
}

/** Sample product card for the brand panel, so the screen shows the product rather than a stock photo. */
function PassportPreview() {
    return (
        <div className="relative mx-auto w-full max-w-sm" role="img" aria-label="Example venture passport (sample data)">
            <div className="bg-primary/40 absolute -inset-8 -z-10 rounded-[2.5rem] blur-3xl" aria-hidden />
            <div className="rounded-2xl border border-white/10 bg-white/95 p-5 text-[#0B1B2B] shadow-2xl backdrop-blur">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <p className="text-[10px] font-semibold tracking-[0.16em] text-slate-500 uppercase">Venture passport</p>
                        <p className="font-display mt-0.5 text-lg font-semibold">Lima Water</p>
                    </div>
                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <BadgeCheck className="size-3.5" aria-hidden /> Prototype verified
                    </span>
                </div>
                <div className="mt-4 grid grid-cols-3 gap-2 text-center">
                    {[
                        ['Mentor hours', '46'],
                        ['Milestones', '7/9'],
                        ['Raised', 'R100k'],
                    ].map(([label, value]) => (
                        <div key={label} className="rounded-xl bg-slate-50 px-2 py-2.5 text-slate-900 dark:bg-white/5 dark:text-slate-200">
                            <p className="font-display text-lg font-semibold">{value}</p>
                            <p className="text-[10px] text-slate-500">{label}</p>
                        </div>
                    ))}
                </div>
                <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100 text-slate-900 dark:bg-white/5 dark:text-slate-200">
                    <div className="h-full w-[78%] rounded-full bg-gradient-to-r from-emerald-500 to-teal-400" />
                </div>
                <p className="mt-2 text-right text-[10px] text-slate-400">Sample data</p>
            </div>
            <div className="absolute -right-3 -bottom-5 flex items-center gap-2 rounded-xl bg-[#0B1B2B] px-3 py-2 text-xs font-medium text-white shadow-xl ring-1 ring-white/10 sm:-right-6">
                <BadgeCheck className="text-amber size-4" aria-hidden /> Mentor approved · Ready to pitch
            </div>
        </div>
    );
}

const POINTS = [
    { icon: GraduationCap, text: 'Free learning on your phone or WhatsApp' },
    { icon: Users, text: 'Vetted mentors who invest in your prototype' },
    { icon: HandCoins, text: 'Investors see the whole story in one place' },
];

export interface AuthBrandLayoutProps {
    children: ReactNode;
    title: string;
    description?: string;
    /** Wider form column, for the sign-up steps. */
    wide?: boolean;
    /** Replaces the default brand panel content (for example, what a chosen role gets). */
    aside?: ReactNode;
}

/**
 * S20 Sign-in, sign-up and code screens: a navy brand panel beside the form on large screens, a compact brand bar on phones.
 */
export default function AuthBrandLayout({ children, title, description, wide = false, aside }: AuthBrandLayoutProps) {
    return (
        <div className="bg-background grid min-h-svh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            {/* Brand panel */}
            {/* S27 The panel stays in view while a long form scrolls, with what you get at the top. */}
            <aside className="bg-navy relative hidden overflow-hidden text-white lg:sticky lg:top-0 lg:flex lg:h-svh lg:flex-col">
                <div
                    className="absolute inset-0 bg-[radial-gradient(ellipse_at_top_left,rgba(14,124,102,0.55),transparent_55%),radial-gradient(ellipse_at_bottom_right,rgba(245,165,36,0.18),transparent_50%)]"
                    aria-hidden
                />
                <div
                    className="absolute inset-0 [background-image:linear-gradient(white_1px,transparent_1px),linear-gradient(90deg,white_1px,transparent_1px)] [background-size:44px_44px] opacity-[0.045]"
                    aria-hidden
                />
                <div className="relative flex flex-1 flex-col gap-10 overflow-y-auto p-10 xl:p-14">
                    <Brand light />
                    {aside ?? (
                        <div className="space-y-10">
                            <div className="space-y-4">
                                <p className="text-amber text-xs font-semibold tracking-[0.18em] uppercase">
                                    South Africa&apos;s innovation ecosystem
                                </p>
                                <h2 className="font-display max-w-md text-4xl leading-[1.1] font-semibold xl:text-[2.75rem]">
                                    From an idea, to a product and to investment, guided by mentors who have done it all.
                                </h2>
                                <ul className="space-y-2.5 pt-2 text-white/80">
                                    {POINTS.map((p) => (
                                        <li key={p.text} className="flex items-center gap-3">
                                            <span className="flex size-8 items-center justify-center rounded-lg bg-white/10">
                                                <p.icon className="text-amber size-4" aria-hidden />
                                            </span>
                                            {p.text}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <PassportPreview />
                        </div>
                    )}
                    <div className="mt-auto flex flex-wrap gap-x-6 gap-y-2 text-xs text-white/60">
                        <span className="inline-flex items-center gap-1.5">
                            <ShieldCheck className="size-4" aria-hidden /> Built for POPIA
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                            <Lock className="size-4" aria-hidden /> Encrypted and two-step protected
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                            <BadgeCheck className="size-4" aria-hidden /> Vetted mentors
                        </span>
                    </div>
                </div>
            </aside>

            {/* Form */}
            <main className="flex min-h-svh flex-col">
                <div className="flex items-center justify-between border-b px-5 py-4 lg:hidden">
                    <Brand />
                </div>
                <div className="flex flex-1 items-center justify-center px-5 py-10 sm:px-8 lg:py-14">
                    <div className={cn('w-full', wide ? 'max-w-xl' : 'max-w-[26rem]')}>
                        <div className="mb-8 space-y-2">
                            <h1 className="font-display text-[1.75rem] leading-tight font-semibold tracking-tight">{title}</h1>
                            {description && <p className="text-muted-foreground">{description}</p>}
                        </div>
                        {children}
                    </div>
                </div>
                <footer className="text-muted-foreground flex flex-wrap items-center justify-center gap-x-5 gap-y-1 px-5 pb-6 text-xs">
                    <span>© {new Date().getFullYear()} Grassroots Enterprise</span>
                    <a href="/privacy" className="hover:text-foreground -my-2.5 inline-block py-2.5">
                        Privacy
                    </a>
                    <a href="/terms" className="hover:text-foreground -my-2.5 inline-block py-2.5">
                        Terms
                    </a>
                    <a href="/status" className="hover:text-foreground -my-2.5 inline-block py-2.5">
                        Status
                    </a>
                </footer>
            </main>
        </div>
    );
}
