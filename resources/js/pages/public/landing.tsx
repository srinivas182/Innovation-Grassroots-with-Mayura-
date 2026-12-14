import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Building2,
    Check,
    ChevronDown,
    GraduationCap,
    HandCoins,
    Handshake,
    IdCard,
    Lightbulb,
    MessageCircle,
    ShieldCheck,
    Smartphone,
    Sprout,
    Target,
    Trophy,
    Users,
    UsersRound,
} from 'lucide-react';

import { formatCount, formatRand, type Impact } from '@/components/public/format';
import PublicLayout from '@/layouts/public-layout';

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
}

const STEPS = [
    ['Join and learn', 'Free courses on your phone, or on WhatsApp. Earn your certificate.'],
    ['Apply to a mentor', 'On your own or as a team. Mentors choose whom they work with.'],
    ['Build in your workspace', 'Goals, meetings, Q&A and feedback, all tracked in one place.'],
    ['Get mentor approval', "Only when your mentor says it's ready can you pitch to investors."],
    ['Pitch and grow', 'Checked projects meet investors, raise funds and report progress.'],
];

const ROLES = [
    {
        icon: GraduationCap,
        title: 'Students & teams',
        points: ['Free learning tracks', 'Compare mentor offers, then apply', 'Venture passport for investors'],
        cta: 'Start learning',
        href: '/register',
    },
    {
        icon: Users,
        title: 'Mentors',
        points: ['Choose the teams you guide', 'Show what you invest and ask for', 'Public portfolio of your results'],
        cta: 'Become a mentor',
        href: '/register',
    },
    {
        icon: HandCoins,
        title: 'Investors',
        points: ['Pitches from approved projects', 'Prototype and mentor history in one view', 'Manage your whole portfolio'],
        cta: 'See pitches',
        href: '/register',
    },
    {
        icon: Building2,
        title: 'Organisations & corporates',
        points: ['Run cohorts and mentor communities', 'Offer pilots, find suppliers', 'Impact and B-BBEE reports'],
        cta: 'Talk to us',
        href: '/register',
    },
];

const NEW_FEATURES = [
    {
        icon: IdCard,
        title: 'Venture passport',
        text: 'Prototype evidence, who mentored it and every milestone on one page, so investors can decide quickly.',
    },
    {
        icon: Handshake,
        title: 'Mentor offer cards',
        text: 'Mentors show their sectors, what they invest in time and prototype costs, and the equity they ask for, before you apply.',
    },
    {
        icon: Lightbulb,
        title: 'Idea Bank',
        text: 'Have an idea but no team? Register it with a dated record, find builders, or sell it, with payment held safely until handover.',
    },
    {
        icon: UsersRound,
        title: 'Mentor communities',
        text: 'Support organisations bring their own mentors and see how many teams each one guides and how they are doing.',
    },
];

const SA = [
    { icon: HandCoins, title: 'Funding Hub', text: 'Grants and development finance from SEFA, NEF, IDC, TIA, NYDA and SETAs, with deadline alerts.' },
    { icon: MessageCircle, title: 'WhatsApp-first', text: 'Lessons, reminders and mentor check-ins where people already are. Works on low data.' },
    { icon: BadgeCheck, title: 'Supplier-ready', text: 'CSD, tax clearance, B-BBEE and CIPC checklist, so ventures can win contracts.' },
    { icon: Trophy, title: 'Challenges & pilots', text: 'Corporates and municipalities post real problems and paid pilots.' },
    { icon: Sprout, title: 'Campuses & community hubs', text: 'University and TVET chapters, plus township hubs for assisted sign-up.' },
    { icon: ShieldCheck, title: 'Safe for young learners', text: 'Guardian consent, background-checked mentors and logged sessions for under-18s.' },
];

function WorkspacePreview() {
    return (
        <div className="relative mx-auto w-full max-w-md" aria-label="Example team workspace (sample data)" role="img">
            <div className="bg-emerald/30 absolute -inset-6 -z-10 rounded-[2rem] blur-3xl" aria-hidden />
            <div className="rounded-2xl border border-white/10 bg-white p-5 text-[#0B1B2B] shadow-2xl">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <p className="font-semibold">Team SolarCool</p>
                        <p className="text-xs text-slate-500">Mentor: T. Mokoena · 3 members</p>
                    </div>
                    <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">In mentoring</span>
                </div>
                <div className="mt-4 grid grid-cols-3 gap-2 text-center">
                    {[
                        ['Readiness', '68', '/100'],
                        ['Next session', 'Thu', '14:00'],
                        ['Goals', '2', 'on track'],
                    ].map(([label, big, small]) => (
                        <div key={label} className="rounded-xl bg-slate-50 p-2">
                            <p className="text-[10px] font-semibold tracking-wider text-slate-500 uppercase">{label}</p>
                            <p className="font-display text-xl font-semibold">{big}</p>
                            <p className="text-[11px] text-slate-500">{small}</p>
                        </div>
                    ))}
                </div>
                <ul className="mt-4 space-y-2 text-sm">
                    <li className="flex items-center gap-2 rounded-lg border p-2">
                        <Target className="text-primary size-4" aria-hidden /> Session 8 · Pilot review{' '}
                        <span className="ml-auto text-xs text-slate-500">3 actions</span>
                    </li>
                    <li className="flex items-center gap-2 rounded-lg border p-2">
                        <MessageCircle className="text-primary size-4" aria-hidden /> &ldquo;Charge per farm or per crate?&rdquo;{' '}
                        <span className="ml-auto text-xs text-emerald-700">Answered</span>
                    </li>
                </ul>
                <div className="bg-navy mt-4 flex items-center gap-3 rounded-xl p-3 text-white">
                    <BadgeCheck className="text-amber size-6 shrink-0" aria-hidden />
                    <div>
                        <p className="text-sm font-semibold">Mentor approved · Ready to pitch</p>
                        <p className="text-xs text-white/70">Unlocks the investor showroom</p>
                    </div>
                </div>
                <p className="mt-3 text-right text-xs text-slate-600">Sample data</p>
            </div>
        </div>
    );
}

function MentorOfferPreview() {
    return (
        <div className="bg-card rounded-2xl border p-5 shadow-sm" aria-label="Example mentor offer card (sample data)" role="img">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="font-semibold">T. Mokoena · Mentor offer</p>
                    <p className="text-muted-foreground text-xs">AgriTech · CleanTech · Gauteng</p>
                </div>
                <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Vetted</span>
            </div>
            <dl className="mt-4 grid grid-cols-2 gap-2 text-sm">
                {[
                    ['Puts in', 'Up to R50k', 'design, R&D, prototype'],
                    ['Asks for', '5% equity', 'only if it goes to market'],
                    ['Teams guided', '120+', 'since 2019'],
                    ['Reached market', '6', 'verified'],
                ].map(([label, big, small]) => (
                    <div key={label} className="bg-surface rounded-xl p-3">
                        <dt className="text-muted-foreground text-[10px] font-semibold tracking-wider uppercase">{label}</dt>
                        <dd className="font-display text-lg font-semibold">{big}</dd>
                        <dd className="text-muted-foreground text-xs">{small}</dd>
                    </div>
                ))}
            </dl>
            <p className="text-muted-foreground mt-3 text-xs">Compare up to three mentors side by side before you apply. Sample data.</p>
        </div>
    );
}

export default function Landing({ impact, faqs, pricing }: Props) {
    const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
    const stats = [
        { value: formatCount(impact.learners), label: 'Learners' },
        { value: formatCount(impact.vettedMentors), label: 'Vetted mentors' },
        { value: formatCount(impact.teamsGuided), label: 'Teams being guided' },
        { value: formatCount(impact.projectsFunded), label: 'Projects funded' },
        { value: formatRand(impact.investmentRaised), label: 'Investment raised' },
    ];

    return (
        <PublicLayout>
            <Head title="From idea to investment" />

            {/* Hero */}
            <section className="bg-navy relative overflow-hidden text-white">
                <div className="absolute inset-0 bg-[radial-gradient(ellipse_at_top_right,rgba(14,124,102,0.45),transparent_60%)]" aria-hidden />
                <div className="relative mx-auto grid max-w-6xl items-center gap-12 px-4 py-14 md:px-6 md:py-20 lg:grid-cols-[1.1fr_1fr]">
                    <div className="space-y-6">
                        <p className="text-amber text-xs font-semibold tracking-[0.18em] uppercase">
                            South Africa&apos;s innovation &amp; investment ecosystem
                        </p>
                        <h1 className="font-display text-4xl leading-tight font-semibold sm:text-5xl">
                            From idea to investment, guided by mentors who&apos;ve done it.
                        </h1>
                        <p className="max-w-xl text-lg text-white/75">
                            Learn the basics, get selected by a vetted mentor, build your project step by step, and pitch to investors once your
                            mentor says you&apos;re ready.
                        </p>
                        <div className="flex flex-col gap-3 sm:flex-row">
                            <Link
                                href="/register"
                                className="bg-primary inline-flex min-h-12 items-center justify-center gap-2 rounded-lg px-6 font-semibold text-white"
                            >
                                Join as a student or team <ArrowRight className="size-4" aria-hidden />
                            </Link>
                            <Link
                                href="/register"
                                className="inline-flex min-h-12 items-center justify-center rounded-lg border border-white/30 px-6 font-semibold text-white hover:bg-white/10"
                            >
                                I&apos;m an investor
                            </Link>
                        </div>
                        <ul className="flex flex-wrap gap-x-5 gap-y-2 text-sm text-white/80">
                            {['Vetted mentors', 'Mentor-approved pitches', 'Verified results'].map((t) => (
                                <li key={t} className="inline-flex items-center gap-1.5">
                                    <Check className="text-amber size-4" aria-hidden /> {t}
                                </li>
                            ))}
                        </ul>
                    </div>
                    <WorkspacePreview />
                </div>
            </section>

            {/* Impact strip */}
            <section aria-labelledby="impact-heading" className="border-b">
                <h2 id="impact-heading" className="sr-only">
                    Impact so far
                </h2>
                <div className="mx-auto max-w-6xl px-4 py-8 md:px-6">
                    <dl className="grid grid-cols-2 gap-6 sm:grid-cols-3 lg:grid-cols-5">
                        {stats.map((s) => (
                            <div key={s.label} className="flex flex-col-reverse">
                                <dt className="text-muted-foreground text-sm">{s.label}</dt>
                                <dd className="font-display text-3xl font-semibold">{s.value}</dd>
                            </div>
                        ))}
                    </dl>
                    <p className="text-muted-foreground mt-4 text-xs">
                        Live figures from the{' '}
                        <Link href="/impact" className="text-primary underline">
                            public impact dashboard
                        </Link>
                        . Verified results only.
                    </p>
                </div>
            </section>

            {/* How it works */}
            <section id="how-it-works" className="mx-auto max-w-6xl scroll-mt-20 px-4 py-16 md:px-6">
                <p className="text-primary text-xs font-semibold tracking-[0.18em] uppercase">How it works</p>
                <h2 className="font-display mt-2 text-3xl font-semibold">Five steps from idea to investment</h2>
                <ol className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    {STEPS.map(([title, text], i) => (
                        <li key={title} className="bg-card rounded-xl border p-5">
                            <span className="bg-primary/10 text-primary grid size-9 place-items-center rounded-full font-semibold">{i + 1}</span>
                            <h3 className="mt-3 font-semibold">{title}</h3>
                            <p className="text-muted-foreground mt-1 text-sm">{text}</p>
                        </li>
                    ))}
                </ol>
            </section>

            {/* Roles */}
            <section id="roles" className="bg-surface scroll-mt-20 border-y">
                <div className="mx-auto max-w-6xl px-4 py-16 md:px-6">
                    <p className="text-primary text-xs font-semibold tracking-[0.18em] uppercase">Built for everyone in the ecosystem</p>
                    <h2 className="font-display mt-2 text-3xl font-semibold">One platform, a dashboard for every role</h2>
                    <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {ROLES.map((r) => (
                            <div key={r.title} className="bg-card flex flex-col rounded-xl border p-5">
                                <r.icon className="text-primary size-7" aria-hidden />
                                <h3 className="mt-3 font-semibold">{r.title}</h3>
                                <ul className="text-muted-foreground mt-2 flex-1 space-y-1.5 text-sm">
                                    {r.points.map((p) => (
                                        <li key={p} className="flex gap-2">
                                            <Check className="text-primary mt-0.5 size-4 shrink-0" aria-hidden /> {p}
                                        </li>
                                    ))}
                                </ul>
                                <Link href={r.href} className="text-primary mt-4 inline-flex min-h-11 items-center gap-1 text-sm font-semibold">
                                    {r.cta} <ArrowRight className="size-4" aria-hidden />
                                </Link>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* New: built with founders and mentors */}
            <section id="whats-new" className="mx-auto max-w-6xl scroll-mt-20 px-4 py-16 md:px-6">
                <p className="text-primary text-xs font-semibold tracking-[0.18em] uppercase">New · shaped by mentors and founders</p>
                <h2 className="font-display mt-2 text-3xl font-semibold">See the prototype, the mentor and the deal before you commit</h2>
                <p className="text-muted-foreground mt-3 max-w-3xl">
                    Mentors put real time and money into prototypes. Now that investment is visible, students and innovators can compare offers before
                    applying, and investors see the full story in one place.
                </p>
                <div className="mt-8 grid items-start gap-8 lg:grid-cols-[1.3fr_1fr]">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {NEW_FEATURES.map((f) => (
                            <div key={f.title} className="bg-card rounded-xl border p-5">
                                <f.icon className="text-primary size-6" aria-hidden />
                                <h3 className="mt-3 font-semibold">{f.title}</h3>
                                <p className="text-muted-foreground mt-1 text-sm">{f.text}</p>
                            </div>
                        ))}
                    </div>
                    <div className="space-y-4">
                        <MentorOfferPreview />
                        <div className="flex flex-col gap-3 sm:flex-row">
                            <Link
                                href="/register"
                                className="bg-primary inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-lg px-5 font-semibold text-white"
                            >
                                Submit an idea <ArrowRight className="size-4" aria-hidden />
                            </Link>
                            <Link
                                href="/register"
                                className="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border px-5 font-semibold"
                            >
                                Publish a mentor offer
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            {/* Investors */}
            <section id="investors" className="mx-auto grid max-w-6xl scroll-mt-20 items-center gap-10 px-4 py-16 md:px-6 lg:grid-cols-2">
                <div>
                    <p className="text-primary text-xs font-semibold tracking-[0.18em] uppercase">For investors</p>
                    <h2 className="font-display mt-2 text-3xl font-semibold">Every project you back, easy to track</h2>
                    <p className="text-muted-foreground mt-3">
                        Receive pitches that match your interests, meet teams, ask questions and invest, then follow updates, goals and engagement for
                        each project from one portfolio.
                    </p>
                    <ul className="mt-5 space-y-2 text-sm">
                        {[
                            'Only mentor-approved, checked projects',
                            'Investment thesis and risk grade on every pitch',
                            'Public portfolio page, with amounts private if you prefer',
                        ].map((t) => (
                            <li key={t} className="flex gap-2">
                                <BadgeCheck className="text-primary size-5 shrink-0" aria-hidden /> {t}
                            </li>
                        ))}
                    </ul>
                </div>
                <div className="bg-card overflow-hidden rounded-2xl border shadow-sm">
                    <div className="flex items-center justify-between border-b px-4 py-3">
                        <span className="font-semibold">My portfolio</span>
                        <span className="text-muted-foreground text-xs">Sample data</span>
                    </div>
                    <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr>
                                    {['Project', 'Invested', 'Stake', 'Goals', 'Update'].map((h) => (
                                        <th key={h} className="px-4 py-2 font-medium">
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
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
                                            <span className={goals === 'At risk' ? 'text-amber-700' : 'text-emerald-700'}>{goals}</span>
                                        </td>
                                        <td className={update === 'Overdue' ? 'px-4 py-3 text-red-700' : 'text-muted-foreground px-4 py-3'}>
                                            {update}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            {/* Built for South Africa */}
            <section className="bg-surface border-y">
                <div className="mx-auto max-w-6xl px-4 py-16 md:px-6">
                    <p className="text-primary text-xs font-semibold tracking-[0.18em] uppercase">Built for South Africa</p>
                    <h2 className="font-display mt-2 text-3xl font-semibold">Everything a South African founder needs, in one place</h2>
                    <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {SA.map((f) => (
                            <div key={f.title} className="bg-card rounded-xl border p-5">
                                <f.icon className="text-primary size-6" aria-hidden />
                                <h3 className="mt-3 font-semibold">{f.title}</h3>
                                <p className="text-muted-foreground mt-1 text-sm">{f.text}</p>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* Pricing */}
            <section id="pricing" className="mx-auto max-w-6xl scroll-mt-20 px-4 py-16 md:px-6">
                <p className="text-primary text-xs font-semibold tracking-[0.18em] uppercase">Pricing</p>
                <h2 className="font-display mt-2 text-3xl font-semibold">Free for students and mentors</h2>
                <div className="mt-8 grid gap-4 md:grid-cols-3">
                    {[
                        {
                            name: 'Students & mentors',
                            price: 'Free',
                            per: '',
                            note: 'Learning, mentoring, workspace and goals.',
                            cta: 'Join free',
                            featured: true,
                        },
                        {
                            name: 'Investors',
                            price: zar(pricing.investor_monthly),
                            per: '/month',
                            note: `Data rooms, due-diligence reports, early access. Or ${zar(pricing.investor_yearly)} a year.`,
                            cta: 'Become a member',
                            featured: false,
                        },
                        {
                            name: 'Organisations',
                            price: zar(pricing.organisation_yearly),
                            per: '/year',
                            note: `Starter licence: cohorts, goals and impact reports. Growth ${zar(pricing.organisation_growth_yearly)} a year; Enterprise on quote.`,
                            cta: 'Talk to us',
                            featured: false,
                        },
                    ].map((p) => (
                        <div key={p.name} className={p.featured ? 'bg-navy rounded-2xl p-6 text-white' : 'bg-card rounded-2xl border p-6'}>
                            <h3 className="font-semibold">{p.name}</h3>
                            <p className="font-display mt-2 text-3xl font-semibold">
                                {p.price}
                                {p.per && (
                                    <span
                                        className={p.featured ? 'text-base font-normal text-white/70' : 'text-muted-foreground text-base font-normal'}
                                    >
                                        {p.per}
                                    </span>
                                )}
                            </p>
                            <p className={p.featured ? 'mt-2 text-sm text-white/75' : 'text-muted-foreground mt-2 text-sm'}>{p.note}</p>
                            <Link
                                href="/register"
                                className={
                                    p.featured
                                        ? 'bg-primary mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-lg font-semibold text-white'
                                        : 'mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-lg border font-semibold'
                                }
                            >
                                {p.cta}
                            </Link>
                        </div>
                    ))}
                </div>
                {pricing.note && <p className="text-muted-foreground mt-4 text-xs">{pricing.note}</p>}
            </section>

            {/* FAQ */}
            <section id="faq" className="bg-surface scroll-mt-20 border-y">
                <div className="mx-auto max-w-3xl px-4 py-16 md:px-6">
                    <h2 className="font-display text-3xl font-semibold">Questions people ask</h2>
                    <div className="mt-6 divide-y rounded-xl border bg-white">
                        {faqs.map((f) => (
                            <details key={f.question} className="group px-5">
                                <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 font-medium">
                                    {f.question}
                                    <ChevronDown
                                        className="text-muted-foreground size-5 shrink-0 transition-transform group-open:rotate-180"
                                        aria-hidden
                                    />
                                </summary>
                                <p className="text-muted-foreground pb-5 text-sm">{f.answer}</p>
                            </details>
                        ))}
                    </div>
                </div>
            </section>

            {/* CTA */}
            <section className="mx-auto max-w-6xl px-4 py-16 md:px-6">
                <div className="bg-primary relative overflow-hidden rounded-3xl px-6 py-12 text-center text-white md:px-12">
                    <Smartphone className="mx-auto size-10 text-white/80" aria-hidden />
                    <h2 className="font-display mt-4 text-3xl font-semibold">Your idea deserves a mentor.</h2>
                    <p className="mx-auto mt-2 max-w-xl text-white">Join free today. Learn, build and pitch with the right people behind you.</p>
                    <div className="mt-6 flex flex-col justify-center gap-3 sm:flex-row">
                        <Link href="/register" className="bg-navy inline-flex min-h-12 items-center justify-center rounded-lg px-6 font-semibold">
                            Create free account
                        </Link>
                        <Link
                            href="/register"
                            className="inline-flex min-h-12 items-center justify-center rounded-lg border border-white/50 px-6 font-semibold hover:bg-white/10"
                        >
                            Become a mentor
                        </Link>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
