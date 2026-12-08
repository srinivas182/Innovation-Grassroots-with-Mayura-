import NetInfo from '@react-native-community/netinfo';
import * as Device from 'expo-device';
import * as LocalAuthentication from 'expo-local-authentication';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { AppState, Platform } from 'react-native';

import { createApi, type Api } from './api';
import { API_URL, APP_VERSION } from './config';
import { choiceFromServer, dataSaverOn, type ConnectionInfo, type DataSaverChoice } from './dataSaver';
import { offlineStore, tokenStore } from './device';
import { flush, pending } from './queue';
import type { Me } from './types';

interface Session {
    api: Api;
    me: Me | null;
    signedIn: boolean;
    ready: boolean;
    locked: boolean;
    updateRequired: boolean;
    connection: ConnectionInfo;
    dataSaver: DataSaverChoice;
    saving: boolean;
    waiting: number;
    signIn(email: string, password: string): Promise<void>;
    signOut(): Promise<void>;
    unlock(): Promise<void>;
    refresh(): Promise<void>;
    setDataSaver(choice: DataSaverChoice): Promise<void>;
    sync(): Promise<void>;
}

const SessionContext = createContext<Session | null>(null);

export function useSession(): Session {
    const session = useContext(SessionContext);
    if (session === null) throw new Error('useSession outside SessionProvider');
    return session;
}

const DATA_SAVER_KEY = 'dataSaver';

/** The signed-in token for the API client (one session per app). */
const tokenRef: { current: string | null } = { current: null };
const setCurrentToken = (token: string | null) => {
    tokenRef.current = token;
};

/** S16.4 Signed-in state, the fingerprint lock, the connection, data saver and the offline queue. */
export function SessionProvider({ children }: { children: ReactNode }) {
    const [token, setToken] = useState<string | null>(null);
    const [me, setMe] = useState<Me | null>(null);
    const [ready, setReady] = useState(false);
    const [locked, setLocked] = useState(false);
    const [updateRequired, setUpdateRequired] = useState(false);
    const [connection, setConnection] = useState<ConnectionInfo>({ type: 'unknown' });
    const [localChoice, setLocalChoice] = useState<DataSaverChoice | null>(null);
    const [waiting, setWaiting] = useState(0);

    const api = useMemo(
        () =>
            createApi({
                baseUrl: API_URL,
                appVersion: APP_VERSION,
                getToken: async () => tokenRef.current,
                onSignedOut: () => {
                    setCurrentToken(null);
                    void tokenStore.clear();
                    setToken(null);
                    setMe(null);
                },
                onUpdateRequired: () => setUpdateRequired(true),
            }),
        [],
    );

    const refresh = useCallback(async () => {
        try {
            setMe(await api.get<Me>('/me'));
        } catch {
            // Offline: keep what we have.
        }
    }, [api]);

    const sync = useCallback(async () => {
        if (tokenRef.current === null) return;
        const result = await flush(api, offlineStore);
        setWaiting(result.waiting);
        if (result.sent.length > 0) await refresh();
    }, [api, refresh]);

    useEffect(() => {
        void (async () => {
            const saved = await tokenStore.get();
            const choice = (await offlineStore.getItem(DATA_SAVER_KEY)) as DataSaverChoice | null;
            setLocalChoice(choice);
            setWaiting((await pending(offlineStore)).length);
            if (saved) {
                setCurrentToken(saved);
                setToken(saved);
                // Lock behind fingerprint or face when the phone has one.
                setLocked(await LocalAuthentication.isEnrolledAsync());
                await refresh();
            }
            setReady(true);
        })();
        return NetInfo.addEventListener((state) => {
            setConnection({
                type: state.type,
                isExpensive: state.details && 'isConnectionExpensive' in state.details ? state.details.isConnectionExpensive : null,
            });
            if (state.isConnected) void sync();
        });
    }, [refresh, sync]);

    // Lock again when the app has been in the background.
    useEffect(() => {
        const sub = AppState.addEventListener('change', (next) => {
            if (next === 'background' && tokenRef.current !== null) {
                void LocalAuthentication.isEnrolledAsync().then(setLocked);
            }
        });
        return () => sub.remove();
    }, []);

    const value: Session = {
        api,
        me,
        signedIn: token !== null,
        ready,
        locked,
        updateRequired,
        connection,
        waiting,
        dataSaver: choiceFromServer(me?.lowDataMode, localChoice),
        saving: dataSaverOn(choiceFromServer(me?.lowDataMode, localChoice), connection),
        async signIn(email, password) {
            const result = await api.post<{ token: string }>('/auth/token', {
                email,
                password,
                device_name: Device.deviceName ?? Device.modelName ?? 'Phone',
                platform: Platform.OS === 'ios' ? 'ios' : 'android',
            });
            await tokenStore.set(result.token);
            setCurrentToken(result.token);
            setToken(result.token);
            setLocked(false);
            await refresh();
        },
        async signOut() {
            try {
                await api.delete('/auth/token');
            } catch {
                // Offline: the token still lapses on its own; the phone forgets it now.
            }
            await tokenStore.clear();
            setCurrentToken(null);
            setToken(null);
            setMe(null);
        },
        async unlock() {
            const result = await LocalAuthentication.authenticateAsync({ promptMessage: 'Unlock Grassroots Enterprise' });
            if (result.success) setLocked(false);
        },
        refresh,
        sync,
        async setDataSaver(choice) {
            setLocalChoice(choice);
            await offlineStore.setItem(DATA_SAVER_KEY, choice);
            if (choice !== 'auto') {
                try {
                    await api.put('/me/preferences', { low_data_mode: choice === 'on' });
                } catch {
                    // Saved on the phone; the website setting updates next time.
                }
            }
        },
    };

    return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}
