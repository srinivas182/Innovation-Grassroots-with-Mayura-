import { router } from 'expo-router';
import { useState } from 'react';

import { Body, Button, Screen, Title } from '../components/ui';
import { enablePush } from '../lib/push';
import { useSession } from '../lib/session';

/** S17.3 A plain explanation before the phone asks for notification permission. */
export default function PushIntro() {
    const { api } = useSession();
    const [busy, setBusy] = useState(false);

    async function allow() {
        setBusy(true);
        await enablePush(api).catch(() => false);
        router.back();
    }

    return (
        <Screen>
            <Title>Stay on top of what needs you</Title>
            <Body>
                We send a notification when something needs you: a vote on your investment, a milestone decision, money due in escrow, a session about
                to start, or a late update.
            </Body>
            <Body muted>
                You choose what else comes through in Settings. Nights are quiet from 21:00 to 07:00, except urgent alerts about your money.
            </Body>
            <Button title="Allow notifications" onPress={() => void allow()} disabled={busy} />
            <Button title="Not now" variant="outline" onPress={() => router.back()} />
        </Screen>
    );
}
