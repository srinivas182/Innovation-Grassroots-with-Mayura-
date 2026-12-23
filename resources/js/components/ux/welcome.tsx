import { Link, router } from '@inertiajs/react';
import { Compass, Inbox, Sparkles, X } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export interface WelcomeScreen {
    title: string;
    body: string;
    href: string;
    action: string;
}

const ICONS = [Sparkles, Compass, Inbox];

/**
 * S41c Three short screens the first time a role's home is opened. It sits on the page (not over it), so nothing is
 * blocked; Skip or Done marks it seen for this role.
 */
export function WelcomeCard({ screens, roleLabel }: { screens: WelcomeScreen[]; roleLabel: string }) {
    const [at, setAt] = useState(0);
    const [gone, setGone] = useState(false);
    if (gone) return null;
    const done = () => {
        setGone(true);
        router.post(route('welcome.seen'), {}, { preserveScroll: true, preserveState: true });
    };
    const s = screens[at];
    const Icon = ICONS[at] ?? Sparkles;
    const last = at === screens.length - 1;

    return (
        <section
            className="relative overflow-hidden rounded-2xl bg-[#0b4f43] p-5 text-white md:p-6"
            aria-roledescription="welcome"
            aria-label={`Welcome, ${roleLabel}: ${at + 1} of ${screens.length}`}
        >
            <button
                type="button"
                onClick={done}
                className="absolute top-2 right-2 flex size-11 items-center justify-center rounded-full hover:bg-white/10"
                aria-label="Skip the welcome"
            >
                <X className="size-5" aria-hidden="true" />
            </button>
            <div className="flex items-start gap-4 pr-8">
                <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white/15">
                    <Icon className="size-6" aria-hidden="true" />
                </span>
                <div className="min-w-0 space-y-1" aria-live="polite">
                    <p className="text-xs text-emerald-100">
                        Welcome · {at + 1} of {screens.length}
                    </p>
                    <h2 className="text-lg font-semibold md:text-xl">{s.title}</h2>
                    <p className="text-sm text-emerald-50">{s.body}</p>
                </div>
            </div>
            <div className="mt-4 flex flex-wrap items-center gap-2">
                <div className="mr-auto flex gap-1.5" aria-hidden="true">
                    {screens.map((_, i) => (
                        <span key={i} className={cn('h-1.5 rounded-full', i === at ? 'w-6 bg-white' : 'w-1.5 bg-white/40')} />
                    ))}
                </div>
                <Button asChild variant="outline" size="sm" className="border-white/40 bg-transparent text-white hover:bg-white/10 hover:text-white">
                    <Link href={s.href} onClick={last ? done : undefined}>
                        {s.action}
                    </Link>
                </Button>
                {last ? (
                    <Button size="sm" className="bg-white text-[#0b4f43] hover:bg-emerald-50" onClick={done}>
                        Done
                    </Button>
                ) : (
                    <Button size="sm" className="bg-white text-[#0b4f43] hover:bg-emerald-50" onClick={() => setAt(at + 1)}>
                        Next
                    </Button>
                )}
            </div>
        </section>
    );
}
