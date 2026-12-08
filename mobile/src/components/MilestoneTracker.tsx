import { View } from 'react-native';

import type { PlanView } from '../lib/types';
import { Badge, Body, Card, rand } from './ui';

const tone = (status: string) =>
    status === 'released' ? 'success' : ['rejected', 'voting', 'refunded'].includes(status) ? 'warning' : status === 'pending' ? 'neutral' : 'info';

/** S16.4 The milestone tracker, as on the website: each stage, its share, its state and what it released. */
export function MilestoneTracker({ plan, amount, parts }: { plan: PlanView; amount?: number; parts?: Record<string, number> }) {
    return (
        <View style={{ gap: 8 }}>
            {plan.milestones.map((m) => (
                <Card key={m.id}>
                    <Body style={{ fontWeight: '600' }}>
                        {m.position}. {m.title}
                    </Body>
                    <Body muted>
                        {m.percent}%{amount ? ` · ${rand((amount * m.percent) / 100)}` : ''}
                        {m.dueOn ? ` · by ${m.dueOn}` : ''}
                    </Body>
                    <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap' }}>
                        <Badge tone={tone(m.status)}>{m.statusLabel}</Badge>
                        {m.atRisk ? <Badge tone="warning">At risk: monthly update late</Badge> : null}
                    </View>
                    {m.decideBy ? <Body muted>Our team decides by {m.decideBy}</Body> : null}
                    {parts?.[String(m.id)] !== undefined ? <Body>{rand(parts[String(m.id)])} of your money released</Body> : null}
                </Card>
            ))}
        </View>
    );
}
