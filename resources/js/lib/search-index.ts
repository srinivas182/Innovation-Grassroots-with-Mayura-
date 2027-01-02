import { navGroups, type NavContext } from '@/lib/role-navigation';
import {
    Bell,
    BookOpen,
    FileCheck,
    Heart,
    KeyRound,
    LifeBuoy,
    Lock,
    MonitorSmartphone,
    Palette,
    Scale,
    Settings,
    ShieldCheck,
    UserCog,
    UserRound,
} from 'lucide-react';

/** S67 One page the search can open. `role` is set when the page belongs to another of the person's roles. */
export interface PageHit {
    title: string;
    href: string;
    where: string;
    Icon?: React.ElementType;
    role?: string;
    roleLabel?: string;
    words: string;
}

/**
 * S67 Everyday words people type for a page, so "money", "bank" or "approve" find the right screen even when the
 * menu calls it something else. Matched by the start of the page address.
 */
const KEYWORDS: Record<string, string> = {
    '/dashboard': 'home start overview today',
    '/inbox': 'notifications alerts to do tasks waiting',
    '/messages': 'chat talk dm conversation',
    '/me': 'my account profile goals progress',
    '/learn': 'courses study lessons certificates training',
    '/ideas': 'my idea sell register list payout bank',
    '/idea-bank': 'buy ideas marketplace nda offer deal',
    '/idea-teams': 'join a team co-founder idea',
    '/mentors': 'coach advisor match mentor',
    '/teams': 'group members invite team',
    '/ventures': 'startup company business my venture',
    '/challenges': 'competition prize hackathon enter',
    '/jobs': 'work vacancy learnership internship',
    '/events': 'demo day meetup workshop calendar',
    '/funding': 'grants loans money funders',
    '/referrals': 'invite friends link share',
    '/pilots': 'pilot trial customer',
    '/providers': 'lawyer accountant services supplier quote',
    '/quotes': 'quote request price service',
    '/cofounders': 'partner co-founder find',
    '/investor': 'invest shares portfolio money',
    '/investor/pitches': 'discover startups deals invest',
    '/investor/fica': 'fica kyc documents proof of address',
    '/mentor/inbox': 'requests applications accept decline',
    '/mentor/sessions': 'meetings calls book',
    '/mentor/offer': 'price fee terms equity',
    '/funds': 'sponsor money grant',
    '/sponsor': 'sponsor reach challenges',
    '/organisations': 'company org members chapter',
    '/admin': 'operations staff hq',
    '/admin/verifications': 'verify members id criminal record approve reject trust check',
    '/admin/reviews': 'due diligence venture approve hq review check submitted ventures',
    '/admin/escrow': 'money payments payout seller paid receipt proof tradesafe',
    '/admin/idea-deals': 'idea sale money buyer seller',
    '/admin/users': 'people accounts members roles block',
    '/admin/cases': 'complaints reports safety',
    '/admin/moderation': 'flagged content posts',
    '/admin/billing': 'invoice company details vat',
    '/admin/analytics': 'stats numbers charts',
    '/admin/organisations': 'companies org checks',
    '/admin/venture-referrals': 'bank intro referral',
    '/settings/profile': 'account name email phone',
    '/settings/password': 'password change reset',
    '/settings/security': 'two factor 2fa login security',
    '/settings/roles': 'switch role add role founder mentor investor',
    '/settings/notifications': 'emails whatsapp sms alerts',
    '/settings/appearance': 'dark mode light theme',
    '/settings/privacy': 'privacy data popia delete',
    '/support': 'help contact problem question',
    '/trust-check': 'verified member id selfie criminal record check',
};

const SETTINGS: Omit<PageHit, 'words'>[] = [
    { title: 'Profile and contact details', href: '/settings/profile', where: 'Settings', Icon: UserRound },
    { title: 'About you', href: '/settings/about-you', where: 'Settings', Icon: UserCog },
    { title: 'Password', href: '/settings/password', where: 'Settings', Icon: KeyRound },
    { title: 'Sign-in and security', href: '/settings/security', where: 'Settings', Icon: Lock },
    { title: 'Devices', href: '/settings/devices', where: 'Settings', Icon: MonitorSmartphone },
    { title: 'Roles', href: '/settings/roles', where: 'Settings', Icon: Settings },
    { title: 'Notifications', href: '/settings/notifications', where: 'Settings', Icon: Bell },
    { title: 'Appearance (dark mode)', href: '/settings/appearance', where: 'Settings', Icon: Palette },
    { title: 'Privacy', href: '/settings/privacy', where: 'Settings', Icon: Heart },
    { title: 'Consent', href: '/settings/consent', where: 'Settings', Icon: FileCheck },
    { title: 'Conflicts of interest', href: '/settings/conflicts', where: 'Settings', Icon: Scale },
    { title: 'Verified member', href: '/trust-check', where: 'Account', Icon: ShieldCheck },
    { title: 'Help', href: '/support', where: 'Help', Icon: LifeBuoy },
    { title: 'Terms of use', href: '/terms', where: 'Help', Icon: BookOpen },
    { title: 'Privacy policy', href: '/privacy', where: 'Help', Icon: BookOpen },
];

function keywordsFor(href: string): string {
    const path = href.split(/[?#]/)[0];
    const keys = Object.keys(KEYWORDS)
        .filter((k) => path === k || path.startsWith(k + '/'))
        .sort((a, b) => b.length - a.length);
    return keys.length ? KEYWORDS[keys[0]] : '';
}

/** Every page the person can open: the role they are viewing first, then their other roles (opening one switches role). */
export function pageIndex(nav: NavContext | null | undefined, modules: Record<string, boolean>): PageHit[] {
    const seen = new Set<string>();
    const out: PageHit[] = [];
    const add = (p: Omit<PageHit, 'words'>) => {
        if (seen.has(p.href)) return;
        seen.add(p.href);
        out.push({ ...p, words: `${p.title} ${p.where} ${keywordsFor(p.href)}`.toLowerCase() });
    };
    for (const g of navGroups(nav, modules)) for (const i of g.items) add({ title: i.title, href: i.url, where: g.label, Icon: i.icon ?? undefined });
    for (const s of SETTINGS) add(s);
    if (nav) {
        for (const r of nav.roles.filter((r) => r.value !== nav.role)) {
            for (const g of navGroups({ ...nav, role: r.value, roleLabel: r.label, counts: {} }, modules)) {
                for (const i of g.items)
                    add({ title: i.title, href: i.url, where: g.label, Icon: i.icon ?? undefined, role: r.value, roleLabel: r.label });
            }
        }
    }
    return out;
}

/**
 * Score a page for what was typed: every word must match the start of a word in the title, group or everyday words.
 * Title matches count most, then an exact title, then the start of the title. 0 means no match.
 */
export function scorePage(p: PageHit, query: string): number {
    const terms = query.toLowerCase().split(/\s+/).filter(Boolean);
    if (!terms.length) return 0;
    const title = p.title.toLowerCase();
    const titleWords = title.split(/[^a-z0-9]+/);
    const groupWords = p.where.toLowerCase().split(/[^a-z0-9]+/);
    const keyWords = p.words.slice(title.length + p.where.length + 2).split(/[^a-z0-9-]+/);
    let score = 0;
    for (const t of terms) {
        // "verify" also finds "verified" and "verifications"; "payments" finds "payment".
        const stem = t.length > 4 ? t.replace(/(ies|ing|ed|es|s|y|e)$/, '') : t;
        const hit = (w: string) => w.startsWith(t) || (stem !== t && w.startsWith(stem));
        if (titleWords.some(hit)) score += 10;
        else if (title.includes(t)) score += 6;
        else if (keyWords.some(hit)) score += 5;
        else if (groupWords.some(hit)) score += 2;
        else return 0;
    }
    if (title === query.toLowerCase().trim()) score += 20;
    else if (title.startsWith(query.toLowerCase().trim())) score += 8;
    if (p.role) score -= 3;
    return score;
}

/** Recently opened pages and items, newest first, kept in this browser. */
const RECENT_KEY = 'ge-recent';
export interface Recent {
    title: string;
    href: string;
    text?: string | null;
}
export function readRecent(): Recent[] {
    try {
        return (JSON.parse(window.localStorage.getItem(RECENT_KEY) ?? '[]') as Recent[]).slice(0, 6);
    } catch {
        return [];
    }
}
export function saveRecent(r: Recent) {
    try {
        const list = [r, ...readRecent().filter((x) => x.href !== r.href)].slice(0, 6);
        window.localStorage.setItem(RECENT_KEY, JSON.stringify(list));
    } catch {
        // Private browsing: nothing is remembered.
    }
}
