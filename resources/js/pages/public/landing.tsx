import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    BookOpen,
    Building2,
    CalendarClock,
    Check,
    ChevronDown,
    GraduationCap,
    HandCoins,
    Handshake,
    Landmark,
    Lightbulb,
    MessageCircle,
    ShieldCheck,
    Sprout,
    Target,
    TrendingUp,
    Trophy,
    Users,
    UsersRound,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';

import { formatCount, formatRand, type Impact } from '@/components/public/format';
import PublicLayout from '@/layouts/public-layout';
import { plural } from '@/lib/labels';
import { cn } from '@/lib/utils';

interface StoryCard {
    slug: string;
    kindLabel: string;
    title: string;
    summary: string;
    venture: string | null;
    publishedOn: string | null;
}

interface Props {
    impact: Impact;
    faqs: { question: string; answer: string }[];
    pricing: {
        investor_monthly: number;
        investor_yearly: number;
        organisation_yearly: number;
        organisation_growth_yearly: number;
        note: string | null;
    };
    stories?: StoryCard[];
}

/* ------------------------------------------------------------------ helpers */

function prefersReducedMotion(): boolean {
    return typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
}

/** Counts up to the real figure once, when it scrolls into view. Shows the figure straight away without motion. */
function CountUp({ value, format }: { value: number; format: (n: number) => string }) {
    const ref = useRef<HTMLSpanElement>(null);
    const [shown, setShown] = useState(value);

    useEffect(() => {
        const el = ref.current;
        if (!el || value <= 0 || prefersReducedMotion() || !('IntersectionObserver' in window)) return;
        const rect = el.getBoundingClientRect();
        if (rect.top < window.innerHeight) return; // Already on screen: keep the real figure.
        // QA WEB-001 The real figure stays in place until the counter is seen, so a page read without scrolling
        // (a screenshot, a reader, a slow phone) never shows zeros.
        const io = new IntersectionObserver(
            ([entry]) => {
                if (!entry.isIntersecting) return;
                io.disconnect();
                const start = performance.now();
                const tick = (t: number) => {
                    const p = Math.min((t - start) / 1100, 1);
                    setShown(Math.round(value * (1 - Math.pow(1 - p, 3))));
                    if (p < 1) requestAnimationFrame(tick);
                };
                requestAnimationFrame(tick);
            },
            { threshold: 0.1 },
        );
        io.observe(el);
        return () => io.disconnect();
    }, [value]);

    return <span ref={ref}>{format(shown)}</span>;
}

/** A product window: the platform's own screens instead of stock photography. */
function Window({ url, children, className }: { url: string; children: ReactNode; className?: string }) {
    return (
        <div
            className={cn(
                'overflow-hidden rounded-2xl border border-slate-200 bg-white text-[#0B1B2B] shadow-[0_30px_80px_-20px_rgba(11,27,43,0.45)] dark:border-white/10 dark:bg-[#12283b] dark:text-white',
                className,
            )}
        >
            <div className="flex items-center gap-2 border-b border-slate-100 bg-slate-50 px-4 py-2.5 text-slate-900 dark:bg-white/5 dark:text-slate-200">
                <span className="size-2.5 rounded-full bg-slate-300" />
                <span className="size-2.5 rounded-full bg-slate-300" />
                <span className="size-2.5 rounded-full bg-slate-300" />
                <span className="ml-3 truncate rounded-md bg-white px-3 py-0.5 text-[11px] text-slate-600 ring-1 ring-slate-200 dark:bg-white/10 dark:text-slate-300 dark:ring-white/10">
                    {url}
                </span>
            </div>
            {children}
        </div>
    );
}

/* -------------------------------------------------------------------- hero */

const JOURNEY = ['Idea registered', 'Mentor matched', 'Prototype verified', 'Mentor approved', 'Funded'];

/** The rising path from the logo, drawn once on load, with the five milestones every venture passes. */
const JOURNEY_POINTS: [number, number][] = [
    [1, 92],
    [25, 72],
    [50, 52],
    [75, 30],
    [99, 7],
];

function JourneyLine() {
    return (
        <div className="relative mx-auto mt-16 hidden max-w-6xl px-6 lg:block" aria-hidden>
            <div className="relative h-28">
                <svg viewBox="0 0 1000 120" className="absolute inset-0 h-full w-full overflow-visible" preserveAspectRatio="none">
                    <defs>
                        <linearGradient id="journey" x1="0" x2="1" y1="0" y2="0">
                            <stop offset="0" stopColor="#5fd3b5" stopOpacity="0.3" />
                            <stop offset="0.75" stopColor="#5fd3b5" />
                            <stop offset="1" stopColor="#F5A524" />
                        </linearGradient>
                    </defs>
                    <path
                        d="M10 110 C 120 108, 180 92, 250 86 S 420 70, 500 62 S 670 44, 750 36 S 920 14, 990 8"
                        fill="none"
                        stroke="url(#journey)"
                        strokeWidth="3"
                        strokeLinecap="round"
                        vectorEffect="non-scaling-stroke"
                        className="journey-draw"
                    />
                </svg>
                {JOURNEY.map((label, i) => {
                    const [x, y] = JOURNEY_POINTS[i];
                    const last = i === JOURNEY.length - 1;
                    return (
                        <div key={label} className="absolute" style={{ left: `${x}%`, top: `${y}%` }}>
                            <span
                                className={cn(
                                    'absolute block size-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-4',
                                    last ? 'bg-amber ring-amber/25' : 'bg-[#5fd3b5] ring-[#5fd3b5]/20',
                                )}
                            />
                            <span
                                className={cn(
                                    'absolute top-4 text-xs font-medium whitespace-nowrap',
                                    last ? 'text-amber right-0' : 'left-0 -translate-x-1/2 text-white/70',
                                    i === 0 && 'translate-x-0',
                                )}
                            >
                                {label}
                            </span>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

function HeroProduct() {
    return (
        <div className="relative mx-auto w-full max-w-[34rem]" role="img" aria-label="The founder dashboard (sample data)">
            <Window url="grassrootsenterprise.co.za/dashboard">
                <div className="grid grid-cols-[3rem_1fr]">
                    <div className="flex flex-col items-center gap-3 border-r border-slate-100 py-4">
                        <span className="bg-primary flex size-7 items-center justify-center rounded-lg">
                            <TrendingUp className="size-4 text-white" />
                        </span>
                        {[Target, BookOpen, Users, HandCoins].map((I, i) => (
                            <span
                                key={i}
                                className={cn(
                                    'flex size-7 items-center justify-center rounded-lg',
                                    i === 0 ? 'bg-emerald-50 text-emerald-700 dark:text-emerald-300' : 'text-slate-400 dark:text-slate-300',
                                )}
                            >
                                <I className="size-4" />
                            </span>
                        ))}
                    </div>
                    <div className="space-y-4 p-5">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <p className="text-xs text-slate-500 dark:text-slate-300">Good morning, Thandi</p>
                                <p className="font-display text-lg font-semibold">Team SolarCool</p>
                            </div>
                            <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">
                                In mentoring
                            </span>
                        </div>
                        <div className="grid grid-cols-3 gap-2">
                            {[
                                ['Readiness', '68', 'out of 100'],
                                ['Next session', 'Thu', '14:00 with T. Mokoena'],
                                ['Goals', '2 of 3', 'on track'],
                            ].map(([label, big, small]) => (
                                <div key={label} className="rounded-xl bg-slate-50 p-2.5 text-slate-900 dark:bg-white/5 dark:text-slate-200">
                                    <p className="text-[10px] text-slate-500 dark:text-slate-300">{label}</p>
                                    <p className="font-display text-base font-semibold">{big}</p>
                                    <p className="truncate text-[10px] text-slate-500 dark:text-slate-300">{small}</p>
                                </div>
                            ))}
                        </div>
                        <div className="rounded-xl border border-slate-100 p-3">
                            <div className="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-300">
                                <span>Pilot customers per month</span>
                                <span className="font-medium text-emerald-700 dark:text-emerald-300">+38%</span>
                            </div>
                            <div className="mt-2 flex h-16 items-end gap-1.5">
                                {[22, 30, 26, 38, 44, 41, 55, 62, 70, 86].map((h, i) => (
                                    <span
                                        key={i}
                                        className={cn('flex-1 rounded-t', i > 6 ? 'bg-primary' : 'bg-primary/25')}
                                        style={{ height: `${h}%` }}
                                    />
                                ))}
                            </div>
                        </div>
                        <div className="flex items-center gap-2 rounded-lg border border-slate-100 p-2 text-xs">
                            <MessageCircle className="text-primary size-4" /> &ldquo;Charge per farm or per crate?&rdquo;
                            <span className="ml-auto text-emerald-700 dark:text-emerald-300">Mentor replied</span>
                        </div>
                    </div>
                </div>
            </Window>
            <div className="absolute -bottom-14 -left-8 hidden w-60 rounded-2xl bg-white p-4 text-[#0B1B2B] shadow-2xl ring-1 ring-slate-200 sm:block dark:bg-[#12283b] dark:text-white dark:ring-white/10">
                <div className="flex items-center gap-2 text-xs font-semibold">
                    <BadgeCheck className="size-4 text-emerald-600 dark:text-emerald-300" /> Venture passport
                </div>
                <p className="mt-1 text-[11px] text-slate-500 dark:text-slate-300">Prototype verified by mentor · 46 mentor hours</p>
                <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 text-slate-900 dark:bg-white/5 dark:text-slate-200">
                    <div className="h-full w-[78%] rounded-full bg-gradient-to-r from-emerald-500 to-teal-400" />
                </div>
            </div>
            <div className="bg-navy absolute -top-5 -right-4 hidden items-center gap-2 rounded-xl px-3 py-2 text-xs font-medium text-white shadow-xl ring-1 ring-white/15 sm:flex">
                <BadgeCheck className="text-amber size-4" /> Mentor approved: ready to pitch
            </div>
            <p className="mt-3 text-right text-[11px] text-white/65">Sample data</p>
        </div>
    );
}

/* ------------------------------------------------------------- role switch */

function CoursesMock() {
    return (
        <Window url="grassrootsenterprise.co.za/learn">
            <div className="space-y-3 p-5">
                {[
                    ['Foundation: from idea to customer', 100],
                    ['Pricing and first sales', 60],
                    ['Pitching to investors', 20],
                ].map(([t, p]) => (
                    <div key={t as string} className="rounded-xl border border-slate-100 p-3">
                        <div className="flex items-center justify-between text-sm">
                            <span className="font-medium">{t}</span>
                            <span className="text-xs text-slate-500 dark:text-slate-300">{p === 100 ? 'Certificate earned' : `${p}%`}</span>
                        </div>
                        <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 text-slate-900 dark:bg-white/5 dark:text-slate-200">
                            <div className={cn('h-full rounded-full', p === 100 ? 'bg-amber' : 'bg-primary')} style={{ width: `${p}%` }} />
                        </div>
                    </div>
                ))}
                <p className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-300">
                    <MessageCircle className="text-primary size-4" /> The same lessons work on WhatsApp, on low data.
                </p>
            </div>
        </Window>
    );
}

function OfferMock() {
    return (
        <Window url="grassrootsenterprise.co.za/mentors/compare">
            <div className="p-5">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <p className="font-semibold">T. Mokoena</p>
                        <p className="text-xs text-slate-500 dark:text-slate-300">AgriTech, CleanTech, Gauteng</p>
                    </div>
                    <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Vetted
                    </span>
                </div>
                <dl className="mt-4 grid grid-cols-2 gap-2 text-sm">
                    {[
                        ['Puts in', 'Up to R50k', 'design, R&D, prototype'],
                        ['Asks for', '5% equity', 'only if it reaches market'],
                        ['Teams guided', '120+', 'since 2019'],
                        ['Reached market', '6', 'verified'],
                    ].map(([label, big, small]) => (
                        <div key={label} className="rounded-xl bg-slate-50 p-3 text-slate-900 dark:bg-white/5 dark:text-slate-200">
                            <dt className="text-[11px] text-slate-500 dark:text-slate-300">{label}</dt>
                            <dd className="font-display text-lg font-semibold">{big}</dd>
                            <dd className="text-xs text-slate-500 dark:text-slate-300">{small}</dd>
                        </div>
                    ))}
                </dl>
            </div>
        </Window>
    );
}

function PortfolioMock() {
    return (
        <Window url="grassrootsenterprise.co.za/portfolio">
            <table className="w-full text-sm">
                <thead className="text-left text-[11px] text-slate-500 dark:text-slate-300">
                    <tr>
                        {['Venture', 'Invested', 'Stake', 'Goals', 'Last update'].map((h) => (
                            <th key={h} className="px-4 py-2.5 font-medium">
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {[
                        ['SolarCool', 'R400k', '6%', 'On track', '3 days ago'],
                        ['EduTrack', 'R250k', '4%', 'At risk', 'Overdue'],
                        ['ClinicQ', 'R600k', '8%', 'On track', '1 week ago'],
                    ].map(([p, inv, stake, goals, update]) => (
                        <tr key={p}>
                            <td className="px-4 py-3 font-medium">{p}</td>
                            <td className="px-4 py-3">{inv}</td>
                            <td className="px-4 py-3">{stake}</td>
                            <td className="px-4 py-3">
                                <span
                                    className={goals === 'At risk' ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300'}
                                >
                                    {goals}
                                </span>
                            </td>
                            <td
                                className={
                                    update === 'Overdue' ? 'px-4 py-3 text-red-700 dark:text-red-300' : 'px-4 py-3 text-slate-500 dark:text-slate-300'
                                }
                            >
                                {update}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Window>
    );
}

function CommunityMock() {
    return (
        <Window url="grassrootsenterprise.co.za/organisations/our-mentors">
            <div className="p-5">
                <div className="grid grid-cols-3 gap-2 text-center">
                    {[
                        ['Mentors', '12'],
                        ['Teams guided', '48'],
                        ['Average rating', '4.7'],
                    ].map(([l, v]) => (
                        <div key={l} className="rounded-xl bg-slate-50 p-3 text-slate-900 dark:bg-white/5 dark:text-slate-200">
                            <p className="font-display text-xl font-semibold">{v}</p>
                            <p className="text-[11px] text-slate-500 dark:text-slate-300">{l}</p>
                        </div>
                    ))}
                </div>
                <ul className="mt-4 space-y-2 text-sm">
                    {[
                        ['N. Dlamini', 5, 'On track'],
                        ['P. Naidoo', 7, 'Over capacity'],
                        ['S. van Wyk', 3, 'On track'],
                    ].map(([n, teams, state]) => (
                        <li key={n as string} className="flex items-center gap-3 rounded-lg border border-slate-100 px-3 py-2">
                            <span className="font-medium">{n}</span>
                            <span className="text-xs text-slate-500 dark:text-slate-300">{plural(Number(teams), 'team')}</span>
                            <span
                                className={cn(
                                    'ml-auto text-xs',
                                    state === 'On track' ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300',
                                )}
                            >
                                {state}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
        </Window>
    );
}

const AUDIENCES: { key: string; icon: LucideIcon; tab: string; title: string; text: string; points: string[]; cta: string; mock: ReactNode }[] = [
    {
        key: 'students',
        icon: GraduationCap,
        tab: 'Students & innovators',
        title: 'Learn the basics, then build with a mentor beside you',
        text: 'University students and anyone with an idea start with free courses, compare mentor offers, and grow a venture passport investors trust.',
        points: [
            'Free courses and certificates, on your phone or WhatsApp',
            'See what each mentor puts in and asks for before you apply',
            'Goals, sessions and questions in one team workspace',
        ],
        cta: 'Start learning free',
        mock: <CoursesMock />,
    },
    {
        key: 'mentors',
        icon: Users,
        tab: 'Mentors',
        title: 'Back the teams you believe in, on terms you set',
        text: 'Publish your offer once: your sectors, what you invest in time and prototype costs, and the equity you ask for only if the venture reaches market.',
        points: ['Choose whom you guide', 'Every session and approval recorded', 'A public portfolio of your results'],
        cta: 'Publish your offer',
        mock: <OfferMock />,
    },
    {
        key: 'investors',
        icon: HandCoins,
        tab: 'Investors',
        title: 'Only pitches a mentor has signed off',
        text: 'Every venture arrives with its passport: the prototype evidence, who mentored it and every milestone. Then follow each one from a single portfolio.',
        points: ['Mentor-approved, checked ventures only', 'Data rooms, risk grade and investment thesis', 'Updates and goals for every holding'],
        cta: 'See current pitches',
        mock: <PortfolioMock />,
    },
    {
        key: 'organisations',
        icon: Building2,
        tab: 'Organisations',
        title: 'Run programmes and your own mentor community',
        text: 'Incubators, corporates, municipalities and SETAs run cohorts and challenges, bring their own mentors, and see how each one is doing.',
        points: ['Cohorts, challenges, demo days and paid pilots', 'Mentor load, sessions and ratings at a glance', 'Impact, ESD and B-BBEE reports'],
        cta: 'Talk to us',
        mock: <CommunityMock />,
    },
];

function AudienceSwitcher() {
    const [active, setActive] = useState(0);
    const a = AUDIENCES[active];

    return (
        <section id="roles" className="mx-auto max-w-6xl scroll-mt-20 px-4 py-20 md:px-6 md:py-24">
            <h2 className="font-display max-w-2xl text-3xl font-semibold tracking-tight md:text-4xl">
                One platform, built around each person in the journey
            </h2>
            <div role="tablist" aria-label="Who it is for" className="mt-8 flex gap-2 overflow-x-auto pb-1">
                {AUDIENCES.map((x, i) => (
                    <button
                        key={x.key}
                        role="tab"
                        id={`tab-${x.key}`}
                        aria-selected={i === active}
                        aria-controls={`panel-${x.key}`}
                        onClick={() => setActive(i)}
                        className={cn(
                            'inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition-colors',
                            i === active ? 'bg-navy border-navy text-white' : 'hover:bg-muted text-foreground',
                        )}
                    >
                        <x.icon className="size-4" aria-hidden /> {x.tab}
                    </button>
                ))}
            </div>
            <div
                id={`panel-${a.key}`}
                role="tabpanel"
                aria-labelledby={`tab-${a.key}`}
                className="mt-10 grid items-center gap-10 lg:grid-cols-[1fr_1.1fr]"
            >
                <div>
                    <h3 className="font-display text-2xl font-semibold tracking-tight">{a.title}</h3>
                    <p className="text-muted-foreground mt-3 max-w-xl">{a.text}</p>
                    <ul className="mt-6 space-y-3">
                        {a.points.map((p) => (
                            <li key={p} className="flex gap-3">
                                <span className="bg-primary/10 mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full text-[#0b5f46] dark:text-emerald-200">
                                    <Check className="size-3.5" strokeWidth={3} aria-hidden />
                                </span>
                                {p}
                            </li>
                        ))}
                    </ul>
                    <Link
                        href="/register"
                        className="mt-8 inline-flex min-h-12 items-center gap-2 rounded-xl bg-[#0b7f67] px-6 font-semibold text-white hover:brightness-110"
                    >
                        {a.cta}
                    </Link>
                </div>
                <div className="bg-surface rounded-3xl p-4 sm:p-8">{a.mock}</div>
            </div>
        </section>
    );
}

/* ------------------------------------------------------------------- page */

const STEPS: [string, string, LucideIcon][] = [
    ['Join and learn', 'Free courses on your phone or on WhatsApp. Earn your certificate.', BookOpen],
    ['Choose a mentor', 'Compare offers side by side, then apply alone or as a team.', Handshake],
    ['Build the prototype', 'Goals, sessions and feedback in your workspace; the mentor verifies the result.', Target],
    ['Get the sign-off', "Only when your mentor says it's ready can you pitch to investors.", BadgeCheck],
    ['Pitch and grow', 'Meet investors with your venture passport, raise, and report progress.', TrendingUp],
];

function Tile({ className, children, tone = 'light' }: { className?: string; children: ReactNode; tone?: 'light' | 'dark' | 'green' }) {
    return (
        <div
            className={cn(
                'relative overflow-hidden rounded-3xl p-6 md:p-7',
                tone === 'light' && 'bg-card border',
                tone === 'dark' && 'bg-navy text-white',
                tone === 'green' && 'bg-[#0a5c4c] text-white',
                className,
            )}
        >
            {children}
        </div>
    );
}

function TileHead({ icon: Icon, title, text, inverted }: { icon: LucideIcon; title: string; text: string; inverted?: boolean }) {
    return (
        <>
            <Icon className={cn('size-6', inverted ? 'text-amber' : 'text-primary')} aria-hidden />
            <h3 className="font-display mt-4 text-lg font-semibold">{title}</h3>
            <p className={cn('mt-1.5 text-sm', inverted ? 'text-white/90' : 'text-muted-foreground')}>{text}</p>
        </>
    );
}

export default function Landing({ impact, faqs, pricing, stories = [] }: Props) {
    const [billing, setBilling] = useState<'monthly' | 'yearly'>('monthly');
    const yearlySaving =
        pricing.investor_monthly > 0 ? Math.max(0, Math.round((1 - pricing.investor_yearly / (pricing.investor_monthly * 12)) * 100)) : 0;
    const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
    const stats: { value: number; format: (n: number) => string; label: string }[] = [
        { value: impact.learners, format: formatCount, label: 'learners' },
        { value: impact.vettedMentors, format: formatCount, label: 'vetted mentors' },
        { value: impact.teamsGuided, format: formatCount, label: 'teams being guided' },
        { value: impact.projectsFunded, format: formatCount, label: 'ventures funded' },
        { value: impact.investmentRaised, format: formatRand, label: 'raised by ventures' },
    ];

    return (
        <PublicLayout>
            <Head title="From idea to product to investment" />
            <style>{`
                @keyframes journey-draw { from { stroke-dashoffset: 1200; } to { stroke-dashoffset: 0; } }
                .journey-draw { stroke-dasharray: 1200; animation: journey-draw 1.8s cubic-bezier(.4,0,.2,1) .3s both; }
                @media (prefers-reduced-motion: reduce) { .journey-draw { animation: none; stroke-dasharray: none; } }
            `}</style>

            {/* Hero */}
            <section className="bg-navy relative overflow-hidden text-white">
                <div
                    className="absolute inset-0 bg-[radial-gradient(60rem_40rem_at_85%_10%,rgba(14,124,102,0.55),transparent_60%),radial-gradient(40rem_30rem_at_0%_100%,rgba(245,165,36,0.12),transparent_60%)]"
                    aria-hidden
                />
                <div className="relative mx-auto grid max-w-6xl items-center gap-14 px-4 pt-16 pb-10 md:px-6 md:pt-24 lg:grid-cols-[1.05fr_1fr]">
                    <div>
                        <a
                            href="#whats-new"
                            className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 py-1 pr-3 pl-1 text-sm text-white/85 hover:bg-white/10"
                        >
                            <span className="bg-amber rounded-full px-2 py-0.5 text-xs font-semibold text-[#0B1B2B]">New</span>
                            Venture passports and mentor offers
                            <ArrowRight className="size-3.5" aria-hidden />
                        </a>
                        <h1 className="font-display mt-6 text-[2.6rem] leading-[1.02] font-semibold tracking-[-0.02em] sm:text-6xl lg:text-[4.1rem]">
                            From an idea, to a product and to investment, guided by mentors who have done it all.
                        </h1>
                        <p className="mt-6 max-w-xl text-lg text-white/75">
                            South Africa&apos;s innovation ecosystem: learn the basics, get selected by a vetted mentor, build your prototype step by
                            step, and pitch to investors once your mentor says you&apos;re ready.
                        </p>
                        <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                            <Link
                                href="/register?role=innovator"
                                className="inline-flex min-h-13 items-center justify-center gap-2 rounded-xl bg-[#0b7f67] px-7 text-base font-semibold text-white shadow-lg shadow-emerald-900/30 hover:brightness-110"
                            >
                                Join free as a student or innovator
                            </Link>
                            <Link
                                href="/register?role=investor"
                                className="inline-flex min-h-13 items-center justify-center rounded-xl border border-white/25 px-7 text-base font-semibold text-white hover:bg-white/10"
                            >
                                I&apos;m an investor
                            </Link>
                        </div>
                        <p className="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm text-white/65">
                            <span className="inline-flex items-center gap-1.5">
                                <ShieldCheck className="size-4" aria-hidden /> Built for POPIA
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <BadgeCheck className="size-4" aria-hidden /> Background-checked mentors
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <MessageCircle className="size-4" aria-hidden /> Works on WhatsApp
                            </span>
                        </p>
                    </div>
                    <HeroProduct />
                </div>
                <JourneyLine />
                <div className="h-14" />
            </section>

            {/* Live figures */}
            <section aria-labelledby="impact-heading" className="border-b">
                <div className="mx-auto max-w-6xl px-4 py-10 md:px-6">
                    <h2 id="impact-heading" className="sr-only">
                        Impact so far
                    </h2>
                    <dl className="grid grid-cols-2 gap-y-8 sm:grid-cols-3 lg:grid-cols-5 lg:divide-x">
                        {stats.map((s) => (
                            <div key={s.label} className="flex flex-col-reverse lg:px-6 lg:first:pl-0">
                                <dt className="text-muted-foreground text-sm">{s.label}</dt>
                                <dd className="font-display text-4xl font-semibold tracking-tight">
                                    <CountUp value={s.value} format={s.format} />
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <p className="text-muted-foreground mt-6 text-xs">
                        Live from the{' '}
                        <Link href="/impact" className="text-primary font-medium underline-offset-4 hover:underline">
                            public impact dashboard
                        </Link>
                        . Verified results only.
                    </p>
                </div>
            </section>

            {/* How it works: a real sequence, so it is numbered */}
            <section id="how-it-works" className="bg-surface scroll-mt-20 border-b">
                <div className="mx-auto max-w-6xl px-4 py-20 md:px-6 md:py-24">
                    <h2 className="font-display max-w-2xl text-3xl font-semibold tracking-tight md:text-4xl">Five steps from idea to investment</h2>
                    <p className="text-muted-foreground mt-3 max-w-2xl">
                        Every venture follows the same path, so investors know exactly what a mentor-approved pitch has been through.
                    </p>
                    <ol className="relative mt-12 grid gap-8 lg:grid-cols-5 lg:gap-6">
                        <span className="bg-primary/20 absolute top-5 right-[10%] left-[10%] hidden h-0.5 lg:block" aria-hidden />
                        {STEPS.map(([title, text, Icon], i) => (
                            <li key={title} className="relative flex gap-4 lg:block">
                                <span
                                    className={cn(
                                        'relative z-10 flex size-10 shrink-0 items-center justify-center rounded-full font-semibold ring-8 ring-[var(--color-surface)]',
                                        i === STEPS.length - 1 ? 'bg-amber text-[#0B1B2B]' : 'bg-[#0b7f67] text-white',
                                    )}
                                >
                                    {i + 1}
                                </span>
                                <div className="lg:mt-5">
                                    <h3 className="flex items-center gap-2 font-semibold">
                                        <Icon className="text-primary size-4" aria-hidden /> {title}
                                    </h3>
                                    <p className="text-muted-foreground mt-1.5 text-sm">{text}</p>
                                </div>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            <AudienceSwitcher />

            {/* Features */}
            <section id="whats-new" className="bg-surface scroll-mt-20 border-y">
                <div className="mx-auto max-w-6xl px-4 py-20 md:px-6 md:py-24">
                    <h2 className="font-display max-w-3xl text-3xl font-semibold tracking-tight md:text-4xl">
                        See the prototype, the mentor and the deal before you commit
                    </h2>
                    <p className="text-muted-foreground mt-3 max-w-2xl">
                        Shaped with mentors who fund prototypes from their own pockets, and built for how South African founders actually work.
                    </p>
                    <div className="mt-12 grid gap-4 md:grid-cols-6">
                        <Tile tone="dark" className="md:col-span-4 md:row-span-2">
                            <TileHead
                                icon={BadgeCheck}
                                inverted
                                title="Venture passport"
                                text="The prototype evidence, who mentored it and every milestone on one page, so investors can decide quickly."
                            />
                            <ol className="mt-8 space-y-0">
                                {[
                                    ['Idea registered with a dated record', 'Mar 2026'],
                                    ['Matched with T. Mokoena (AgriTech)', 'Apr 2026'],
                                    ['Prototype verified: 46 mentor hours, R47k put in', 'Aug 2026'],
                                    ['Mentor approved: ready to pitch', 'Oct 2026'],
                                ].map(([t, d], i, all) => (
                                    <li key={t} className="relative flex gap-4 pb-5 last:pb-0">
                                        {i < all.length - 1 && <span className="absolute top-5 left-[9px] h-full w-px bg-white/20" aria-hidden />}
                                        <span
                                            className={cn(
                                                'relative mt-1 size-[19px] shrink-0 rounded-full border-4',
                                                i === all.length - 1 ? 'border-amber bg-amber/30' : 'border-[#5fd3b5] bg-[#5fd3b5]/30',
                                            )}
                                        />
                                        <div className="flex flex-1 flex-wrap items-baseline justify-between gap-x-4">
                                            <span className="text-white/90">{t}</span>
                                            <span className="text-xs text-white/65">{d}</span>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                            <p className="mt-6 text-xs text-white/65">Sample data</p>
                        </Tile>
                        <Tile className="md:col-span-2">
                            <TileHead
                                icon={Handshake}
                                title="Mentor offers"
                                text="Sectors, what the mentor puts in, and the equity they ask for only if it reaches market. Compare three side by side."
                            />
                        </Tile>
                        <Tile tone="green" className="md:col-span-2">
                            <TileHead
                                icon={Lightbulb}
                                inverted
                                title="Idea Bank"
                                text="Register an idea with a dated record, find builders, or sell it with payment held safely until handover."
                            />
                        </Tile>
                        <Tile className="md:col-span-2">
                            <TileHead
                                icon={UsersRound}
                                title="Mentor communities"
                                text="Support organisations bring their own mentors and see how many teams each guides and how they are doing."
                            />
                        </Tile>
                        <Tile className="md:col-span-2">
                            <TileHead
                                icon={Landmark}
                                title="Funding Hub"
                                text="Grants and development finance from SEFA, NEF, IDC, TIA, NYDA and SETAs, with deadline alerts."
                            />
                        </Tile>
                        <Tile className="md:col-span-2">
                            <TileHead
                                icon={MessageCircle}
                                title="WhatsApp-first"
                                text="Lessons, reminders and mentor check-ins where people already are, on low data."
                            />
                        </Tile>
                        <Tile className="md:col-span-3">
                            <TileHead
                                icon={Trophy}
                                title="Challenges and paid pilots"
                                text="Corporates and municipalities post real problems and pilots; ventures get CSD, tax and B-BBEE ready to win them."
                            />
                        </Tile>
                        <Tile className="md:col-span-3">
                            <TileHead
                                icon={Sprout}
                                title="Safe for young learners"
                                text="Guardian consent, background-checked mentors and logged sessions for under-18s, plus campus chapters and township hubs."
                            />
                        </Tile>
                    </div>
                </div>
            </section>

            {/* Stories: only real, published ones */}
            {stories.length > 0 && (
                <section className="mx-auto max-w-6xl px-4 py-20 md:px-6 md:py-24">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <h2 className="font-display text-3xl font-semibold tracking-tight md:text-4xl">Stories from the ecosystem</h2>
                        <Link href="/stories" className="text-primary inline-flex min-h-11 items-center gap-1 font-semibold">
                            All stories <ArrowRight className="size-4" aria-hidden />
                        </Link>
                    </div>
                    <div className="mt-10 grid gap-6 md:grid-cols-3">
                        {stories.map((s) => (
                            <Link
                                key={s.slug}
                                href={`/stories/${s.slug}`}
                                className="group bg-card hover:border-primary/40 flex flex-col rounded-3xl border p-6"
                            >
                                <span className="text-primary text-sm font-medium">{s.kindLabel}</span>
                                <h3 className="font-display mt-3 text-xl font-semibold group-hover:underline">{s.title}</h3>
                                <p className="text-muted-foreground mt-2 line-clamp-3 flex-1 text-sm">{s.summary}</p>
                                <p className="text-muted-foreground mt-6 text-xs">{[s.venture, s.publishedOn].filter(Boolean).join(', ')}</p>
                            </Link>
                        ))}
                    </div>
                </section>
            )}

            {/* Pricing */}
            <section id="pricing" className={cn('scroll-mt-20', stories.length > 0 && 'bg-surface border-y')}>
                <div className="mx-auto max-w-6xl px-4 py-20 md:px-6 md:py-24">
                    <h2 className="font-display text-3xl font-semibold tracking-tight md:text-4xl">Free for students and mentors</h2>
                    <p className="text-muted-foreground mt-3 max-w-2xl">Investors and organisations pay for the tools that save them time.</p>
                    {/* QA WEB-010 Monthly or yearly prices, side by side with what a year saves. */}
                    <div role="radiogroup" aria-label="Billing period" className="bg-muted mt-8 inline-flex rounded-full p-1 text-sm font-semibold">
                        {(['monthly', 'yearly'] as const).map((b) => (
                            <button
                                key={b}
                                type="button"
                                role="radio"
                                aria-checked={billing === b}
                                onClick={() => setBilling(b)}
                                className={cn(
                                    'min-h-10 rounded-full px-5',
                                    billing === b ? 'dark:bg-card bg-white shadow-sm' : 'text-muted-foreground',
                                )}
                            >
                                {b === 'monthly' ? 'Monthly' : 'Yearly'}
                                {b === 'yearly' && yearlySaving > 0 && <span className="text-primary ml-1.5 text-xs">save {yearlySaving}%</span>}
                            </button>
                        ))}
                    </div>
                    <div className="mt-6 grid gap-4 md:grid-cols-3">
                        {[
                            {
                                name: 'Students, innovators & mentors',
                                price: 'Free',
                                per: '',
                                points: ['All courses and certificates', 'Mentoring workspace and goals', 'Venture passport and Idea Bank'],
                                cta: 'Join free',
                                href: '/register?role=innovator',
                                featured: true,
                            },
                            {
                                name: 'Investors',
                                price: zar(billing === 'monthly' ? pricing.investor_monthly : pricing.investor_yearly),
                                per: billing === 'monthly' ? ' a month' : ' a year',
                                points: [
                                    'Data rooms and due-diligence reports',
                                    'Early access to new pitches',
                                    billing === 'monthly'
                                        ? 'Cancel any time'
                                        : `Works out to ${zar(Math.round(pricing.investor_yearly / 12))} a month`,
                                ],
                                cta: 'Become a member',
                                href: '/register?role=investor',
                                featured: false,
                            },
                            {
                                name: 'Organisations',
                                price: zar(billing === 'monthly' ? Math.round(pricing.organisation_yearly / 12) : pricing.organisation_yearly),
                                per: billing === 'monthly' ? ' a month, billed yearly' : ' a year',
                                points: [
                                    'Cohorts, goals and impact reports',
                                    `Growth: ${zar(pricing.organisation_growth_yearly)} a year`,
                                    'Enterprise on quote',
                                ],
                                cta: 'Talk to us',
                                href: '/register?role=organisation_admin',
                                featured: false,
                            },
                        ].map((p) => (
                            <div key={p.name} className={cn('flex flex-col rounded-3xl p-7', p.featured ? 'bg-navy text-white' : 'bg-card border')}>
                                <h3 className="font-semibold">{p.name}</h3>
                                <p className="font-display mt-3 text-4xl font-semibold tracking-tight">
                                    {p.price}
                                    {p.per && (
                                        <span className={cn('text-base font-normal', p.featured ? 'text-white/70' : 'text-muted-foreground')}>
                                            {p.per}
                                        </span>
                                    )}
                                </p>
                                <ul className={cn('mt-6 flex-1 space-y-2.5 text-sm', p.featured ? 'text-white/85' : 'text-muted-foreground')}>
                                    {p.points.map((pt) => (
                                        <li key={pt} className="flex gap-2.5">
                                            <Check className={cn('mt-0.5 size-4 shrink-0', p.featured ? 'text-amber' : 'text-primary')} aria-hidden />{' '}
                                            {pt}
                                        </li>
                                    ))}
                                </ul>
                                <Link
                                    href={p.href}
                                    className={cn(
                                        'mt-8 inline-flex min-h-12 w-full items-center justify-center rounded-xl font-semibold',
                                        p.featured ? 'bg-[#0b7f67] text-white hover:brightness-110' : 'hover:bg-muted border',
                                    )}
                                >
                                    {p.cta}
                                </Link>
                            </div>
                        ))}
                    </div>
                    {pricing.note && <p className="text-muted-foreground mt-4 text-xs">{pricing.note}</p>}
                </div>
            </section>

            {/* FAQ */}
            <section id="faq" className={cn('scroll-mt-20', stories.length > 0 ? '' : 'bg-surface border-y')}>
                <div className="mx-auto grid max-w-6xl gap-10 px-4 py-20 md:px-6 md:py-24 lg:grid-cols-[1fr_1.6fr]">
                    <div>
                        <h2 className="font-display text-3xl font-semibold tracking-tight md:text-4xl">Questions people ask</h2>
                        <p className="text-muted-foreground mt-3">
                            Something else on your mind? Ask in the community after you join, or email the team from the{' '}
                            <Link href="/help" className="text-primary underline underline-offset-4">
                                help page
                            </Link>
                            .
                        </p>
                    </div>
                    <div className="dark:bg-card divide-y rounded-3xl border bg-white">
                        {faqs.map((f) => (
                            <details key={f.question} className="group px-6">
                                <summary className="flex min-h-16 cursor-pointer list-none items-center justify-between gap-4 font-semibold">
                                    {f.question}
                                    <ChevronDown
                                        className="text-muted-foreground size-5 shrink-0 transition-transform group-open:rotate-180"
                                        aria-hidden
                                    />
                                </summary>
                                <p className="text-muted-foreground pb-6 text-sm leading-relaxed">{f.answer}</p>
                            </details>
                        ))}
                    </div>
                </div>
            </section>

            {/* Closing call to action */}
            <section className="mx-auto max-w-6xl px-4 py-20 md:px-6">
                <div className="bg-navy relative overflow-hidden rounded-[2rem] px-6 py-14 text-white md:px-14 md:py-16">
                    <div className="absolute inset-0 bg-[radial-gradient(40rem_24rem_at_100%_0%,rgba(14,124,102,0.6),transparent_60%)]" aria-hidden />
                    <svg
                        viewBox="0 0 24 24"
                        className="absolute right-6 -bottom-6 size-64 text-white/[0.06]"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth={1.2}
                        aria-hidden
                    >
                        <path d="M4 18 L10 11 L14 14 L20 6" />
                        <path d="M15 6 H20 V11" />
                    </svg>
                    <div className="relative max-w-2xl">
                        <h2 className="font-display text-3xl font-semibold tracking-tight md:text-5xl">Your idea deserves a mentor.</h2>
                        <p className="mt-4 text-lg text-white/75">Join free today. Learn, build and pitch with the right people behind you.</p>
                        <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                            <Link
                                href="/register"
                                className="inline-flex min-h-13 items-center justify-center rounded-xl bg-[#0b7f67] px-7 font-semibold text-white hover:brightness-110"
                            >
                                Create a free account
                            </Link>
                            <Link
                                href="/register?role=mentor"
                                className="inline-flex min-h-13 items-center justify-center gap-2 rounded-xl border border-white/30 px-7 font-semibold hover:bg-white/10"
                            >
                                <CalendarClock className="size-4" aria-hidden /> Become a mentor
                            </Link>
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
