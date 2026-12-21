import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    roles: string[];
    activeRole: string | null;
    isStaff: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    /** S27 One or two words for the phone tab bar, where long titles wrap. */
    short?: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Show only to people holding one of these roles. */
    roles?: string[];
    /** Hide when this module is switched off (S7-A2). */
    module?: string;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash?: { status?: string | null };
    unread?: { notifications: number } | null;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    mobile?: string | null;
    mobile_verified_at?: string | null;
    verified_at?: string | null;
    status?: 'active' | 'pending_guardian' | 'suspended';
    active_role?: string | null;
    low_data_mode?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
