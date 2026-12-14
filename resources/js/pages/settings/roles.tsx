import { Head, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import { FormStatus } from '@/components/auth/form-status';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

/** What each role adds, shown before someone adds it. */
const ADD_HINTS: Record<string, string> = {
    innovator: 'Learn, register ideas, form a team and build a venture.',
    mentor: 'Apply and pass vetting to guide teams and back prototypes.',
    investor: 'Complete investor onboarding, then back mentor-approved ventures.',
    idea_buyer: 'Buy, license or build ideas from the Idea Bank.',
    organisation_admin: 'Register a support organisation and run programmes.',
    corporate_admin: 'Post challenges and pilots, and find suppliers.',
    service_provider: 'List your services and answer quote requests.',
};

const STATUS: Record<string, string> = {
    'add-mentor-role': 'To apply as a mentor, add the Mentor role below first.',
};

export default function Roles({
    roles,
    activeRole,
    addable = [],
    status,
}: {
    roles: Option[];
    activeRole: string | null;
    addable?: Option[];
    status?: string | null;
}) {
    const choose = (value: string) => router.patch(route('identity.settings.roles.update'), { active_role: value }, { preserveScroll: true });
    const add = useForm<{ role: string }>({ role: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'Roles', href: '/settings/roles' }]}>
            <Head title="Roles" />
            <SettingsLayout>
                <div className="space-y-10">
                    <FormStatus message={status ? (STATUS[status] ?? null) : null} tone="info" />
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

                    {addable.length > 0 && (
                        <div className="space-y-4">
                            <HeadingSmall
                                title="Add a role"
                                description="Use the platform in another way too. Some roles have checks before you can start, such as mentor vetting."
                            />
                            <ul className="divide-y rounded-lg border">
                                {addable.map((r) => (
                                    <li key={r.value} className="flex flex-wrap items-center gap-3 p-4 text-sm">
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">{r.label}</p>
                                            {ADD_HINTS[r.value] && <p className="text-muted-foreground">{ADD_HINTS[r.value]}</p>}
                                        </div>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={add.processing}
                                            onClick={() => {
                                                add.transform(() => ({ role: r.value }));
                                                add.post(route('identity.settings.roles.add'));
                                            }}
                                        >
                                            <Plus className="size-4" aria-hidden /> Add {r.label}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                            <InputError message={add.errors.role} />
                        </div>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
