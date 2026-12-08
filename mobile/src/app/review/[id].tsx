import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, TextInput, View } from 'react-native';

import { Body, Button, Card, ErrorNote, Heading, Screen, Title, colors, styles } from '../../components/ui';
import { ApiError } from '../../lib/api';
import { openOnWebsite } from '../../lib/device';
import { useSession } from '../../lib/session';
import { useCached } from '../../lib/useCached';

interface Waiting {
    id: number;
    venture: string;
    position: number;
    title: string;
    evidenceRequired: string;
    evidence: string | null;
    summary: {
        updates: { count: number; onTime: number; revenue: number | null; customers: number | null };
        hires: number;
        pilots: { title: string }[];
    } | null;
    decideBy: string;
    path: string;
}

/** S16.4 The mentor reads the evidence and recommends; our team still decides. */
export default function Review() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const session = useSession();
    const { data } = useCached<{ milestones: Waiting[] }>('/mentor/milestones');
    const m = data?.milestones.find((x) => String(x.id) === id);
    const [recommends, setRecommends] = useState<boolean | null>(null);
    const [note, setNote] = useState('');
    const [error, setError] = useState<string | null>(null);

    if (!m)
        return (
            <Screen>
                <Body muted>This milestone is no longer waiting for you.</Body>
            </Screen>
        );

    async function send() {
        try {
            await session.api.post(`/mentor/milestones/${m!.id}/recommend`, { recommends, note });
            router.back();
        } catch (e) {
            setError(e instanceof ApiError ? (e.field('note') ?? e.message) : 'Something went wrong.');
        }
    }

    return (
        <Screen>
            <Title>
                {m.venture}: milestone {m.position}
            </Title>
            <Body>{m.title}</Body>
            <Body muted>Evidence needed: {m.evidenceRequired}</Body>
            <Card>
                <Heading>What the founders sent</Heading>
                <Body>{m.evidence}</Body>
                {m.summary && (
                    <Body muted>
                        {m.summary.updates.count} monthly update(s), {m.summary.updates.onTime} on time
                        {m.summary.updates.customers !== null ? `; ${m.summary.updates.customers} customers` : ''}; {m.summary.hires} confirmed
                        hire(s); {m.summary.pilots.length} completed pilot(s).
                    </Body>
                )}
                <Button title="Open the evidence file on the website" variant="outline" onPress={() => void openOnWebsite(session.api, m.path)} />
            </Card>
            <Heading>Your recommendation</Heading>
            <View style={{ gap: 8 }}>
                {[true, false].map((r) => (
                    <Pressable
                        key={String(r)}
                        onPress={() => setRecommends(r)}
                        accessibilityRole="radio"
                        accessibilityState={{ checked: recommends === r }}
                        style={{
                            minHeight: 44,
                            justifyContent: 'center',
                            borderWidth: 1,
                            borderRadius: 10,
                            paddingHorizontal: 12,
                            borderColor: recommends === r ? colors.brand : colors.border,
                        }}
                    >
                        <Body>{r ? 'Release it' : 'Do not release yet'}</Body>
                    </Pressable>
                ))}
                <TextInput
                    style={[styles.input, { minHeight: 88 }]}
                    multiline
                    accessibilityLabel="Why"
                    placeholder="Why"
                    value={note}
                    onChangeText={setNote}
                />
                <ErrorNote message={error} />
                <Button title="Send recommendation" onPress={() => void send()} disabled={recommends === null || note.trim() === ''} />
                <Body muted>Our team decides by {m.decideBy}.</Body>
            </View>
        </Screen>
    );
}
