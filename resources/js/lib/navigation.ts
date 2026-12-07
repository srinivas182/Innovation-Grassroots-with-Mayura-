import { type NavItem } from '@/types';
import { LayoutGrid } from 'lucide-react';

/** Main navigation, shared by the sidebar (desktop) and the bottom tab bar (phones). Modules add items as they ship. */
export const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
    },
];
