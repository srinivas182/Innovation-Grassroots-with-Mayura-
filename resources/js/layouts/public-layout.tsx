import AppLogoIcon from '@/components/app-logo-icon';
import { PatternBand } from '@/components/public/brand';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';

const NAV = [
    { label: 'How it works', href: '/#how-it-works' },
    { label: 'Who it is for', href: '/#roles' },
    { label: 'Features', href: '/#whats-new' },
    { label: 'Pricing', href: '/#pricing' },
    { label: 'Idea marketplace', href: '/idea-market' },
    { label: 'Challenges', href: '/challenges' },
    { label: 'Impact', href: '/impact' },
    { label: 'Help', href: '/help' },
];

/**
 * Layout for public pages (landing, portfolios, impact): header, content, footer.
 * QA GE-020, GE-031 Pages people also reach from inside the app pass `appShell` with a breadcrumb title,
 * so a signed-in person keeps their sidebar instead of being dropped onto the marketing header.
 */
export default function PublicLayout({ children, appShell }: { children: ReactNode; appShell?: { title: string; href: string } }) {
    const { auth } = usePage<SharedData>().props;
    const [open, setOpen] = useState(false);
    if (appShell && auth?.user) {
        return <AppLayout breadcrumbs={[appShell]}>{children}</AppLayout>;
    }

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
                        <span className="font-display truncate text-base tracking-tight sm:text-lg">Grassroots Enterprise</span>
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
                                <Link
                                    href="/login"
                                    className="hover:text-primary hidden min-h-11 items-center px-3 text-sm font-semibold sm:inline-flex"
                                >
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
                    <button
                        type="button"
                        className="hover:bg-muted inline-flex size-11 items-center justify-center rounded-lg lg:hidden"
                        aria-expanded={open}
                        aria-controls="mobile-nav"
                        aria-label={open ? 'Close menu' : 'Open menu'}
                        onClick={() => setOpen((v) => !v)}
                    >
                        {open ? <X className="size-5" /> : <Menu className="size-5" />}
                    </button>
                </nav>
                {open && (
                    <ul id="mobile-nav" className="bg-background border-t px-4 py-2 lg:hidden">
                        {NAV.map((n) => (
                            <li key={n.label}>
                                <a
                                    href={n.href}
                                    onClick={() => setOpen(false)}
                                    className="flex min-h-12 items-center border-b text-base font-medium last:border-0"
                                >
                                    {n.label}
                                </a>
                            </li>
                        ))}
                        {!auth.user && (
                            <li>
                                <Link href="/login" className="text-primary flex min-h-12 items-center text-base font-semibold">
                                    Log in
                                </Link>
                            </li>
                        )}
                    </ul>
                )}
            </header>
            <main id="main">{children}</main>
            <PatternBand />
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
                            ['Help', '/help'],
                        ]}
                    />
                    <FooterColumn
                        title="Join as"
                        links={[
                            ['Student', '/register?role=innovator'],
                            ['Mentor', '/register?role=mentor'],
                            ['Investor', '/register?role=investor'],
                            ['Licensed partner', '/partners/apply'],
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
