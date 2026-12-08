import { router } from 'expo-router';
import { Switch, View } from 'react-native';

import { Badge, Body, Button, Card, ErrorNote, Heading, OfflineNote, Screen, Title } from '../../components/ui';
import type { DataSaverChoice } from '../../lib/dataSaver';
import { openOnWebsite } from '../../lib/device';
import { useSession } from '../../lib/session';
import { useCached } from '../../lib/useCached';

interface Notification {
    id: number;
    title: string;
    body: string | null;
    path: string | null;
    label: string | null;
    urgent: boolean;
    read: boolean;
    at: string;
}

/** S16.4 Notifications (open on the website where they point there), data saver and sign out. */
export default function Inbox() {
    const session = useSession();
    const { data, offline, savedAt, error, loading, reload } = useCached<{ notifications: Notification[]; unread: number }>('/notifications');

    async function open(n: Notification) {
        await session.api.post('/notifications/read', { ids: [n.id] }).catch(() => undefined);
        if (n.path) await openOnWebsite(session.api, n.path);
        await reload();
        await session.refresh();
    }

    const choices: { value: DataSaverChoice; label: string }[] = [
        { value: 'auto', label: 'On mobile data' },
        { value: 'on', label: 'Always' },
        { value: 'off', label: 'Off' },
    ];

    return (
        <Screen refreshing={loading} onRefresh={reload}>
            <Title>Inbox</Title>
            <OfflineNote offline={offline} savedAt={savedAt} />
            <ErrorNote message={error?.message} />
            {data?.unread ? (
                <Button
                    title="Mark all as read"
                    variant="outline"
                    onPress={() => void session.api.post('/notifications/read', {}).then(() => Promise.all([reload(), session.refresh()]))}
                />
            ) : null}
            {data?.notifications.map((n) => (
                <Card key={n.id} onPress={() => void open(n)} label={`${n.read ? '' : 'Unread: '}${n.title}`}>
                    <View style={{ flexDirection: 'row', gap: 6 }}>
                        {!n.read && <Badge>New</Badge>}
                        {n.urgent && <Badge tone="warning">Urgent</Badge>}
                    </View>
                    <Body style={{ fontWeight: n.read ? '400' : '600' }}>{n.title}</Body>
                    {n.body ? <Body muted>{n.body}</Body> : null}
                </Card>
            ))}
            <Heading>Data saver</Heading>
            <Body muted>No pictures or video until you tap them. {session.saving ? 'On now.' : 'Off now.'}</Body>
            {choices.map((c) => (
                <View key={c.value} style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', minHeight: 44 }}>
                    <Body>{c.label}</Body>
                    <Switch
                        accessibilityLabel={`Data saver: ${c.label}`}
                        value={session.dataSaver === c.value}
                        onValueChange={(on) => {
                            if (on) void session.setDataSaver(c.value);
                        }}
                    />
                </View>
            ))}
            <Heading>Account</Heading>
            <Button title="Notification settings and account" variant="outline" onPress={() => router.push('/settings')} />
            <Body muted>Signed in as {session.me?.email}</Body>
            <Button title="Open the website" variant="outline" onPress={() => void openOnWebsite(session.api, '/dashboard')} />
            <Button title="Sign out" variant="danger" onPress={() => void session.signOut()} />
        </Screen>
    );
}
