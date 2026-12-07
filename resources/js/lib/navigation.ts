import { type NavItem } from '@/types';
import { GraduationCap, LayoutGrid, Rocket } from 'lucide-react';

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
];
