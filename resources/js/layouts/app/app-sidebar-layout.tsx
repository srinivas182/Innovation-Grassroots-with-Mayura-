import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { MobileTabBar } from '@/components/mobile-tab-bar';
import { ReportProblem } from '@/components/uat/report-problem';
import { WelcomeBanner } from '@/components/welcome-banner';
import { tabItems, type NavContext } from '@/lib/role-navigation';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { LifeBuoy, Settings, ShieldCheck } from 'lucide-react';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: { children: React.ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    const { nav, modules, testCode, trustBlocked } = usePage<
        SharedData & { testCode?: string | null; nav: NavContext | null; modules: Record<string, boolean>; trustBlocked?: boolean }
    >().props;

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar">
                {testCode ? (
                    <p className="border-b border-amber-200 bg-amber-50 px-4 py-1.5 text-center text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        Test server: every one-time code is <strong>{testCode}</strong>. No real messages or money move.
                    </p>
                ) : null}
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <WelcomeBanner />
                <div className="pb-20 md:pb-16">{children}</div>
            </AppContent>
            <ReportProblem />
            {/* S36 Until HQ verifies the member, the tabs are only the check, Help and Settings, as in the side menu. */}
            <MobileTabBar
                items={
                    trustBlocked
                        ? [
                              { title: 'Verified member', short: 'Verify', url: '/trust-check', icon: ShieldCheck },
                              { title: 'Help', url: '/support', icon: LifeBuoy },
                              { title: 'Settings', url: '/settings/profile', icon: Settings },
                          ]
                        : tabItems(nav, modules)
                }
                counts={nav?.counts ?? {}}
            />
        </AppShell>
    );
}
