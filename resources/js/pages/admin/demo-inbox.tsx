import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Message {
    to: string;
    channel: string;
    body: string;
}

/** Staging demos only: the WhatsApp and SMS messages the test driver would have sent, newest first. */
export default function DemoInbox({ messages }: { messages: Message[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Demo inbox', href: '/admin/demo-inbox' }]}>
            <Head title="Demo inbox" />
            <div className="space-y-4 p-4 text-sm md:p-6">
                <PageHeader
                    title="Demo inbox"
                    description="This server uses test messaging, so nothing reaches a phone. One-time codes for the demo people appear here. This page does not exist on the live site."
                />
                <Button variant="outline" size="sm" onClick={() => router.reload({ only: ['messages'] })}>
                    Refresh
                </Button>
                {messages.length === 0 ? (
                    <p className="text-muted-foreground">No messages yet. Ask for a sign-in or signing code, then refresh.</p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {messages.map((m, i) => (
                            <li key={i} className="space-y-1 p-3">
                                <div className="flex items-center gap-2">
                                    <Badge variant="secondary">{m.channel}</Badge>
                                    <span className="font-medium">{m.to}</span>
                                </div>
                                <p className="break-words whitespace-pre-wrap">{m.body}</p>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
