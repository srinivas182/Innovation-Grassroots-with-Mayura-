import { type NavItem } from '@/types';
import { BookOpenCheck, GraduationCap, LayoutGrid, Rocket, ShieldCheck, UserCheck, Users } from 'lucide-react';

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
];

/** Staff tools (moderators and administrators). Each team adds its queues here. */
export const staffNavItems: NavItem[] = [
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
];
