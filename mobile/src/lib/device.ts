import AsyncStorage from '@react-native-async-storage/async-storage';
import * as LocalAuthentication from 'expo-local-authentication';
import * as SecureStore from 'expo-secure-store';
import * as WebBrowser from 'expo-web-browser';
import { Alert } from 'react-native';

import type { Api } from './api';
import type { KeyValueStore } from './storage';

/** The phone's own pieces: the token in secure storage, the offline store, fingerprint or face, and the browser. */

const TOKEN = 'grassroots.token';

export const tokenStore = {
    get: () => SecureStore.getItemAsync(TOKEN),
    set: (token: string) => SecureStore.setItemAsync(TOKEN, token, { keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY }),
    clear: () => SecureStore.deleteItemAsync(TOKEN),
};

export const offlineStore: KeyValueStore = AsyncStorage;

/**
 * Confirms a money decision with fingerprint, face or the phone's passcode. A phone with no lock at
 * all gets a plain confirmation, so nobody is shut out; the server records that it was confirmed.
 */
export async function confirmWithDevice(reason: string): Promise<boolean> {
    const hasLock = (await LocalAuthentication.hasHardwareAsync()) && (await LocalAuthentication.isEnrolledAsync());
    if (hasLock) {
        const result = await LocalAuthentication.authenticateAsync({ promptMessage: reason, cancelLabel: 'Cancel', disableDeviceFallback: false });
        return result.success;
    }
    return new Promise((resolve) =>
        Alert.alert('Confirm', reason, [
            { text: 'Cancel', style: 'cancel', onPress: () => resolve(false) },
            { text: 'Confirm', onPress: () => resolve(true) },
        ]),
    );
}

/** Opens a website page signed in, through a one-time link (signing, FICA, payments, documents). */
export async function openOnWebsite(api: Api, path: string): Promise<void> {
    const { url } = await api.post<{ url: string }>('/handoff', { path });
    await WebBrowser.openBrowserAsync(url);
}
