import { type NavItem } from '@/types';
import {
    BadgeCheck,
    BarChart3,
    BookOpenCheck,
    Briefcase,
    Building2,
    CalendarDays,
    ClipboardCheck,
    Compass,
    DoorOpen,
    FileText,
    Flag,
    Gauge,
    GraduationCap,
    HandCoins,
    Handshake,
    Image,
    Landmark,
    LayoutGrid,
    LifeBuoy,
    MessageSquareText,
    Mic,
    PieChart,
    Rocket,
    Settings2,
    ShieldCheck,
    Target,
    ToggleRight,
    TrendingUp,
    Trophy,
    UserCheck,
    UserCog,
    Users,
    UsersRound,
    Wrench,
} from 'lucide-react';

/** Main navigation, shared by the sidebar (desktop) and the bottom tab bar (phones). Modules add items as they ship. */
export const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'Learn',
        module: 'learning',
        url: '/learn',
        icon: GraduationCap,
    },
    {
        title: 'Teams',
        module: 'mentorship',
        url: '/teams',
        icon: UsersRound,
        roles: ['student', 'founder'],
    },
    {
        title: 'Mentoring',
        module: 'mentorship',
        url: '/mentor/dashboard',
        icon: Compass,
        roles: ['mentor'],
    },
    {
        title: 'Investing',
        module: 'investing',
        url: '/investor',
        icon: TrendingUp,
        roles: ['investor'],
    },
    {
        title: 'My portfolio',
        module: 'investing',
        url: '/investor/portfolio',
        icon: PieChart,
        roles: ['investor'],
    },
    {
        title: 'Organisation',
        url: '/organisations',
        icon: Building2,
        roles: ['organisation_admin'],
    },
    {
        title: 'Ventures',
        url: '/ventures',
        icon: Rocket,
    },
    {
        title: 'Mentors',
        module: 'mentorship',
        url: '/mentors',
        icon: Users,
    },
    {
        title: 'Challenges',
        module: 'challenges',
        url: '/challenges',
        icon: Trophy,
    },
    {
        title: 'Co-founders',
        module: 'cofounders',
        url: '/cofounders',
        icon: UsersRound,
        roles: ['student', 'founder', 'mentor'],
    },
    {
        title: 'Jobs',
        module: 'jobs',
        url: '/jobs',
        icon: Briefcase,
    },
    {
        title: 'Service providers',
        module: 'providers',
        url: '/providers',
        icon: Wrench,
        roles: ['student', 'founder', 'service_provider'],
    },
    {
        title: 'Events',
        module: 'events',
        url: '/events',
        icon: CalendarDays,
    },
    {
        title: 'Pilots',
        module: 'pilots',
        url: '/pilots',
        icon: Handshake,
        roles: ['student', 'founder'],
    },
    {
        title: 'Funding',
        url: '/funding',
        icon: HandCoins,
    },
];

/** Staff tools (moderators and administrators). Each team adds its queues here. */
export const staffNavItems: NavItem[] = [
    {
        title: 'Operations',
        url: '/admin',
        icon: Gauge,
        roles: ['admin', 'moderator'],
    },
    {
        title: 'Moderation',
        url: '/admin/moderation',
        icon: Flag,
        roles: ['admin', 'moderator'],
    },
    {
        title: 'Cases',
        url: '/admin/cases',
        icon: LifeBuoy,
    },
    {
        title: 'Users',
        url: '/admin/users',
        icon: UserCog,
        roles: ['admin'],
    },
    {
        title: 'Identity checks',
        url: '/admin/kyc',
        icon: ShieldCheck,
    },
    {
        title: 'Goals',
        url: '/admin/goals',
        icon: Target,
    },
    {
        title: 'Due diligence',
        url: '/admin/reviews',
        icon: ClipboardCheck,
    },
    {
        title: 'Mentor vetting',
        url: '/admin/mentors',
        icon: UserCheck,
    },
    {
        title: 'Organisations',
        url: '/admin/organisations',
        icon: Building2,
    },
    {
        title: 'Course builder',
        url: '/learn/manage',
        icon: BookOpenCheck,
    },
    {
        title: 'Funding Hub',
        url: '/admin/funding',
        icon: Landmark,
    },
    {
        title: 'Pages',
        url: '/admin/pages',
        icon: FileText,
    },
    {
        title: 'Stories',
        url: '/admin/stories',
        icon: Mic,
    },
    {
        title: 'Funding report',
        url: '/admin/funding-report',
        icon: BarChart3,
    },
    {
        title: 'Media',
        url: '/admin/media',
        icon: Image,
    },
    {
        title: 'Billing',
        url: '/admin/billing',
        icon: Settings2,
        roles: ['admin'],
    },
    {
        title: 'Provider checks',
        url: '/admin/providers',
        icon: BadgeCheck,
        roles: ['admin', 'moderator'],
    },
    {
        title: 'Deals',
        url: '/admin/deals',
        icon: HandCoins,
        roles: ['admin', 'moderator'],
    },
    {
        title: 'Exits',
        url: '/admin/exits',
        icon: DoorOpen,
        roles: ['admin', 'moderator'],
    },
    {
        title: 'Modules and audit',
        url: '/admin/modules',
        icon: ToggleRight,
        roles: ['admin'],
    },
    {
        title: 'Messaging',
        url: '/admin/messaging',
        icon: MessageSquareText,
        roles: ['admin'],
    },
];

/** Items the person may see, based on their roles. */
export const visibleNavItems = (items: NavItem[], roles: string[], modules: Record<string, boolean> = {}) =>
    items.filter((i) => (!i.roles || i.roles.some((r) => roles.includes(r))) && (!i.module || modules[i.module] !== false));
