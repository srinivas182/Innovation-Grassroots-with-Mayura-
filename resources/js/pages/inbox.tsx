import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, ChevronRight, MessagesSquare } from 'lucide-react';

import { ActionList } from '@/components/ux/action-list';
import { type InboxItem } from '@/components/ux/now-card';
import AppLayout from '@/layouts/app-layout';

/** S36 Inbox: everything waiting for this person in the role they are viewing as, most urgent first. */
export default function Inbox({ items, roleLabel }: { items: InboxItem[]; roleLabel: string }) {
    const urgent = items.filter((i) => i.urgent).length;

    return (
        <AppLayout breadcrumbs={[{ title: 'Inbox', href: '/inbox' }]}>
            <Head title="Inbox" />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-bold">Inbox</h1>
                    <p className="text-muted-foreground text-sm">
                        What is waiting for you as {roleLabel.toLowerCase()}
                        {urgent > 0 ? `: ${urgent} need${urgent === 1 ? 's' : ''} you soon.` : '.'}
                    </p>
                </header>
                {/* Issues 24 Dec: messages are one tap from the Inbox, not only behind the header icon. */}
                <Link
                    href="/messages"
                    className="bg-card hover:bg-muted/50 flex min-h-14 items-center gap-3 rounded-2xl border px-4 py-3 focus-visible:ring-2 focus-visible:ring-[#0b7f67] focus-visible:outline-none"
                >
                    <MessagesSquare className="text-primary size-5 shrink-0" aria-hidden="true" />
                    <span className="min-w-0 flex-1">
                        <span className="block font-medium">Messages</span>
                        <span className="text-muted-foreground block text-sm">Your conversations with people on the platform</span>
                    </span>
                    <ChevronRight className="text-muted-foreground size-4 shrink-0" aria-hidden="true" />
                </Link>
                {items.length === 0 ? (
                    <section className="bg-card flex flex-col items-center gap-3 rounded-2xl border p-8 text-center">
                        <CheckCircle2 className="text-primary size-10" aria-hidden="true" />
                        <h2 className="text-lg font-semibold">Nothing is waiting for you</h2>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            When someone asks you something or a step needs you, it appears here and on your home page.
                        </p>
                        <Link
                            href="/dashboard"
                            className="text-primary inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-2"
                        >
                            Back to home
                        </Link>
                    </section>
                ) : (
                    <ActionList items={items} />
                )}
                <p className="text-muted-foreground text-xs">
                    Notifications about things already done are under the bell.{' '}
                    <Link href="/notifications" className="underline">
                        See all notifications
                    </Link>
                </p>
            </div>
        </AppLayout>
    );
}
