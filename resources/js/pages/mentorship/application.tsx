import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronLeft, Clock } from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { StageBar, Thread, type ThreadEntry } from '@/components/ux/thread';
import AppLayout from '@/layouts/app-layout';

interface Props {
    request: { id: number; status: string; daysLeft: number | null; canWithdraw: boolean; canAnswer: boolean };
    mentor: { id: number | null; name: string; headline: string | null };
    entries: ThreadEntry[];
    stage: number;
    stages: string[];
}

/**
 * S37 An application to a mentor as one conversation: the pitch, the mentor's question, the answer box, the decision.
 * The answer box sits at the bottom of the screen like a chat, so answering is one step from the notification.
 */
export default function Application({ request, mentor, entries, stage, stages }: Props) {
    const form = useForm({ answer: '' });
    const initials = mentor.name
        .split(' ')
        .map((p) => p[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
    const send = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('mentorship.requests.answer', request.id), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Mentors for you', href: '/mentors/for-you' },
                { title: mentor.name, href: '#' },
            ]}
        >
            <Head title={`Application to ${mentor.name}`} />
            <div className="mx-auto flex w-full max-w-2xl flex-1 flex-col">
                <header className="bg-card flex items-center gap-3 border-b px-4 py-3">
                    <Link
                        href="/mentors/for-you"
                        aria-label="Back to Mentors for you"
                        className="bg-muted grid size-11 shrink-0 place-items-center rounded-full"
                    >
                        <ChevronLeft className="size-5" aria-hidden="true" />
                    </Link>
                    <span className="grid size-10 shrink-0 place-items-center rounded-full bg-[#E3E7F7] font-bold text-[#3446A0]" aria-hidden="true">
                        {initials}
                    </span>
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate font-semibold">{mentor.name}</h1>
                        <p className="text-muted-foreground truncate text-xs">{mentor.headline ?? 'Vetted mentor'}</p>
                    </div>
                    {mentor.id && (
                        <Link href={`/mentors/${mentor.id}`} className="text-primary text-sm font-medium underline underline-offset-2">
                            Profile
                        </Link>
                    )}
                </header>
                <div className="bg-card border-b px-4 py-3">
                    <StageBar stages={stages} current={stage} />
                </div>

                <div className="flex flex-1 flex-col gap-4 p-4">
                    <Thread entries={entries} />
                    {request.daysLeft !== null && (
                        <p className="bg-card mt-auto flex items-start gap-2 rounded-xl border p-3 text-sm">
                            <Clock className="text-primary mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            {request.canAnswer
                                ? `Answer within ${request.daysLeft} ${request.daysLeft === 1 ? 'day' : 'days'}. If not, the application closes and your place is freed.`
                                : `${mentor.name} has ${request.daysLeft} ${request.daysLeft === 1 ? 'day' : 'days'} to decide. You are told the moment they do.`}
                        </p>
                    )}
                    {request.canWithdraw && (
                        <button
                            type="button"
                            onClick={() =>
                                router.post(
                                    route('mentorship.requests.withdraw', request.id),
                                    {},
                                    { onSuccess: () => router.visit('/mentors/for-you') },
                                )
                            }
                            className="text-muted-foreground self-center text-sm underline underline-offset-2"
                        >
                            Withdraw this application
                        </button>
                    )}
                </div>

                {request.canAnswer && (
                    <form onSubmit={send} className="bg-card sticky bottom-16 flex flex-col gap-2 border-t p-3 md:bottom-0">
                        <label htmlFor="answer" className="text-sm font-medium">
                            Your answer to {mentor.name}
                        </label>
                        <div className="flex items-end gap-2">
                            <textarea
                                id="answer"
                                rows={3}
                                maxLength={2000}
                                value={form.data.answer}
                                onChange={(e) => form.setData('answer', e.target.value)}
                                className="bg-background min-w-0 flex-1 rounded-xl border p-2.5 text-base md:text-sm"
                                placeholder="Be specific: numbers, places, what you tried"
                            />
                            <Button type="submit" className="min-h-12 px-5" disabled={form.processing || !form.data.answer.trim()}>
                                Send
                            </Button>
                        </div>
                        <InputError message={form.errors.answer} />
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
