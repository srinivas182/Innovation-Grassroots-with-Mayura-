import AsyncStorage from '@react-native-async-storage/async-storage';
import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import { AndroidImportance } from 'expo-notifications';
import { Platform } from 'react-native';

import type { Api } from './api';

/** S17.3 Push on this phone: permission, the push address, and how messages show while the app is open. */

const ASKED = 'push.asked';

Notifications.setNotificationHandler({
    handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: false, shouldSetBadge: true }),
});

export async function alreadyAsked(): Promise<boolean> {
    return (await AsyncStorage.getItem(ASKED)) !== null || (await Notifications.getPermissionsAsync()).status !== 'undetermined';
}

/** Asks for permission (after our own explanation) and tells the platform this phone's push address. */
export async function enablePush(api: Api): Promise<boolean> {
    await AsyncStorage.setItem(ASKED, '1');
    if (Platform.OS === 'android') {
        await Notifications.setNotificationChannelAsync('default', {
            name: 'Grassroots Enterprise',
            importance: AndroidImportance.HIGH,
        });
    }
    const current = await Notifications.getPermissionsAsync();
    const status = current.status === 'granted' ? current.status : (await Notifications.requestPermissionsAsync()).status;
    if (status !== 'granted') {
        await api.put('/push', { enabled: false }).catch(() => undefined);
        return false;
    }
    const projectId = Constants.expoConfig?.extra?.eas?.projectId ?? process.env.EXPO_PUBLIC_EAS_PROJECT_ID;
    const { data: token } = await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined);
    await api.put('/push', { token, enabled: true });
    return true;
}

/** Re-sends the address when the app starts (it can change after a reinstall or restore). */
export async function refreshPush(api: Api): Promise<void> {
    if ((await Notifications.getPermissionsAsync()).status !== 'granted') return;
    await enablePush(api).catch(() => undefined);
}

export async function disablePush(api: Api): Promise<void> {
    await api.put('/push', { enabled: false });
}
