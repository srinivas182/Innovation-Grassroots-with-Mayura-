import AppLogoIcon from '@/components/app-logo-icon';
import { Link } from '@inertiajs/react';
import { type ReactNode } from 'react';

/** Layout for public pages (landing, portfolios, impact): header, content, footer. */
export default function PublicLayout({ children }: { children: ReactNode }) {
    return (
        <div className="bg-background min-h-screen">
            <header className="border-b">
                <nav aria-label="Primary" className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 md:px-6">
                    <Link href="/" className="flex min-w-0 items-center gap-2 font-bold">
                        <span className="bg-primary flex size-8 items-center justify-center rounded-lg">
                            <AppLogoIcon className="size-5 text-white" />
                        </span>
                        <span className="truncate text-sm sm:text-base">Grassroots Enterprise</span>
                    </Link>
                    <div className="flex shrink-0 items-center gap-1">
                        <Link href="/login" className="hover:text-primary inline-flex min-h-11 items-center px-3 text-sm font-semibold">
                            Log in
                        </Link>
                        <Link href="/register" className="bg-navy inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-semibold text-white">
                            Join free
                        </Link>
                    </div>
                </nav>
            </header>
            <main>{children}</main>
            <footer className="text-muted-foreground border-t">
                <div className="mx-auto max-w-6xl px-4 py-8 text-sm md:px-6">
                    Grassroots Enterprise · South Africa&apos;s innovation &amp; investment ecosystem
                </div>
            </footer>
        </div>
    );
}
