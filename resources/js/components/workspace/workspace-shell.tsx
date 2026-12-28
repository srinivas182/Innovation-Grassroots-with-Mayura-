import { Head, Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

export interface WorkspaceFrame {
    team: { slug: string; name: string; stage: string | null };
    mentor: { id: number; name: string };
    role: 'mentor' | 'member' | 'staff';
    members: { id: number; name: string }[];
    /** What is waiting for this person on each tab. */
    counts?: Partial<Record<'plan' | 'questions' | 'money', number>>;
}
export interface ActionItem {
    id: number;
    title: string;
    owner: string | null;
    dueOn: string | null;
    done: boolean;
    overdue: boolean;
}

/** S41b One workspace for everything the team and its mentor do together. Weekly updates are reached from the Plan tab. */
const TABS = [
    ['Overview', '', null],
    ['Plan', '/plan', 'plan'],
    ['Sessions', '/meetings', null],
    ['Questions', '/questions', 'questions'],
    ['Money', '/money', 'money'],
    ['Files', '/files', null],
    ['Team', '/team', null],
    ['Record', '/record', null],
    // S54 After the Venture Builder certificate: providers, investors and idea buyers.
    ['Investors & buyers', '/market', null],
] as const;

/** Header, tabs and breadcrumbs shared by every workspace page. */
export function WorkspaceShell({
    frame,
    title,
    children,
    wide = false,
}: {
    frame: WorkspaceFrame;
    title: string;
    children: ReactNode;
    /** The plan board needs the room. */
    wide?: boolean;
}) {
    const { url } = usePage<SharedData>();
    const base = `/teams/${frame.team.slug}/workspace`;
    const path = url.split('?')[0];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Teams', href: '/teams' },
                { title: frame.team.name, href: base },
            ]}
        >
            <Head title={`${title} · ${frame.team.name}`} />
            <div className={cn('mx-auto w-full space-y-5 p-4 md:space-y-6 md:p-6', wide ? 'max-w-6xl' : 'max-w-4xl')}>
                <PageHeader eyebrow="Team workspace" title={frame.team.name} description={`Mentor: ${frame.mentor.name}`} />
                <nav className="-mx-4 flex gap-1 overflow-x-auto border-b px-4 pb-px md:mx-0 md:px-0" aria-label="Workspace">
                    {TABS.map(([label, suffix, countKey]) => {
                        const href = base + suffix;
                        const active =
                            suffix === '' ? path === base : path.startsWith(href) || (suffix === '/plan' && path.startsWith(base + '/updates'));
                        const count = countKey ? (frame.counts?.[countKey] ?? 0) : 0;
                        return (
                            <Link
                                key={label}
                                href={href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-11 shrink-0 items-center gap-1.5 rounded-t-md px-3 text-sm whitespace-nowrap',
                                    active
                                        ? 'border-emerald text-foreground border-b-2 font-semibold'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {label}
                                {count > 0 && (
                                    <span
                                        className="rounded-full bg-[#b42318] px-1.5 text-[11px] leading-5 font-semibold text-white"
                                        aria-label={`${count} waiting`}
                                    >
                                        {count}
                                    </span>
                                )}
                            </Link>
                        );
                    })}
                </nav>
                {children}
            </div>
        </AppLayout>
    );
}
