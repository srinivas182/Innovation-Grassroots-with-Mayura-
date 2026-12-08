import * as Notifications from 'expo-notifications';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Switch, View } from 'react-native';

import { Body, Button, Card, ErrorNote, Heading, Loading, Screen, Title } from '../components/ui';
import { ApiError } from '../lib/api';
import { disablePush, enablePush } from '../lib/push';
import { useSession } from '../lib/session';

interface Settings {
    categories: { value: string; label: string; channels: string[] }[];
    quietHours: boolean;
    dailyDigest: boolean;
    quiet: { from: string; until: string };
}

const CHANNELS = [
    ['push', 'App'],
    ['email', 'Email'],
    ['whatsapp', 'WhatsApp'],
    ['sms', 'SMS'],
] as const;

/** S17.3 The same notification settings as the website, push on this phone, and deleting the account. */
export default function SettingsScreen() {
    const { api } = useSession();
    const [settings, setSettings] = useState<Settings | null>(null);
    const [phonePush, setPhonePush] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        void api
            .get<Settings>('/me/notification-settings')
            .then(setSettings)
            .catch((e) => setError(e instanceof ApiError ? e.message : 'Something went wrong.'));
        void Notifications.getPermissionsAsync().then((p) => setPhonePush(p.status === 'granted'));
    }, [api]);

    async function save(next: Settings) {
        setSettings(next);
        try {
            const saved = await api.put<Settings>('/me/notification-settings', {
                channels: Object.fromEntries(next.categories.map((c) => [c.value, c.channels])),
                quiet_hours: next.quietHours,
                daily_digest: next.dailyDigest,
            });
            setSettings(saved);
            setError(null);
        } catch (e) {
            setError(e instanceof ApiError ? e.message : 'Not saved. Check your connection.');
        }
    }

    function toggle(category: string, channel: string, on: boolean) {
        if (!settings) return;
        void save({
            ...settings,
            categories: settings.categories.map((c) =>
                c.value === category ? { ...c, channels: on ? [...c.channels, channel] : c.channels.filter((x) => x !== channel) } : c,
            ),
        });
    }

    async function setPhone(on: boolean) {
        setPhonePush(on);
        try {
            if (on) setPhonePush(await enablePush(api));
            else await disablePush(api);
        } catch {
            setError('Not saved. Check your connection.');
        }
    }

    if (!settings)
        return error ? (
            <Screen>
                <ErrorNote message={error} />
            </Screen>
        ) : (
            <Loading />
        );

    return (
        <Screen>
            <Title>Settings</Title>
            <ErrorNote message={error} />
            <Card>
                <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', minHeight: 44 }}>
                    <Body>Notifications on this phone</Body>
                    <Switch accessibilityLabel="Notifications on this phone" value={phonePush} onValueChange={(v) => void setPhone(v)} />
                </View>
            </Card>
            <Heading>What reaches you, and how</Heading>
            <Body muted>In-app is always on. Safeguarding alerts always come by email.</Body>
            {settings.categories.map((c) => (
                <Card key={c.value}>
                    <Body style={{ fontWeight: '600' }}>{c.label}</Body>
                    {CHANNELS.map(([ch, label]) => {
                        const locked = c.value === 'safeguarding' && ch === 'email';
                        return (
                            <View key={ch} style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', minHeight: 44 }}>
                                <Body>{label}</Body>
                                <Switch
                                    accessibilityLabel={`${c.label} by ${label}`}
                                    value={locked || c.channels.includes(ch)}
                                    disabled={locked}
                                    onValueChange={(v) => toggle(c.value, ch, v)}
                                />
                            </View>
                        );
                    })}
                </Card>
            ))}
            <Card>
                <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', minHeight: 44 }}>
                    <Body style={{ flex: 1 }}>
                        Quiet hours {settings.quiet.from}–{settings.quiet.until}
                    </Body>
                    <Switch
                        accessibilityLabel="Quiet hours"
                        value={settings.quietHours}
                        onValueChange={(v) => void save({ ...settings, quietHours: v })}
                    />
                </View>
                <Body muted>Safeguarding alerts and urgent alerts about your money still come through.</Body>
            </Card>
            <Heading>Account</Heading>
            <Button title="Delete my account" variant="danger" onPress={() => router.push('/delete-account')} />
        </Screen>
    );
}
