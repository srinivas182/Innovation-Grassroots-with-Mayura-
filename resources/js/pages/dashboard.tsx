import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Check, Copy } from 'lucide-react';
import { useState } from 'react';

import { Avatar, Bar, Chip, IconChip, Sparkline, tone } from '@/components/home/kit';
import { Card, ItemRow, PanelView, type Item, type Panel, type Ref } from '@/components/home/panels';
import { HomeMentorMatchesCard, type HomeMentorMatches } from '@/components/mentorship/home-mentor-matches';
import { YourMentorCard, type YourMentor } from '@/components/mentorship/your-mentor-card';
import { Journey } from '@/components/ux/journey';
import { NowCard, type InboxItem } from '@/components/ux/now-card';
import { WelcomeCard, type WelcomeScreen } from '@/components/ux/welcome';
import AppLayout from '@/layouts/app-layout';
import { type NavContext } from '@/lib/role-navigation';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';

interface Kpi {
    label: string;
    value: string;
    icon: string;
    tone: string;
    sub?: string | null;
    trend?: number[];
    progress?: number | null;
    delta?: { text: string; up: boolean } | null;
    chip?: { text: string; tone?: string } | null;
}

interface Home {
    role: string;
    roleLabel: string;
    hero: {
        greeting: string;
        title?: string;
        initials?: string;
        tone?: string;
        subtitle?: string;
        badges: string[];
        actions: Ref[];
        copy?: string;
        switcher?: { name: string; href: string }[] | null;
    };
    next: { label: string; title: string; text: string; actions: Ref[]; progress?: number } | null;
    kpis: Kpi[];
    rows: { widths?: number[]; panels: Panel[] }[];
    attention: Item[];
    activity: Item[];
}

interface Props {
    home: Home;
    checkinDay?: number | null;
    mentorMatches?: HomeMentorMatches | null;
    now?: InboxItem | null;
    journey?: { title: string; steps: string[]; current: number } | null;
    yourMentor?: YourMentor | null;
    welcome?: WelcomeScreen[] | null;
    childJourneys?: { title: string; steps: string[]; current: number; href: string }[];
}

/** S21.2 The home page: one layout for every role, filled by the server for the role the person is viewing as. */
export default function Dashboard({ home, checkinDay, mentorMatches, now, journey, yourMentor, welcome, childJourneys = [] }: Props) {
    const { nav } = usePage<{ nav: NavContext | null }>().props;
    // S38 With nothing waiting, the role's next step becomes the "Do this now" card instead of a box inside the greeting.
    const next = home.next?.actions[0] ? home.next : null;
    const promoted = !now && next !== null;
    const nowItem: InboxItem | null =
        now ??
        (next
            ? {
                  key: 'next',
                  title: next.title,
                  detail: next.text,
                  href: next.actions[0].href,
                  action: next.actions[0].label,
                  urgent: false,
                  at: null,
              }
            : null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: home.roleLabel, href: '/dashboard' },
        { title: 'Overview', href: '/dashboard' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Overview" />
            <div className="mx-auto flex w-full max-w-[1400px] flex-1 flex-col gap-5 p-4 md:p-6">
                {checkinDay ? (
                    <section className="tone-blue flex flex-wrap items-center gap-3 rounded-2xl bg-[var(--tone-soft)] p-4">
                        <p className="flex-1 text-sm">
                            <strong>{checkinDay === 7 ? 'How is your first week going?' : 'One month in: how is it going?'}</strong> Three quick
                            questions help us improve the platform.
                        </p>
                        <Link href="/check-in" className="bg-primary text-primary-foreground rounded-lg px-3 py-1.5 text-sm font-semibold">
                            Answer
                        </Link>
                    </section>
                ) : null}

                {/* Issues 24 Dec: the greeting comes first on every home, then the welcome and the one thing to do now. */}
                <Hero home={home} hideNext={promoted} />

                {welcome && welcome.length > 0 && <WelcomeCard screens={welcome} roleLabel={home.roleLabel} />}

                {/* S36 The one thing to do first, on every role's home. */}
                {nowItem && <NowCard item={nowItem} more={now ? Math.max(0, (nav?.counts?.['/inbox'] ?? 1) - 1) : 0} />}

                {/* S37 Where the person is on their journey, then their mentor or the mentors who match them. */}
                {journey && <Journey title={journey.title} steps={journey.steps} current={journey.current} />}

                {/* S41c Guardians: one journey per child. */}
                {childJourneys.map((j) => (
                    <Link key={j.href} href={j.href} className="block rounded-2xl focus-visible:ring-2 focus-visible:ring-[#0b7f67]">
                        <Journey title={j.title} steps={j.steps} current={j.current} />
                    </Link>
                ))}

                {yourMentor && <YourMentorCard m={yourMentor} />}

                {mentorMatches && <HomeMentorMatchesCard data={mentorMatches} />}

                {home.kpis.length > 0 && (
                    <div
                        className={cn(
                            'grid grid-cols-2 gap-3 md:gap-4',
                            home.kpis.length === 5 ? 'md:grid-cols-3 xl:grid-cols-5' : home.kpis.length === 3 ? 'md:grid-cols-3' : 'xl:grid-cols-4',
                        )}
                    >
                        {home.kpis.map((k) => (
                            <KpiTile key={k.label} k={k} />
                        ))}
                    </div>
                )}

                {home.rows.map((row, i) => (
                    <div
                        key={i}
                        className="grid grid-cols-1 gap-4 lg:[grid-template-columns:var(--cols)]"
                        style={{ '--cols': (row.widths ?? row.panels.map(() => 1)).map((w) => `minmax(0,${w}fr)`).join(' ') } as React.CSSProperties}
                    >
                        {row.panels.map((p) => (
                            <PanelView key={p.title} panel={p} />
                        ))}
                    </div>
                ))}

                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <Card
                        title="Needs your attention"
                        right={home.attention.length > 0 ? <Chip t="red">{home.attention.length}</Chip> : <Chip t="green">All clear</Chip>}
                    >
                        {home.attention.length === 0 ? (
                            <p className="text-muted-foreground flex items-center gap-2 text-sm">
                                <Check className="text-primary size-4" /> Nothing needs you right now.
                            </p>
                        ) : (
                            home.attention.map((it, i) => <ItemRow key={it.title + i} item={it} />)
                        )}
                    </Card>
                    <Card title="Recent activity" link={{ label: 'All notifications', href: '/notifications' }}>
                        {home.activity.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Updates about your work appear here.</p>
                        ) : (
                            home.activity.map((it, i) => <ItemRow key={it.title + i} item={it} />)
                        )}
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

function Hero({ home, hideNext = false }: { home: Home; hideNext?: boolean }) {
    const { hero } = home;
    const next = hideNext ? null : home.next;
    const [copied, setCopied] = useState(false);

    return (
        <section className="bg-navy relative overflow-hidden rounded-2xl p-4 text-white md:rounded-3xl md:p-7">
            <div
                aria-hidden
                className="pointer-events-none absolute -top-24 -right-16 size-80 rounded-full bg-[radial-gradient(circle,rgb(20_163_131/0.55),transparent_65%)]"
            />
            <div aria-hidden className="pointer-events-none absolute -right-10 -bottom-28 size-72 rounded-full border-[40px] border-white/[0.04]" />
            <div className="relative flex flex-col gap-4 md:gap-6 lg:flex-row lg:items-center">
                <div className="min-w-0 flex-1">
                    <div className="mb-3 hidden flex-wrap gap-2 md:flex">
                        {hero.badges.map((b) => (
                            <span key={b} className="rounded-full bg-[#5fd3b5]/15 px-2.5 py-1 text-[11px] font-semibold text-[#5fd3b5]">
                                {b}
                            </span>
                        ))}
                    </div>
                    {hero.title ? (
                        <div className="flex items-center gap-4">
                            <Avatar initials={hero.initials ?? ''} t={hero.tone} size={48} className="shadow-lg" />
                            <div className="min-w-0">
                                <p className="text-sm text-white/60">{hero.greeting}</p>
                                <h1 className="font-display text-xl font-bold tracking-tight text-balance break-words md:text-[28px]">
                                    {hero.title}
                                </h1>
                            </div>
                        </div>
                    ) : (
                        <h1 className="font-display text-xl font-bold tracking-tight md:text-[28px]">{hero.greeting}</h1>
                    )}
                    {hero.subtitle && (
                        <p className="mt-1.5 line-clamp-2 max-w-2xl text-sm text-[#b9cad6] md:mt-2 md:line-clamp-none">{hero.subtitle}</p>
                    )}
                    <div className="mt-3 flex flex-wrap gap-2 md:mt-5">
                        {hero.actions.map((a, i) => (
                            <Link
                                key={a.href}
                                href={a.href}
                                className={cn(
                                    'inline-flex h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold transition',
                                    i === 0 ? 'text-navy bg-white hover:bg-white/90' : 'border border-white/20 bg-white/10 hover:bg-white/15',
                                )}
                            >
                                {a.label}
                            </Link>
                        ))}
                        {hero.copy && (
                            <button
                                type="button"
                                onClick={() => {
                                    void navigator.clipboard?.writeText(hero.copy!);
                                    setCopied(true);
                                }}
                                className="inline-flex h-10 items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 text-sm font-semibold hover:bg-white/15"
                            >
                                {copied ? <Check className="size-4" /> : <Copy className="size-4" />} {copied ? 'Link copied' : 'Copy my link'}
                            </button>
                        )}
                    </div>
                    {hero.switcher && (
                        <div className="mt-4 flex flex-wrap items-center gap-2 text-xs text-white/60">
                            Your ventures:
                            {hero.switcher.map((v) => (
                                <Link
                                    key={v.href}
                                    href={v.href}
                                    className="rounded-full border border-white/15 px-2.5 py-1 text-white/80 hover:bg-white/10"
                                >
                                    {v.name}
                                </Link>
                            ))}
                        </div>
                    )}
                </div>
                {next && (
                    <div className="w-full shrink-0 rounded-2xl border border-white/15 bg-white/[0.07] p-4 backdrop-blur lg:w-[440px]">
                        <p className="text-[10.5px] font-bold tracking-[0.08em] text-[#5fd3b5] uppercase">{next.label}</p>
                        <p className="mt-1 text-[15px] font-semibold">{next.title}</p>
                        <p className="mt-1 text-xs text-[#b9cad6]">{next.text}</p>
                        {typeof next.progress === 'number' && <Bar pct={next.progress} className="mt-3 bg-white/15" />}
                        <div className="mt-3 flex flex-wrap gap-2">
                            {next.actions.map((a, i) => (
                                <Link
                                    key={a.href}
                                    href={a.href}
                                    className={cn(
                                        'inline-flex h-9 items-center gap-1.5 rounded-lg px-3.5 text-[13px] font-semibold',
                                        i === 0
                                            ? 'bg-primary text-primary-foreground hover:bg-primary/90'
                                            : 'border border-white/20 bg-white/10 hover:bg-white/15',
                                    )}
                                >
                                    {a.label} {i === 0 && <ArrowRight className="size-3.5" />}
                                </Link>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}

/** QA GE-016, GE-023, GE-028 Figures are never cut off: the sparkline gives way first, and labels wrap instead of truncating. */
function KpiTile({ k }: { k: Kpi }) {
    return (
        <div className="bg-card flex min-w-0 flex-col gap-1.5 rounded-2xl border p-4 shadow-[0_1px_2px_rgb(11_27_43/0.04)]">
            <div className="text-muted-foreground flex items-start gap-2 text-xs">
                <IconChip name={k.icon} t={k.tone} size="sm" />
                <span className="line-clamp-2 min-w-0">{k.label}</span>
            </div>
            <div className="flex min-w-0 items-end justify-between gap-2">
                <div className="font-display shrink-0 text-[20px] font-bold tracking-tight whitespace-nowrap md:text-[23px] 2xl:text-[25px]">
                    {k.value}
                </div>
                {k.trend && (
                    <span className="hidden min-w-0 overflow-hidden sm:block">
                        <Sparkline values={k.trend} t={tone(k.tone)} />
                    </span>
                )}
            </div>
            {typeof k.progress === 'number' && <Bar pct={k.progress} t={k.tone} />}
            <div className="text-muted-foreground flex items-start justify-between gap-2 text-[11.5px]">
                <span className="line-clamp-2 min-w-0">
                    {k.delta && (
                        <span className={cn('mr-1 font-semibold', k.delta.up ? 'text-primary' : 'text-destructive')}>{k.delta.up ? '▲' : '▼'}</span>
                    )}
                    {k.delta ? k.delta.text : k.sub}
                </span>
                {k.chip && <Chip t={k.chip.tone}>{k.chip.text}</Chip>}
            </div>
            {k.delta && k.sub && <div className="text-muted-foreground -mt-1 line-clamp-2 text-[11.5px]">{k.sub}</div>}
        </div>
    );
}
