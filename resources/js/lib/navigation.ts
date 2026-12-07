import { type NavItem } from '@/types';
import {
    BookOpenCheck,
    FileText,
    GraduationCap,
    HandCoins,
    Image,
    Landmark,
    LayoutGrid,
    LifeBuoy,
    Rocket,
    Settings2,
    ShieldCheck,
    UserCheck,
    Users,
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
        title: 'Funding',
        url: '/funding',
        icon: HandCoins,
    },
];

/** Staff tools (moderators and administrators). Each team adds its queues here. */
export const staffNavItems: NavItem[] = [
    {
        title: 'Safeguarding',
        url: '/admin/safeguarding',
        icon: LifeBuoy,
    },
    {
        title: 'Identity checks',
        url: '/admin/kyc',
        icon: ShieldCheck,
    },
    {
        title: 'Mentor vetting',
        url: '/admin/mentors',
        icon: UserCheck,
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
        title: 'Site settings',
        url: '/admin/settings',
        icon: Settings2,
    },
];
