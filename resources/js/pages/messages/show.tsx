import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Ban, Flag, Paperclip, Send, ShieldCheck, Trash2 } from 'lucide-react';
import { FormEventHandler, useEffect, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

import { label } from '@/lib/labels';
import { type ConversationSummary } from './index';

interface Msg {
    id: number;
    mine: boolean;
    author: string;
    body: string | null;
    deleted: boolean;
    flagged: boolean;
    time: string;
    attachments: { name: string; url: string }[];
}
interface Props {
    conversation: ConversationSummary;
    messages: Msg[];
    canDelete: boolean;
    blocked: number[];
    reasons: string[];
}

const pretty = (s: string) => label(s);

export default function Conversation({ conversation, messages, canDelete, blocked, reasons }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const form = useForm<{ body: string; attachment: File | null }>({ body: '', attachment: null });
    const [reporting, setReporting] = useState<number | null>(null);
    const end = useRef<HTMLDivElement>(null);
    const opts = { preserveScroll: true };
    useEffect(() => end.current?.scrollIntoView(), [messages.length]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('platform.messages.send', conversation.id), { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
    };
    const direct = conversation.type === 'direct' ? conversation.people[0] : null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Messages', href: '/messages' },
                { title: conversation.title, href: `/messages/${conversation.id}` },
            ]}
        >
            <Head title={conversation.title} />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-3 p-4 md:p-6">
                <div className="flex items-center justify-between gap-2">
                    <h1 className="truncate text-lg font-semibold">{conversation.title}</h1>
                    {direct && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                router.post(route('platform.people.block', direct.id), blocked.includes(direct.id) ? { unblock: true } : {}, opts)
                            }
                        >
                            <Ban className="size-4" /> {blocked.includes(direct.id) ? 'Unblock' : 'Block'}
                        </Button>
                    )}
                </div>
                {conversation.involvesMinor && (
                    <p className="bg-primary/5 flex gap-2 rounded-lg p-3 text-xs">
                        <ShieldCheck className="text-primary size-4 shrink-0" aria-hidden />
                        This conversation includes a learner under 18. It is kept for safety, cannot be deleted, and sharing phone numbers or social
                        media is not allowed.
                    </p>
                )}
                {flash?.status === 'message-flagged' && (
                    <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        Please keep contact details off the platform with under-18s. Your message was sent and flagged for our safety team.
                    </p>
                )}
                {flash?.status === 'reported' && (
                    <p className="text-sm text-green-700 dark:text-green-300">Thank you. Our safety team will look at this within 24 hours.</p>
                )}
                <InputError message={errors.message} />
                <ol className="flex-1 space-y-3" aria-label="Messages">
                    {messages.map((m) => (
                        <li key={m.id} className={cn('flex flex-col', m.mine ? 'items-end' : 'items-start')}>
                            <div
                                className={cn(
                                    'max-w-[85%] rounded-2xl px-4 py-2 text-sm',
                                    m.mine ? 'bg-primary text-primary-foreground' : 'bg-muted',
                                    m.flagged && 'ring-2 ring-amber-400',
                                )}
                            >
                                {!m.mine && conversation.type === 'group' && <p className="mb-0.5 text-xs font-semibold">{m.author}</p>}
                                {m.deleted ? <p className="italic opacity-70">Message deleted</p> : <p className="whitespace-pre-line">{m.body}</p>}
                                {m.attachments.map((a) => (
                                    <a key={a.url} href={a.url} className="mt-1 flex items-center gap-1 text-xs underline">
                                        <Paperclip className="size-3" aria-hidden /> {a.name}
                                    </a>
                                ))}
                            </div>
                            <div className="text-muted-foreground mt-0.5 flex items-center gap-1 text-[11px]">
                                {m.time}
                                {!m.deleted && m.mine && canDelete && (
                                    <button
                                        type="button"
                                        aria-label="Delete message"
                                        className="inline-flex size-8 items-center justify-center"
                                        onClick={() => router.delete(route('platform.messages.destroy', m.id), opts)}
                                    >
                                        <Trash2 className="size-3.5" />
                                    </button>
                                )}
                                {!m.mine && !m.deleted && (
                                    <button
                                        type="button"
                                        aria-label="Report message"
                                        className="inline-flex size-8 items-center justify-center"
                                        onClick={() => setReporting(reporting === m.id ? null : m.id)}
                                    >
                                        <Flag className="size-3.5" />
                                    </button>
                                )}
                            </div>
                            {reporting === m.id && (
                                <div className="mt-1 flex flex-wrap gap-1" role="group" aria-label="Why are you reporting this?">
                                    {reasons.map((r) => (
                                        <Button
                                            key={r}
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    route('platform.messages.report', m.id),
                                                    { reason: r },
                                                    { ...opts, onSuccess: () => setReporting(null) },
                                                )
                                            }
                                        >
                                            {pretty(r)}
                                        </Button>
                                    ))}
                                </div>
                            )}
                        </li>
                    ))}
                </ol>
                <div ref={end} />
                <form onSubmit={submit} className="bg-background sticky bottom-20 flex items-end gap-2 rounded-xl border p-2 md:bottom-2">
                    <label
                        className="hover:bg-muted inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-md"
                        aria-label="Attach a file"
                    >
                        <Paperclip className="size-5" />
                        <input type="file" className="sr-only" onChange={(e) => form.setData('attachment', e.target.files?.[0] ?? null)} />
                    </label>
                    <div className="min-w-0 flex-1">
                        {form.data.attachment && <p className="text-muted-foreground truncate px-1 text-xs">Attached: {form.data.attachment.name}</p>}
                        <Textarea
                            rows={1}
                            aria-label="Write a message"
                            placeholder="Write a message"
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                            className="min-h-11 resize-none"
                        />
                    </div>
                    <Button type="submit" size="icon" aria-label="Send" disabled={form.processing || (!form.data.body && !form.data.attachment)}>
                        <Send className="size-5" />
                    </Button>
                </form>
                <InputError message={form.errors.body ?? form.errors.attachment} />
            </div>
        </AppLayout>
    );
}
