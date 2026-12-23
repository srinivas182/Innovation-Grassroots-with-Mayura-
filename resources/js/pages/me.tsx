import { Head, Link, router } from '@inertiajs/react';
import { Award, BadgeCheck, Bell, ChevronRight, KeyRound, LifeBuoy, LogOut, Palette, Shield, UserRound, UsersRound } from 'lucide-react';

import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

interface Props {
    person: { name: string; email: string; verified: boolean; headline: string | null };
    role: string;
    roleLabel: string;
    roles: { value: string; label: string }[];
    profileDone: boolean;
}

const LINKS = [
    { title: 'Profile', detail: 'Your name, photo, headline and industries', url: '/settings/profile', icon: UserRound },
    { title: 'My certificates', detail: 'Courses you finished', url: '/learn#certificates', icon: Award },
    { title: 'Notifications', detail: 'What reaches you by WhatsApp, SMS and email', url: '/settings/notifications', icon: Bell },
    { title: 'Password and sign-in', detail: 'Password and two-step sign-in', url: '/settings/security', icon: KeyRound },
    { title: 'Privacy', detail: 'Your data, consents and downloads', url: '/settings/privacy', icon: Shield },
    { title: 'Appearance', detail: 'Light, dark or follow your phone', url: '/settings/appearance', icon: Palette },
    { title: 'Help', detail: 'Guides, and a person if you are stuck', url: '/support', icon: LifeBuoy },
];

/** S36 Me: the person, their roles (switch with one tap), account settings, help and sign out, in one place. */
export default function Me({ person, role, roleLabel, roles, profileDone }: Props) {
    const cleanup = useMobileNavigation();
    const switchTo = (r: string) => {
        if (r !== role) router.patch('/settings/roles', { active_role: r }, { onSuccess: () => router.visit('/dashboard') });
    };
    const initials = person.name
        .split(' ')
        .map((p) => p[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();

    return (
        <AppLayout breadcrumbs={[{ title: 'Me', href: '/me' }]}>
            <Head title="Me" />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4 md:p-6">
                <section className="bg-card flex flex-wrap items-center gap-4 rounded-2xl border p-4">
                    <span
                        className="bg-primary/10 grid size-14 shrink-0 place-items-center rounded-full text-lg font-bold text-[#0b5f46] dark:text-emerald-200"
                        aria-hidden="true"
                    >
                        {initials}
                    </span>
                    <div className="min-w-0 flex-1">
                        <h1 className="flex items-center gap-1.5 text-xl font-bold">
                            {person.name}
                            {person.verified && <BadgeCheck className="text-primary size-5" aria-label="Verified member" />}
                        </h1>
                        <p className="text-muted-foreground truncate text-sm">{person.headline ?? person.email}</p>
                    </div>
                    {!profileDone && (
                        <Link
                            href="/profile/setup"
                            className="bg-primary text-primary-foreground inline-flex min-h-11 w-full items-center justify-center rounded-lg px-3 text-sm font-semibold sm:w-auto"
                        >
                            Finish profile
                        </Link>
                    )}
                </section>

                <section aria-labelledby="roles-h" className="bg-card rounded-2xl border p-4">
                    <div className="flex items-baseline justify-between">
                        <h2 id="roles-h" className="font-semibold">
                            Your roles
                        </h2>
                        <Link
                            href="/settings/roles"
                            className="text-primary -my-2.5 inline-block py-2.5 text-sm font-medium underline underline-offset-2"
                        >
                            Add a role
                        </Link>
                    </div>
                    <p className="text-muted-foreground mt-1 text-sm">You are viewing as {roleLabel}. Tap another role to switch.</p>
                    <div className="mt-3 flex flex-wrap gap-2">
                        {roles.map((r) => (
                            <button
                                key={r.value}
                                type="button"
                                onClick={() => switchTo(r.value)}
                                aria-pressed={r.value === role}
                                className={cn(
                                    'inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-medium',
                                    r.value === role ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted',
                                )}
                            >
                                <UsersRound className="size-4" aria-hidden="true" />
                                {r.label}
                            </button>
                        ))}
                    </div>
                </section>

                <nav aria-label="Account" className="bg-card overflow-hidden rounded-2xl border">
                    <ul className="divide-y">
                        {LINKS.map((l) => (
                            <li key={l.url}>
                                <Link href={l.url} className="hover:bg-muted/50 flex min-h-14 items-center gap-3 px-4 py-2.5">
                                    <l.icon className="text-muted-foreground size-5 shrink-0" aria-hidden="true" />
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{l.title}</span>
                                        <span className="text-muted-foreground block text-sm">{l.detail}</span>
                                    </span>
                                    <ChevronRight className="text-muted-foreground size-4" aria-hidden="true" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>

                <Link
                    method="post"
                    href={route('logout')}
                    as="button"
                    onClick={cleanup}
                    className="bg-card flex min-h-12 items-center justify-center gap-2 rounded-2xl border text-sm font-semibold text-[#8A2A0B] dark:text-red-300"
                >
                    <LogOut className="size-4" aria-hidden="true" /> Sign out
                </Link>
            </div>
        </AppLayout>
    );
}
