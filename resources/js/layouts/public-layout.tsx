import AppLogoIcon from '@/components/app-logo-icon';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

const NAV = [
    { label: 'How it works', href: '/#how-it-works' },
    { label: 'Students', href: '/#roles' },
    { label: 'Mentors', href: '/#whats-new' },
    { label: 'Idea Bank', href: '/#whats-new' },
    { label: 'Investors', href: '/#investors' },
    { label: 'Challenges', href: '/challenges' },
    { label: 'Impact', href: '/impact' },
];

/** Layout for public pages (landing, portfolios, impact): header, content, footer. */
export default function PublicLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage<SharedData>().props;

    return (
        <div className="bg-background min-h-screen">
            <a
                href="#main"
                className="focus:bg-primary sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:px-4 focus:py-2 focus:text-white"
            >
                Skip to content
            </a>
            <header className="bg-background/90 sticky top-0 z-40 border-b backdrop-blur">
                <nav aria-label="Primary" className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 md:px-6">
                    <Link href="/" className="flex min-w-0 items-center gap-2 font-bold">
                        <span className="bg-primary flex size-8 items-center justify-center rounded-lg">
                            <AppLogoIcon className="size-5 text-white" />
                        </span>
                        <span className="truncate text-sm sm:text-base">Grassroots Enterprise</span>
                    </Link>
                    <ul className="hidden items-center gap-1 lg:flex">
                        {NAV.map((n) => (
                            <li key={n.label}>
                                <a
                                    href={n.href}
                                    className="text-muted-foreground hover:text-foreground inline-flex min-h-11 items-center px-3 text-sm font-medium"
                                >
                                    {n.label}
                                </a>
                            </li>
                        ))}
                    </ul>
                    <div className="flex shrink-0 items-center gap-1">
                        {auth.user ? (
                            <Link
                                href="/dashboard"
                                className="bg-navy inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-semibold text-white"
                            >
                                Dashboard
                            </Link>
                        ) : (
                            <>
                                <Link href="/login" className="hover:text-primary inline-flex min-h-11 items-center px-3 text-sm font-semibold">
                                    Log in
                                </Link>
                                <Link
                                    href="/register"
                                    className="bg-navy inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-semibold text-white"
                                >
                                    Join free
                                </Link>
                            </>
                        )}
                    </div>
                </nav>
            </header>
            <main id="main">{children}</main>
            <footer className="bg-navy text-white/70">
                <div className="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:grid-cols-2 md:grid-cols-4 md:px-6">
                    <div className="space-y-3">
                        <div className="flex items-center gap-2 font-bold text-white">
                            <span className="bg-primary flex size-8 items-center justify-center rounded-lg">
                                <AppLogoIcon className="size-5 text-white" />
                            </span>
                            Grassroots Enterprise
                        </div>
                        <p className="text-sm">South Africa&apos;s innovation &amp; investment ecosystem.</p>
                    </div>
                    <FooterColumn
                        title="Platform"
                        links={[
                            ['How it works', '/#how-it-works'],
                            ['Challenges', '/challenges'],
                            ['Impact', '/impact'],
                            ['Questions', '/#faq'],
                        ]}
                    />
                    <FooterColumn
                        title="Join as"
                        links={[
                            ['Student', '/register'],
                            ['Mentor', '/register'],
                            ['Investor', '/register'],
                        ]}
                    />
                    <FooterColumn
                        title="Legal"
                        links={[
                            ['Privacy (POPIA)', '/privacy'],
                            ['Terms', '/terms'],
                            ['Code of conduct', '/code-of-conduct'],
                            ['System status', '/status'],
                        ]}
                    />
                </div>
                <div className="border-t border-white/10">
                    <p className="mx-auto max-w-6xl px-4 py-4 text-xs md:px-6">
                        © {new Date().getFullYear()} Grassroots Enterprise · Made in South Africa
                    </p>
                </div>
            </footer>
        </div>
    );
}

function FooterColumn({ title, links }: { title: string; links: [string, string][] }) {
    return (
        <div>
            <h2 className="mb-3 text-sm font-semibold text-white">{title}</h2>
            <ul className="space-y-1 text-sm">
                {links.map(([label, href]) => (
                    <li key={label}>
                        <a href={href} className="inline-flex min-h-9 items-center hover:text-white">
                            {label}
                        </a>
                    </li>
                ))}
            </ul>
        </div>
    );
}
