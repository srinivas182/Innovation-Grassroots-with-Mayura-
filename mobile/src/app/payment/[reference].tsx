import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { MilestoneTracker } from '../../components/MilestoneTracker';
import { Badge, Body, Button, Card, ErrorNote, Heading, Loading, OfflineNote, Screen, Title, rand } from '../../components/ui';
import { ApiError } from '../../lib/api';
import { confirmWithDevice, openOnWebsite } from '../../lib/device';
import { useSession } from '../../lib/session';
import type { PlanView, Vote } from '../../lib/types';
import { useCached } from '../../lib/useCached';

interface Payment {
    reference: string;
    venture: string;
    amount: number;
    statusLabel: string;
    partner: string;
    released: number;
    plan: PlanView | null;
    parts: Record<string, number>;
    vote: Vote | null;
    payPath: string | null;
}

/** S16.4 An escrow payment: the milestone tracker and, when a milestone is missed, the vote (confirmed with fingerprint or face). */
export default function PaymentScreen() {
    const { reference } = useLocalSearchParams<{ reference: string }>();
    const session = useSession();
    const { data: p, offline, savedAt, error, loading, reload } = useCached<Payment>(`/investing/escrow/${reference}`);
    const [message, setMessage] = useState<string | null>(null);

    async function vote(choice: 'extend' | 'refund') {
        const ok = await confirmWithDevice(choice === 'extend' ? 'Confirm your vote to extend by 60 days' : 'Confirm your vote to refund the rest');
        if (!ok || !p?.vote) return;
        try {
            await session.api.post(`/investing/milestones/${p.vote.milestoneId}/vote`, { choice, confirmed: true });
            setMessage(`You voted to ${choice}. You can change it until voting closes.`);
            await reload();
        } catch (e) {
            setMessage(
                e instanceof ApiError
                    ? e.offline
                        ? 'No connection: your vote was not sent. Try again when you are online.'
                        : e.message
                    : 'Something went wrong.',
            );
        }
    }

    if (loading && !p) return <Loading />;
    if (!p)
        return (
            <Screen>
                <ErrorNote message={error?.message} />
            </Screen>
        );

    return (
        <Screen refreshing={loading} onRefresh={reload}>
            <Title>{p.venture}</Title>
            <OfflineNote offline={offline} savedAt={savedAt} />
            <Card>
                <Body style={{ fontWeight: '600' }}>{rand(p.amount)}</Body>
                <Badge>{p.statusLabel}</Badge>
                <Body muted>
                    Held by {p.partner} · reference {p.reference}
                </Body>
                {p.plan ? <Body>{rand(p.released)} released so far</Body> : null}
                {p.payPath ? <Button title={`Pay with ${p.partner}`} onPress={() => void openOnWebsite(session.api, p.payPath!)} /> : null}
            </Card>
            {p.vote && (
                <Card>
                    <Badge tone="warning">Vote open until {p.vote.closesOn}</Badge>
                    <Heading>
                        Milestone {p.vote.position} was missed: {p.vote.title}
                    </Heading>
                    <Body>
                        Extend the target date by 60 days, or refund the money still in escrow. Votes count by money in escrow. If nobody votes or it
                        is a tie, it is {p.vote.ballot === 1 ? 'extended (first time)' : 'refunded (second time)'}.
                    </Body>
                    {p.vote.choice ? <Body>You voted to {p.vote.choice}.</Body> : null}
                    <Button
                        title="Extend by 60 days"
                        variant={p.vote.choice === 'extend' ? 'primary' : 'outline'}
                        onPress={() => void vote('extend')}
                    />
                    <Button
                        title="Refund the rest"
                        variant={p.vote.choice === 'refund' ? 'primary' : 'outline'}
                        onPress={() => void vote('refund')}
                    />
                    {message ? <Body>{message}</Body> : null}
                </Card>
            )}
            {p.plan && (
                <>
                    <Heading>Milestones</Heading>
                    <MilestoneTracker plan={p.plan} amount={p.amount} parts={p.parts} />
                </>
            )}
        </Screen>
    );
}
