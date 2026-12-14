import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { MobileTabBar } from '@/components/mobile-tab-bar';
import { ReportProblem } from '@/components/uat/report-problem';
import { mainNavItems, visibleNavItems } from '@/lib/navigation';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: { children: React.ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    const { auth, testCode } = usePage<SharedData & { testCode?: string | null }>().props;

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar">
                {testCode ? (
                    <p className="border-b border-amber-200 bg-amber-50 px-4 py-1.5 text-center text-xs text-amber-900">
                        Test server: every one-time code is <strong>{testCode}</strong>. No real messages or money move.
                    </p>
                ) : null}
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div className="pb-20 md:pb-0">{children}</div>
            </AppContent>
            <ReportProblem />
            <MobileTabBar items={visibleNavItems(mainNavItems, auth?.roles ?? [])} />
        </AppShell>
    );
}
