import { router } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';

import { Body, Button, Card, ErrorNote, Heading, OfflineNote, Screen, Title } from '../../components/ui';
import { useCached } from '../../lib/useCached';

interface Session {
    id: number;
    team: string;
    startsAt: string;
    minutes: number;
    joinUrl: string;
    agenda: string | null;
}

/** S16.4 Mentor home: upcoming sessions with one-tap join, teams' goals, and milestones to recommend. */
export default function Mentor() {
    const sessions = useCached<{ sessions: Session[] }>('/mentor/sessions');
    const teams = useCached<{ teams: { team: string; slug: string; goals: { green: number; amber: number; red: number } }[] }>('/mentor/teams');
    const milestones = useCached<{ milestones: { id: number; venture: string; position: number; title: string; decideBy: string }[] }>(
        '/mentor/milestones',
    );

    return (
        <Screen
            refreshing={sessions.loading}
            onRefresh={() => {
                void sessions.reload();
                void teams.reload();
                void milestones.reload();
            }}
        >
            <Title>Mentoring</Title>
            <OfflineNote offline={sessions.offline} savedAt={sessions.savedAt} />
            <ErrorNote message={sessions.error?.message} />
            {(milestones.data?.milestones.length ?? 0) > 0 && <Heading>Waiting for your recommendation</Heading>}
            {milestones.data?.milestones.map((m) => (
                <Card key={m.id} onPress={() => router.push(`/review/${m.id}`)} label={`Recommend milestone ${m.position} of ${m.venture}`}>
                    <Body style={{ fontWeight: '600' }}>
                        {m.venture}: milestone {m.position}
                    </Body>
                    <Body muted>
                        {m.title} · our team decides by {m.decideBy}
                    </Body>
                </Card>
            ))}
            <Heading>Upcoming sessions</Heading>
            {sessions.data?.sessions.length === 0 && <Body muted>No sessions booked.</Body>}
            {sessions.data?.sessions.map((s) => (
                <Card key={s.id}>
                    <Body style={{ fontWeight: '600' }}>{s.team}</Body>
                    <Body muted>
                        {new Date(s.startsAt).toLocaleString()} · {s.minutes} min
                    </Body>
                    {s.agenda ? <Body>{s.agenda}</Body> : null}
                    <Button title="Join" onPress={() => void WebBrowser.openBrowserAsync(s.joinUrl)} label={`Join the session with ${s.team}`} />
                </Card>
            ))}
            <Heading>Your teams</Heading>
            {teams.data?.teams.map((t) => (
                <Card key={t.slug}>
                    <Body style={{ fontWeight: '600' }}>{t.team}</Body>
                    <Body muted>
                        Goals: {t.goals.green} on track, {t.goals.amber} at risk, {t.goals.red} behind
                    </Body>
                </Card>
            ))}
        </Screen>
    );
}
