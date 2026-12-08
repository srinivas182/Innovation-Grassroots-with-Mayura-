import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { Gate } from '../components/Gate';
import { SessionProvider } from '../lib/session';

/** S16.4 The app shell: session, then the sign-in and lock gate, then the screens. */
export default function RootLayout() {
    return (
        <SafeAreaProvider>
            <SessionProvider>
                <StatusBar style="dark" />
                <Gate>
                    <Stack screenOptions={{ headerBackButtonDisplayMode: 'minimal' }}>
                        <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
                        <Stack.Screen name="course/[slug]" options={{ title: 'Course' }} />
                        <Stack.Screen name="pitch/[slug]" options={{ title: 'Pitch' }} />
                        <Stack.Screen name="payment/[reference]" options={{ title: 'Escrow payment' }} />
                        <Stack.Screen name="review/[id]" options={{ title: 'Recommend' }} />
                        <Stack.Screen name="investor-check" options={{ title: 'Before you invest' }} />
                    </Stack>
                </Gate>
            </SessionProvider>
        </SafeAreaProvider>
    );
}
