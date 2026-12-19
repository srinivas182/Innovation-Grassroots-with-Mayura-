import { Head, Link, usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';

const COPY: Record<number, { title: string; text: string }> = {
    403: {
        title: 'This page is not open to you',
        text: 'Your role does not include this area. If you think it should, ask a platform administrator.',
    },
    404: { title: 'We could not find that page', text: 'The link may be old, or the page may have moved.' },
    419: { title: 'This page timed out', text: 'For your security the form expired. Go back, refresh the page and try again.' },
    429: { title: 'Too many tries', text: 'Please wait a minute before trying again.' },
    500: { title: 'Something went wrong on our side', text: 'We have been told about it. Please try again in a few minutes.' },
    503: { title: 'We are doing maintenance', text: 'Grassroots Enterprise will be back shortly.' },
};

/** QA GE-035 One branded error page with a clear way back, for every role. */
export default function ErrorPage({ status, message }: { status: number; message?: string | null }) {
    const page = usePage<Partial<SharedData>>();
    const signedIn = Boolean(page.props.auth?.user);
    const copy = COPY[status] ?? COPY[500];

    return (
        <div className="bg-background flex min-h-screen flex-col">
            <Head title={copy.title} />
            <header className="border-b">
                <div className="mx-auto flex max-w-3xl items-center gap-2 px-4 py-3">
                    <Link href={signedIn ? '/dashboard' : '/'} className="inline-flex items-center gap-2 font-semibold">
                        <AppLogoIcon className="size-7" />
                        Grassroots Enterprise
                    </Link>
                </div>
            </header>
            <main id="main" className="mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center gap-4 px-4 py-16">
                <p className="text-muted-foreground text-sm font-medium">Error {status}</p>
                <h1 className="font-display text-3xl font-bold tracking-tight">{copy.title}</h1>
                <p className="text-muted-foreground max-w-prose">{message ?? copy.text}</p>
                <div className="flex flex-wrap gap-2">
                    <Button asChild>
                        <Link href={signedIn ? '/dashboard' : '/'}>{signedIn ? 'Back to your dashboard' : 'Go to the home page'}</Link>
                    </Button>
                    <Button variant="outline" onClick={() => window.history.back()}>
                        Go back
                    </Button>
                    {status !== 503 && (
                        <Button asChild variant="ghost">
                            <Link href="/support">Get help</Link>
                        </Button>
                    )}
                </div>
            </main>
        </div>
    );
}
