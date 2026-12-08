import { Tabs } from 'expo-router/js-tabs';

import { colors } from '../../components/ui';
import { TABS, visibleTabs } from '../../lib/homes';
import { useSession } from '../../lib/session';

/** S16.4 One tab per home the person has; everyone learns and has an inbox. */
export default function TabsLayout() {
    const { me } = useSession();
    const visible = new Set(visibleTabs(me?.homes ?? ['learner']).map((t) => t.name));

    return (
        <Tabs screenOptions={{ tabBarActiveTintColor: colors.brand, tabBarLabelStyle: { fontSize: 13 } }}>
            {TABS.map((t) => (
                <Tabs.Screen
                    key={t.name}
                    name={t.name}
                    options={{
                        title: t.title,
                        href: visible.has(t.name) ? undefined : null,
                        tabBarBadge: t.name === 'inbox' && me && me.unread > 0 ? me.unread : undefined,
                        tabBarAccessibilityLabel: t.name === 'inbox' && me ? `Inbox, ${me.unread} unread` : t.title,
                    }}
                />
            ))}
        </Tabs>
    );
}
