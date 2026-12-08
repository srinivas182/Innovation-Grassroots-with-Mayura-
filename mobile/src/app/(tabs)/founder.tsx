import { View } from 'react-native';

import { MilestoneTracker } from '../../components/MilestoneTracker';
import { Badge, Body, Button, Card, ErrorNote, Heading, OfflineNote, Screen, Title } from '../../components/ui';
import { openOnWebsite } from '../../lib/device';
import { useSession } from '../../lib/session';
import type { PlanView } from '../../lib/types';
import { useCached } from '../../lib/useCached';

interface Goal {
    id: number;
    team: string;
    title: string;
    current: string;
    target: string;
    dueOn: string | null;
    progress: number;
    light: 'green' | 'amber' | 'red';
}

interface VentureRow {
    slug: string;
    name: string;
    update: { month: string; dueOn: string; status: 'sent' | 'due' | 'late'; streak: number; path: string } | null;
    milestones: PlanView | null;
}

const lightTone = { green: 'success', amber: 'warning', red: 'warning' } as const;

/** S16.4 Founder home: team goals with their traffic light, monthly updates and the milestone tracker. */
export default function Founder() {
    const { api } = useSession();
    const goals = useCached<{ goals: Goal[] }>('/founder/goals');
    const ventures = useCached<{ ventures: VentureRow[] }>('/founder/ventures');

    return (
        <Screen
            refreshing={goals.loading || ventures.loading}
            onRefresh={() => {
                void goals.reload();
                void ventures.reload();
            }}
        >
            <Title>Your ventures</Title>
            <OfflineNote offline={ventures.offline} savedAt={ventures.savedAt} />
            <ErrorNote message={ventures.error?.message ?? goals.error?.message} />
            {ventures.data?.ventures.map((v) => (
                <View key={v.slug} style={{ gap: 8 }}>
                    <Heading>{v.name}</Heading>
                    {v.update && (
                        <Card>
                            <Body>
                                {v.update.month} update:{' '}
                                {v.update.status === 'sent' ? 'sent' : v.update.status === 'late' ? 'late' : `due by ${v.update.dueOn}`}
                            </Body>
                            <Body muted>{v.update.streak} month(s) on time in a row</Body>
                            {v.update.status !== 'sent' && <Button title="Send the update" onPress={() => void openOnWebsite(api, v.update!.path)} />}
                        </Card>
                    )}
                    {v.milestones && (
                        <>
                            <Body muted>Milestones</Body>
                            <MilestoneTracker plan={v.milestones} />
                            <Button
                                title="Send evidence"
                                variant="outline"
                                onPress={() => void openOnWebsite(api, `/ventures/${v.slug}/milestones`)}
                            />
                        </>
                    )}
                </View>
            ))}
            <Heading>Team goals</Heading>
            {goals.data?.goals.length === 0 && <Body muted>No goals yet. Set them with your mentor.</Body>}
            {goals.data?.goals.map((g) => (
                <Card key={g.id}>
                    <Body style={{ fontWeight: '600' }}>{g.title}</Body>
                    <Body muted>
                        {g.current} of {g.target}
                        {g.dueOn ? ` · by ${g.dueOn}` : ''} · {g.team}
                    </Body>
                    <Badge tone={lightTone[g.light]}>{g.progress}%</Badge>
                </Card>
            ))}
        </Screen>
    );
}
