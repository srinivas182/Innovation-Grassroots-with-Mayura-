import { Link } from '@inertiajs/react';

export interface InboxItem {
    key: string;
    title: string;
    detail: string;
    href: string;
    action: string;
    urgent: boolean;
    at: string | null;
}

/**
 * S36 "Do this now": the single most important thing waiting for this person, with a button that goes straight to it.
 * Dark on every theme so it is the first thing the eye lands on. Shows how many more are waiting in the Inbox.
 */
export function NowCard({ item, more = 0 }: { item: InboxItem; more?: number }) {
    return (
        <section
            aria-labelledby="now-h"
            className="flex flex-col gap-3 rounded-2xl bg-[#13201B] p-4 text-white md:flex-row md:items-center md:gap-6 md:px-6 md:py-5"
        >
            <div className="min-w-0 flex-1">
                <p className="text-[12.5px] font-semibold text-[#F2C46D]">Do this now</p>
                <h2 id="now-h" className="mt-1 text-lg leading-snug font-semibold md:text-xl">
                    {item.title}
                </h2>
                {item.detail && <p className="mt-1 text-sm leading-relaxed text-[#D5DED9] md:text-[15px]">{item.detail}</p>}
            </div>
            <div className="flex flex-wrap items-center gap-3 md:flex-col md:items-end">
                <Link
                    href={item.href}
                    className="inline-flex min-h-11 items-center justify-center rounded-xl bg-[#F2C46D] px-5 text-[15px] font-semibold text-[#13201B] hover:bg-[#f5d08a] focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                >
                    {item.action}
                </Link>
                {more > 0 && (
                    <Link href="/inbox" className="text-sm text-[#D5DED9] underline underline-offset-2 hover:text-white">
                        {more} more waiting
                    </Link>
                )}
            </div>
        </section>
    );
}
