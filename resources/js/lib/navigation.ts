import { type NavItem } from '@/types';
import {
    BadgeCheck,
    BookOpenCheck,
    Briefcase,
    Building2,
    CalendarDays,
    ClipboardCheck,
    Compass,
    FileText,
    GraduationCap,
    HandCoins,
    Handshake,
    Image,
    Landmark,
    LayoutGrid,
    LifeBuoy,
    MessageSquareText,
    Rocket,
    Settings2,
    ShieldCheck,
    Target,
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
        url: '/learn',
        icon: GraduationCap,
    },
    {
        title: 'Teams',
        url: '/teams',
        icon: UsersRound,
        roles: ['student', 'founder'],
    },
    {
        title: 'Mentoring',
        url: '/mentor/dashboard',
        icon: Compass,
        roles: ['mentor'],
    },
    {
        title: 'Investing',
        url: '/investor',
        icon: TrendingUp,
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
        url: '/mentors',
        icon: Users,
    },
    {
        title: 'Challenges',
        url: '/challenges',
        icon: Trophy,
    },
    {
        title: 'Co-founders',
        url: '/cofounders',
        icon: UsersRound,
        roles: ['student', 'founder', 'mentor'],
    },
    {
        title: 'Jobs',
        url: '/jobs',
        icon: Briefcase,
    },
    {
        title: 'Service providers',
        url: '/providers',
        icon: Wrench,
        roles: ['student', 'founder', 'service_provider'],
    },
    {
        title: 'Events',
        url: '/events',
        icon: CalendarDays,
    },
    {
        title: 'Pilots',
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
        title: 'Messaging',
        url: '/admin/messaging',
        icon: MessageSquareText,
        roles: ['admin'],
    },
];

/** Items the person may see, based on their roles. */
export const visibleNavItems = (items: NavItem[], roles: string[]) => items.filter((i) => !i.roles || i.roles.some((r) => roles.includes(r)));
