import { Head, router } from '@inertiajs/react';

import HeadingSmall from '@/components/heading-small';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

export default function Roles({ roles, activeRole }: { roles: Option[]; activeRole: string | null }) {
    const choose = (value: string) => router.patch(route('identity.settings.roles.update'), { active_role: value }, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Roles', href: '/settings/roles' }]}>
            <Head title="Roles" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Your roles" description="Choose which dashboard you see. You keep all your roles." />
                    <div className="grid gap-2" role="radiogroup" aria-label="Active role">
                        {roles.map((r) => (
                            <button
                                key={r.value}
                                type="button"
                                role="radio"
                                aria-checked={r.value === activeRole}
                                onClick={() => choose(r.value)}
                                className={cn(
                                    'flex min-h-11 items-center justify-between rounded-lg border px-4 text-left text-sm',
                                    r.value === activeRole ? 'border-primary bg-primary/5 font-medium' : 'hover:bg-muted',
                                )}
                            >
                                {r.label}
                                {r.value === activeRole && <span className="text-primary text-xs">Active</span>}
                            </button>
                        ))}
                    </div>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
