import { type NavItem } from '@/types';
import {
    Activity,
    Award,
    BadgeCheck,
    BarChart3,
    BookOpen,
    Bot,
    Briefcase,
    Building2,
    CalendarDays,
    CircleDollarSign,
    ClipboardCheck,
    Coins,
    Compass,
    CreditCard,
    Factory,
    FileBarChart,
    FileCheck,
    FileText,
    Flag,
    FolderLock,
    Gauge,
    Gift,
    Globe,
    GraduationCap,
    HandCoins,
    Handshake,
    Heart,
    House,
    Image,
    Inbox,
    KeyRound,
    Landmark,
    LayoutDashboard,
    LifeBuoy,
    Lightbulb,
    LineChart,
    MessagesSquare,
    PieChart,
    Plug,
    Rocket,
    School,
    Search,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
    Sprout,
    Star,
    Target,
    Trophy,
    UserCheck,
    UserCog,
    UserRound,
    Users,
    UsersRound,
    Vault,
    Video,
    Wrench,
} from 'lucide-react';

/**
 * S21.1 The menu for the role being viewed: grouped, in the order people use it, with counters from the server.
 * Everyone keeps the same "Explore" group, so the whole platform is one click away whatever the role.
 */
export interface NavGroup {
    label: string;
    items: NavItem[];
}

export interface NavContext {
    role: string;
    roleLabel: string;
    roles: { value: string; label: string }[];
    counts: Record<string, number>;
    venture: { slug: string; name: string } | null;
    organisation: { slug: string; name: string; type: string } | null;
    chapter: { slug: string; name: string } | null;
    partnerPortal?: boolean;
    sponsorPortal?: boolean;
    hasQuotes?: boolean;
}

const overview: NavItem = { title: 'Overview', url: '/dashboard', icon: LayoutDashboard };

const explore: NavItem[] = [
    { title: 'Learn', url: '/learn', icon: GraduationCap, module: 'learning' },
    { title: 'Ventures', url: '/ventures', icon: Rocket },
    { title: 'Mentors', url: '/mentors', icon: Users, module: 'mentorship' },
    { title: 'Idea Bank', url: '/idea-bank', icon: Lightbulb, module: 'idea_bank' },
    { title: 'Challenges', url: '/challenges', icon: Trophy, module: 'challenges' },
    { title: 'Jobs', url: '/jobs', icon: Briefcase, module: 'jobs' },
    { title: 'Events', url: '/events', icon: CalendarDays, module: 'events' },
    { title: 'Funding', url: '/funding', icon: HandCoins },
    { title: 'Invite people', url: '/referrals', icon: Gift },
    { title: 'My certificates', url: '/learn#certificates', icon: Award },
];

function roleGroups(ctx: NavContext): NavGroup[] {
    const v = ctx.venture ? `/ventures/${ctx.venture.slug}` : null;
    const o = ctx.organisation ? `/organisations/${ctx.organisation.slug}` : null;
    const corporate = ctx.organisation ? ['corporate', 'municipality'].includes(ctx.organisation.type) : ctx.role === 'corporate_admin';

    switch (ctx.role) {
        case 'investor':
            return [
                {
                    label: 'Invest',
                    items: [
                        overview,
                        { title: 'Discover pitches', short: 'Pitches', url: '/investor/pitches', icon: Search },
                        { title: 'Investing desk', short: 'Desk', url: '/investor', icon: Compass },
                        { title: 'My portfolio', short: 'Portfolio', url: '/investor/portfolio', icon: PieChart },
                    ],
                },
                {
                    label: 'Invest together',
                    items: [
                        { title: 'Investment clubs', short: 'Clubs', url: '/investor/clubs', icon: UsersRound },
                        { title: 'Syndicates', url: '/investor/syndicates', icon: Handshake },
                    ],
                },
                {
                    label: 'Account',
                    items: [
                        { title: 'Statements', url: '/investor/statements', icon: FileText },
                        { title: 'Before you invest', url: '/investor/check', icon: ClipboardCheck },
                        { title: 'FICA for investing', url: '/investor/fica', icon: ShieldCheck },
                        { title: 'Country and currency', url: '/investor/residency', icon: Globe },
                        { title: 'Membership', url: '/investor/membership', icon: Star },
                    ],
                },
            ];
        case 'founder':
            return [
                {
                    label: 'My venture',
                    items: [
                        overview,
                        { title: 'My ventures', url: '/ventures', icon: Rocket },
                        ...(v
                            ? [
                                  { title: 'Pitch', url: `${v}/pitch`, icon: Sparkles },
                                  { title: 'Investors', url: `${v}/investors`, icon: CircleDollarSign },
                                  // QA E2E-19 Founders reach their milestone plan and submit evidence from the menu.
                                  { title: 'Milestones', url: `${v}/milestones`, icon: Flag },
                                  { title: 'Data room', url: `${v}/data-room`, icon: FolderLock },
                                  { title: 'Monthly updates', url: `${v}/updates`, icon: LineChart },
                              ]
                            : []),
                    ],
                },
                {
                    label: 'Grow',
                    items: [
                        { title: 'Mentors for you', short: 'Mentors', url: '/mentors/for-you', icon: UserCheck, module: 'mentorship' },
                        { title: 'Team', url: '/teams', icon: UsersRound, module: 'mentorship' },
                        { title: 'Pilots', url: '/pilots', icon: Target, module: 'pilots' },
                        { title: 'Service providers', url: '/providers', icon: Wrench, module: 'providers' },
                        { title: 'My quotes', url: '/quotes', icon: FileCheck, module: 'providers' },
                        { title: 'Co-founders', url: '/cofounders', icon: Handshake, module: 'cofounders' },
                        ...(v ? [{ title: 'Supplier pack', url: `${v}/supplier`, icon: BadgeCheck }] : []),
                    ],
                },
            ];
        case 'mentor':
            return [
                {
                    label: 'Mentoring',
                    items: [
                        overview,
                        { title: 'Requests', url: '/mentor/inbox', icon: Inbox },
                        { title: 'My teams', url: '/mentor/dashboard', icon: UsersRound },
                        { title: 'Sessions', url: '/mentor/sessions', icon: Video },
                        { title: 'Questions', url: '/mentor/questions', icon: MessagesSquare },
                        { title: 'Milestone reviews', url: '/mentor/milestones', icon: Flag },
                    ],
                },
                {
                    label: 'My practice',
                    items: [
                        { title: 'Profile', url: '/mentor/profile', icon: UserCheck },
                        { title: 'Offer and terms', url: '/mentor/offer', icon: HandCoins },
                        { title: 'Investment ledger', url: '/mentor/investments', icon: Coins },
                        { title: 'Funds', url: '/funds', icon: HandCoins },
                        { title: 'My contribution', url: '/mentor/contribution', icon: BarChart3 },
                        { title: 'Organisations', url: '/mentor/organisations', icon: Building2 },
                        { title: 'Judging', url: '/judging', icon: Flag, module: 'challenges' },
                    ],
                },
            ];
        case 'idea_buyer':
            return [
                {
                    label: 'Idea Bank',
                    items: [
                        overview,
                        { title: 'Browse ideas', short: 'Ideas', url: '/idea-bank', icon: Lightbulb },
                        { title: 'My deals', url: '/idea-bank/deals', icon: Handshake },
                        { title: 'My interests', url: '/idea-bank/profile', icon: Target },
                        { title: 'Check a registration', short: 'Check', url: '/idea-bank/verify', icon: KeyRound },
                    ],
                },
            ];
        case 'organisation_admin':
        case 'corporate_admin':
            return [
                {
                    label: corporate ? 'Corporate' : 'Organisation',
                    items: [
                        overview,
                        { title: 'Organisation', short: 'Org', url: o ?? '/organisations', icon: Building2 },
                        ...(o && corporate
                            ? [
                                  { title: 'Challenges', url: `${o}/challenges`, icon: Trophy },
                                  { title: 'Pilots', url: `${o}/pilots`, icon: Target },
                                  { title: 'ESD and B-BBEE', short: 'ESD', url: `${o}/esd`, icon: BarChart3 },
                                  { title: 'Find suppliers', url: `${o}/suppliers`, icon: Search },
                              ]
                            : []),
                        ...(o ? [{ title: 'Incubation intakes', short: 'Incubation', url: `${o}/incubation`, icon: Sprout }] : []),
                        ...(o ? [{ title: 'Our mentors', short: 'Mentors', url: `${o}/mentors`, icon: Users }] : []),
                        { title: 'Mentor funds', short: 'Funds', url: '/funds', icon: HandCoins },
                        ...(o ? [{ title: 'Demographics', short: 'Reports', url: `${o}/demographics`, icon: PieChart }] : []),
                        { title: 'New event', url: '/events/create', icon: CalendarDays },
                        ...(o && !corporate ? [{ title: 'Challenges', url: `${o}/challenges`, icon: Trophy }] : []),
                    ],
                },
            ];
        case 'service_provider':
            return [
                {
                    label: 'My practice',
                    items: [
                        overview,
                        { title: 'Leads and quote requests', short: 'Leads', url: '/provider#leads', icon: Inbox },
                        { title: 'My listing', short: 'Listing', url: '/provider', icon: Wrench },
                        { title: 'Plan and billing', short: 'Billing', url: '/billing', icon: CreditCard },
                        { title: 'Provider directory', short: 'Directory', url: '/providers', icon: Users },
                    ],
                },
            ];
        case 'campus_ambassador':
            return [
                {
                    label: 'Chapter',
                    items: [
                        overview,
                        ...(ctx.chapter
                            ? [
                                  {
                                      title: 'Chapter and leaderboard',
                                      short: 'Chapter',
                                      url: `/organisations/${ctx.chapter.slug}/chapter`,
                                      icon: Trophy,
                                  },
                              ]
                            : []),
                        { title: 'Organisation', short: 'Org', url: '/organisations', icon: Building2 },
                    ],
                },
            ];
        case 'guardian':
            return [
                {
                    label: 'Family',
                    items: [
                        overview,
                        { title: 'Get help', url: '/support', icon: LifeBuoy },
                        { title: 'Privacy', url: '/settings/privacy', icon: Heart },
                    ],
                },
            ];
        case 'admin':
        case 'moderator': {
            const admin = ctx.role === 'admin';
            return [
                {
                    label: 'Operate',
                    items: [
                        overview,
                        { title: 'Operations', url: '/admin', icon: Gauge },
                        { title: 'Cases', url: '/admin/cases', icon: ShieldAlert },
                        { title: 'Moderation', url: '/admin/moderation', icon: Flag },
                        { title: 'Reports', url: '/admin/reports', icon: FileBarChart },
                        { title: 'Analytics', url: '/admin/analytics', icon: BarChart3 },
                        { title: 'Demographics', short: 'Reports', url: '/admin/reports/demographics', icon: PieChart },
                        { title: 'Consent register', url: '/admin/consents', icon: FileCheck },
                        { title: 'System status', url: '/admin/status', icon: Activity },
                    ],
                },
                {
                    label: 'Checks',
                    items: [
                        // S26 Part B One place for every role's verification (replaces Identity checks and Mentor vetting).
                        { title: 'Verifications', url: '/admin/verifications', icon: ShieldCheck },
                        { title: 'Due diligence', url: '/admin/reviews', icon: ClipboardCheck },
                        { title: 'Venture referrals', short: 'Referrals', url: '/admin/venture-referrals', icon: Handshake },
                        { title: 'Prototypes', url: '/admin/prototypes', icon: Rocket },
                        { title: 'Organisations', url: '/admin/organisations', icon: Building2 },
                        { title: 'Provider checks', url: '/admin/providers', icon: Wrench },
                        { title: 'FICA checks', url: '/admin/fica', icon: FileCheck },
                        { title: 'Referral checks', url: '/admin/referrals', icon: Gift },
                    ],
                },
                // QA GE-013 Moderators check deals, evidence and applications; money set-up and payouts are for administrators.
                {
                    label: 'Money',
                    items: [
                        { title: 'Deals', url: '/admin/deals', icon: Handshake },
                        { title: 'Milestones', url: '/admin/milestones', icon: Target },
                        { title: 'Syndicates', url: '/admin/syndicates', icon: UsersRound },
                        { title: 'Idea deals', url: '/admin/idea-deals', icon: Lightbulb },
                        { title: 'Partner applications', url: '/admin/partner-applications', icon: Landmark },
                        { title: 'Mentor investment', url: '/admin/mentor-investments', icon: HandCoins },
                        ...(admin
                            ? [
                                  { title: 'Escrow', url: '/admin/escrow', icon: Vault },
                                  { title: 'Ambassador payouts', url: '/admin/ambassador-payouts', icon: Coins },
                                  { title: 'Exits', url: '/admin/exits', icon: LineChart },
                                  { title: 'Billing', url: '/admin/billing', icon: CircleDollarSign },
                                  { title: 'Investment partners', url: '/admin/partners', icon: Landmark },
                              ]
                            : []),
                    ],
                },
                {
                    label: 'Content',
                    items: [
                        { title: 'Course builder', url: '/learn/manage', icon: BookOpen },
                        { title: 'Funding Hub', url: '/admin/funding', icon: HandCoins },
                        { title: 'Pages', url: '/admin/pages', icon: FileText },
                        { title: 'Industries', url: '/admin/industries', icon: Factory },
                        { title: 'Campuses', url: '/admin/campuses', icon: School },
                        { title: 'Stories', url: '/admin/stories', icon: Sparkles },
                        { title: 'Media', url: '/admin/media', icon: Image },
                        ...(admin
                            ? [
                                  { title: 'Funding report', url: '/admin/funding-report', icon: BarChart3 },
                                  { title: 'Diaspora and rates', url: '/admin/diaspora', icon: Globe },
                              ]
                            : []),
                        { title: 'AI review', url: '/admin/ai', icon: Bot },
                    ],
                },
                {
                    label: 'Platform',
                    items: [
                        ...(admin
                            ? [
                                  { title: 'Users', url: '/admin/users', icon: UserCog },
                                  { title: 'Integrations', url: '/admin/integrations', icon: Plug },
                                  { title: 'Messaging', url: '/admin/messaging', icon: MessagesSquare },
                                  { title: 'Modules and audit', url: '/admin/modules', icon: Wrench },
                                  { title: 'Launch', url: '/admin/launch', icon: Rocket },
                                  { title: 'Acceptance testing', url: '/admin/uat', icon: ClipboardCheck },
                                  { title: 'Pilot cohort', url: '/admin/pilot', icon: Users },
                              ]
                            : []),
                        { title: 'Platform goals', url: '/admin/goals/platform', icon: Target },
                    ],
                },
            ].filter((g) => g.items.length > 0);
        }
        default:
            return [
                {
                    label: 'Learn and build',
                    items: [
                        overview,
                        { title: 'Courses', url: '/learn/courses', icon: GraduationCap, module: 'learning' },
                        { title: 'My ideas', url: '/ideas', icon: Lightbulb, module: 'idea_bank' },
                        { title: 'Ideas looking for a team', short: 'Join a team', url: '/idea-teams', icon: UsersRound, module: 'idea_bank' },
                        { title: 'Mentors for you', short: 'Mentors', url: '/mentors/for-you', icon: UserCheck, module: 'mentorship' },
                        { title: 'Teams', url: '/teams', icon: Users, module: 'mentorship' },
                        { title: 'Co-founders', url: '/cofounders', icon: Handshake, module: 'cofounders' },
                    ],
                },
            ];
    }
}

/**
 * S36 The five tabs every role has, in the same order: Home, Inbox, the role's main thing, Learn or Discover, Me.
 * They are the phone's bottom bar and the first group of the desktop menu; everything else sits under them.
 */
export function primaryTabs(ctx: NavContext | null | undefined, modules: Record<string, boolean> = {}): NavItem[] {
    const role = ctx?.role ?? 'student';
    const on = (m?: string) => !m || modules[m] !== false;
    const v = ctx?.venture ? `/ventures/${ctx.venture.slug}` : null;
    const o = ctx?.organisation ? `/organisations/${ctx.organisation.slug}` : null;
    const learn: NavItem = { title: 'Learn', url: '/learn', icon: GraduationCap, module: 'learning' };
    const main: Record<string, NavItem> = {
        student: on('idea_bank')
            ? { title: 'My ideas', short: 'My idea', url: '/ideas', icon: Lightbulb }
            : { title: 'Teams', url: '/teams', icon: Users },
        founder: { title: 'My venture', short: 'Venture', url: v ?? '/ventures', icon: Rocket },
        mentor: { title: 'My teams', url: '/mentor/dashboard', icon: UsersRound },
        investor: { title: 'My portfolio', short: 'Portfolio', url: '/investor/portfolio', icon: PieChart },
        idea_buyer: { title: 'My deals', short: 'Deals', url: '/idea-bank/deals', icon: Handshake },
        service_provider: { title: 'My listing', short: 'Listing', url: '/provider', icon: Wrench },
        organisation_admin: { title: 'Organisation', short: 'Org', url: o ?? '/organisations', icon: Building2 },
        corporate_admin: { title: 'Organisation', short: 'Org', url: o ?? '/organisations', icon: Building2 },
        campus_ambassador: ctx?.chapter
            ? { title: 'Chapter and leaderboard', short: 'Campus', url: `/organisations/${ctx.chapter.slug}/chapter`, icon: School }
            : { title: 'Organisation', short: 'Campus', url: '/organisations', icon: School },
        guardian: { title: 'Get help', short: 'Help', url: '/support', icon: LifeBuoy },
        admin: { title: 'Verifications', short: 'Checks', url: '/admin/verifications', icon: ShieldCheck },
        moderator: { title: 'Verifications', short: 'Checks', url: '/admin/verifications', icon: ShieldCheck },
    };
    const fourth: Record<string, NavItem> = {
        investor: { title: 'Discover pitches', short: 'Discover', url: '/investor/pitches', icon: Search },
        idea_buyer: { title: 'Browse ideas', short: 'Ideas', url: '/idea-bank', icon: Lightbulb },
        service_provider: { title: 'Provider directory', short: 'Directory', url: '/providers', icon: Search },
        admin: { title: 'Reports', url: '/admin/reports', icon: FileBarChart },
        moderator: { title: 'Reports', url: '/admin/reports', icon: FileBarChart },
    };
    const third = main[role] ?? main.student;
    const four = fourth[role] ?? (on(learn.module) ? learn : { title: 'Ventures', url: '/ventures', icon: Rocket });

    return [
        { title: 'Home', url: '/dashboard', icon: House },
        { title: 'Inbox', url: '/inbox', icon: Inbox },
        third,
        four,
        { title: 'Me', url: '/me', icon: UserRound },
    ];
}

/** The groups to show: the role's own groups, then "Explore" without anything already listed. Module switches apply. */
export function navGroups(ctx: NavContext | null | undefined, modules: Record<string, boolean> = {}): NavGroup[] {
    const context: NavContext = ctx ?? {
        role: 'student',
        roleLabel: 'Learner',
        roles: [],
        counts: {},
        venture: null,
        organisation: null,
        chapter: null,
    };
    const on = (i: NavItem) => !i.module || modules[i.module] !== false;
    // S36 The five tabs lead the menu on every screen size; the role's other pages follow, without repeating them.
    const tabs = primaryTabs(context, modules);
    /*
     * Issues 24 Dec: on the side menu, Messages sits under Inbox (not only behind the header icon), and mentors find
     * their profile in Main. The phone's bottom bar keeps its five tabs.
     */
    const main: NavItem[] = [
        ...tabs.slice(0, 2),
        { title: 'Messages', url: '/messages', icon: MessagesSquare },
        ...tabs.slice(2),
        ...(context.role === 'mentor' ? [{ title: 'My profile', url: '/mentor/profile', icon: UserCheck }] : []),
    ];
    const tabUrls = new Set(main.map((t) => t.url));
    const groups = [
        { label: 'Main', items: main },
        ...roleGroups(context).map((g) => ({ ...g, items: g.items.filter((i) => on(i) && !tabUrls.has(i.url)) })),
    ];
    const seen = new Set(groups.flatMap((g) => g.items.map((i) => i.url)));
    // S57 Quotes asked for from any role (a mentor, a learner) are always reachable.
    const quotes: NavItem[] =
        context.hasQuotes && !seen.has('/quotes') ? [{ title: 'My quotes', url: '/quotes', icon: FileCheck, module: 'providers' }] : [];
    const rest = [...quotes, ...explore].filter((i) => on(i) && !seen.has(i.url));
    const partner: NavGroup[] = context.partnerPortal
        ? [{ label: 'Licensed partner', items: [{ title: 'Partner portal', url: '/partner', icon: Landmark }] }]
        : [];
    const sponsor: NavGroup[] = context.sponsorPortal
        ? [
              {
                  label: 'Sponsor',
                  items: [
                      { title: 'Sponsor portal', url: '/sponsor', icon: HandCoins },
                      { title: 'Mentor funds', url: '/funds', icon: Coins },
                  ],
              },
          ]
        : [];
    return [
        ...groups,
        ...partner,
        ...sponsor,
        ...(rest.length ? [{ label: context.role === 'admin' || context.role === 'moderator' ? 'Platform pages' : 'Explore', items: rest }] : []),
    ].filter((g) => g.items.length > 0);
}

/** Up to five destinations for the phone tab bar. */
export function tabItems(ctx: NavContext | null | undefined, modules: Record<string, boolean> = {}): NavItem[] {
    return primaryTabs(ctx, modules);
}
