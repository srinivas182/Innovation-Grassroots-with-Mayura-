import { router } from 'expo-router';

import { Badge, Body, Button, Card, ErrorNote, Heading, OfflineNote, Screen, Title, rand } from '../../components/ui';
import { useCached } from '../../lib/useCached';

interface Pitch {
    slug: string;
    name: string;
    tagline: string | null;
    sector: string | null;
    stage: string;
    amount: number | null;
    dealType: string | null;
    grade: string | null;
}

interface Payment {
    reference: string;
    venture: string;
    amount: number;
    statusLabel: string;
    released: number;
    staged: boolean;
    vote: { position: number; choice: string | null } | null;
}

/** S16.4 Investor home: open votes first, escrow payments, the portfolio and the pitch feed (saved for offline reading). */
export default function Investor() {
    const feed = useCached<{ pitches: Pitch[] }>('/investing/feed');
    const payments = useCached<{ payments: Payment[] }>('/investing/escrow');
    const portfolio = useCached<{ invested: number; estimate: number; holdings: { venture: string; slug: string; amount: number }[] }>(
        '/investing/portfolio',
    );
    const notReady = feed.error?.body.reason === 'investor_not_ready';

    return (
        <Screen
            refreshing={feed.loading}
            onRefresh={() => {
                void feed.reload();
                void payments.reload();
                void portfolio.reload();
            }}
        >
            <Title>Investing</Title>
            <OfflineNote offline={feed.offline} savedAt={feed.savedAt} />
            {notReady ? (
                <Card>
                    <Body>{feed.error?.message}</Body>
                    <Button title="Before you invest" onPress={() => router.push('/investor-check')} />
                </Card>
            ) : (
                <ErrorNote message={feed.error?.message} />
            )}
            {payments.data?.payments
                .filter((p) => p.vote)
                .map((p) => (
                    <Card key={`vote-${p.reference}`} onPress={() => router.push(`/payment/${p.reference}`)} label={`Vote on ${p.venture}`}>
                        <Badge tone="warning">Your vote is needed</Badge>
                        <Body style={{ fontWeight: '600' }}>
                            {p.venture} missed milestone {p.vote!.position}
                        </Body>
                        <Body muted>{p.vote!.choice ? `You voted to ${p.vote!.choice}` : 'Extend by 60 days, or refund what is in escrow'}</Body>
                    </Card>
                ))}
            {portfolio.data && (
                <Card>
                    <Body>Invested {rand(portfolio.data.invested)}</Body>
                    <Body muted>Estimated value {rand(portfolio.data.estimate)} (latest round prices; an estimate, not a sale price)</Body>
                </Card>
            )}
            {(payments.data?.payments.length ?? 0) > 0 && <Heading>Escrow payments</Heading>}
            {payments.data?.payments.map((p) => (
                <Card key={p.reference} onPress={() => router.push(`/payment/${p.reference}`)} label={`${p.venture} payment ${p.reference}`}>
                    <Body style={{ fontWeight: '600' }}>
                        {p.venture} · {rand(p.amount)}
                    </Body>
                    <Body muted>
                        {p.statusLabel}
                        {p.staged ? ` · ${rand(p.released)} released` : ''}
                    </Body>
                </Card>
            ))}
            <Heading>Pitches</Heading>
            <Button title="Before you invest: investor check" variant="outline" onPress={() => router.push('/investor-check')} />
            {feed.data?.pitches.map((p) => (
                <Card key={p.slug} onPress={() => router.push(`/pitch/${p.slug}`)} label={`${p.name}, raising ${rand(p.amount)}`}>
                    <Body style={{ fontWeight: '600' }}>{p.name}</Body>
                    {p.tagline ? <Body muted>{p.tagline}</Body> : null}
                    <Body muted>{[p.sector, p.stage, p.dealType, p.amount ? `raising ${rand(p.amount)}` : null].filter(Boolean).join(' · ')}</Body>
                    {p.grade ? <Badge>Risk grade {p.grade}</Badge> : null}
                </Card>
            ))}
        </Screen>
    );
}
