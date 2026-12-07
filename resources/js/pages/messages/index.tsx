import { Head, Link, useForm } from '@inertiajs/react';
import { MessageSquare, ShieldCheck } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

export interface ConversationSummary {
    id: number;
    type: 'direct' | 'group';
    title: string;
    people: { id: number; name: string }[];
    involvesMinor: boolean;
    lastMessage: string | null;
    lastAt: string | null;
    unread: number;
}

interface Props {
    conversations: ConversationSummary[];
    contacts: { id: number; name: string }[];
    presetTo: number | null;
}

export default function Messages({ conversations, contacts, presetTo }: Props) {
    const [composing, setComposing] = useState(presetTo !== null);
    const form = useForm<{ participant_ids: number[]; title: string; body: string }>({
        participant_ids: presetTo ? [presetTo] : [],
        title: '',
        body: '',
    });
    const errors = form.errors as Record<string, string>;
    const toggle = (id: number) =>
        form.setData(
            'participant_ids',
            form.data.participant_ids.includes(id) ? form.data.participant_ids.filter((x) => x !== id) : [...form.data.participant_ids, id],
        );
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('platform.messages.store'));
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Messages', href: '/messages' }]}>
            <Head title="Messages" />
            <div className="mx-auto w-full max-w-3xl space-y-5 p-4 md:p-6">
                <PageHeader
                    title="Messages"
                    description="Keep every conversation on the platform. It keeps everyone safe."
                    actions={<Button onClick={() => setComposing(!composing)}>{composing ? 'Cancel' : 'New message'}</Button>}
                />
                {composing && (
                    <form onSubmit={submit} className="bg-card space-y-4 rounded-xl border p-4">
                        <fieldset>
                            <legend className="mb-2 text-sm font-medium">To (people you work with)</legend>
                            {contacts.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Join a team or start working with a mentor to message them here.</p>
                            ) : (
                                <ul className="grid gap-1 sm:grid-cols-2">
                                    {contacts.map((c) => (
                                        <li key={c.id}>
                                            <label className="flex min-h-11 items-center gap-3 text-sm">
                                                <Checkbox
                                                    checked={form.data.participant_ids.includes(c.id)}
                                                    onCheckedChange={() => toggle(c.id)}
                                                    aria-label={c.name}
                                                />
                                                {c.name}
                                            </label>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <InputError message={errors.participant_ids} />
                        </fieldset>
                        {form.data.participant_ids.length > 1 && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="title">Group name (optional)</Label>
                                <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                            </div>
                        )}
                        <div className="grid gap-1.5">
                            <Label htmlFor="body">Message</Label>
                            <Textarea id="body" rows={3} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                            <InputError message={errors.body} />
                        </div>
                        <Button type="submit" disabled={form.processing || form.data.participant_ids.length === 0 || !form.data.body}>
                            Send
                        </Button>
                    </form>
                )}
                {conversations.length === 0 ? (
                    <EmptyState
                        icon={MessageSquare}
                        title="No conversations yet"
                        description="Messages with your team and mentor will appear here."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {conversations.map((c) => (
                            <li key={c.id}>
                                <Link href={route('platform.messages.show', c.id)} className="hover:bg-muted flex items-center gap-3 p-4">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-2">
                                            <p className={c.unread > 0 ? 'truncate font-semibold' : 'truncate font-medium'}>{c.title}</p>
                                            {c.involvesMinor && (
                                                <ShieldCheck className="text-primary size-4 shrink-0" aria-label="Protected conversation" />
                                            )}
                                        </div>
                                        {c.lastMessage && <p className="text-muted-foreground truncate text-sm">{c.lastMessage}</p>}
                                    </div>
                                    <div className="flex shrink-0 flex-col items-end gap-1">
                                        <span className="text-muted-foreground text-xs">{c.lastAt}</span>
                                        {c.unread > 0 && <Badge variant="success">{c.unread}</Badge>}
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
