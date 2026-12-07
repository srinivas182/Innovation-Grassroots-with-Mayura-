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
}
export interface ActionItem {
    id: number;
    title: string;
    owner: string | null;
    dueOn: string | null;
    done: boolean;
    overdue: boolean;
}

const TABS = [
    ['Overview', ''],
    ['Meetings', '/meetings'],
    ['Questions', '/questions'],
    ['Files and feedback', '/files'],
    ['Weekly updates', '/updates'],
] as const;

/** Header, tabs and breadcrumbs shared by every workspace page. */
export function WorkspaceShell({ frame, title, children }: { frame: WorkspaceFrame; title: string; children: ReactNode }) {
    const { url } = usePage<SharedData>();
    const base = `/teams/${frame.team.slug}/workspace`;
    const path = url.split('?')[0];

    return (
        <AppLayout
            breadcrumbs={[
                { title: frame.team.name, href: `/teams/${frame.team.slug}` },
                { title: 'Workspace', href: base },
            ]}
        >
            <Head title={`${title} · ${frame.team.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Team workspace" title={frame.team.name} description={`Mentor: ${frame.mentor.name}`} />
                <nav className="-mx-1 flex gap-1 overflow-x-auto border-b pb-px" aria-label="Workspace">
                    {TABS.map(([label, suffix]) => {
                        const href = base + suffix;
                        const active = suffix === '' ? path === base : path.startsWith(href);
                        return (
                            <Link
                                key={label}
                                href={href}
                                className={cn(
                                    'shrink-0 rounded-t-md px-3 py-2 text-sm whitespace-nowrap',
                                    active
                                        ? 'border-emerald text-foreground border-b-2 font-semibold'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {label}
                            </Link>
                        );
                    })}
                </nav>
                {children}
            </div>
        </AppLayout>
    );
}
