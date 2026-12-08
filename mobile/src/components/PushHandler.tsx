import * as Notifications from 'expo-notifications';
import { router } from 'expo-router';
import { useEffect, useRef } from 'react';

import { openOnWebsite } from '../lib/device';
import { targetFor } from '../lib/links';
import { alreadyAsked, refreshPush } from '../lib/push';
import { useSession } from '../lib/session';

/** S17.3 Opens the right screen when a notification is tapped, and keeps this phone's push address current. */
export function PushHandler() {
    const { api, me, refresh } = useSession();
    const handled = useRef<string | null>(null);

    useEffect(() => {
        void refreshPush(api);
        // First time after sign-in: explain push before the phone asks.
        void alreadyAsked().then((asked) => {
            if (!asked) router.push('/push-intro');
        });
    }, [api]);

    useEffect(() => {
        async function open(response: Notifications.NotificationResponse | null) {
            if (!response || handled.current === response.notification.request.identifier) return;
            handled.current = response.notification.request.identifier;
            const data = response.notification.request.content.data as { path?: string; notificationId?: number };
            if (data.notificationId) await api.post('/notifications/read', { ids: [data.notificationId] }).catch(() => undefined);
            void refresh();
            let waiting: number[] = [];
            if (me?.homes.includes('mentor') && data.path?.startsWith('/milestones/')) {
                waiting = await api
                    .get<{ milestones: { id: number }[] }>('/mentor/milestones')
                    .then((r) => r.milestones.map((m) => m.id))
                    .catch(() => []);
            }
            const target = targetFor(data.path, waiting);
            if ('screen' in target) router.push(target.screen as never);
            else await openOnWebsite(api, target.web);
        }
        void Notifications.getLastNotificationResponseAsync().then(open);
        const sub = Notifications.addNotificationResponseReceivedListener((r) => void open(r));
        return () => sub.remove();
    }, [api, me, refresh]);

    return null;
}
