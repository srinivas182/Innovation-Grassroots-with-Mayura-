import { useState, type ReactNode } from 'react';
import { Linking, Platform, TextInput, View } from 'react-native';

import { ApiError } from '../lib/api';
import { useSession } from '../lib/session';
import { Body, Button, ErrorNote, Loading, Screen, Title, styles } from './ui';

/** S16.4 Before the screens: sign in, the fingerprint lock, and "please update" for apps that are too old. */
export function Gate({ children }: { children: ReactNode }) {
    const session = useSession();
    if (!session.ready) return <Loading />;
    if (session.updateRequired) {
        return (
            <Screen>
                <Title>Please update the app</Title>
                <Body>
                    This version is no longer supported. Update it from the {Platform.OS === 'ios' ? 'App Store' : 'Play Store'} to keep using it.
                </Body>
            </Screen>
        );
    }
    if (!session.signedIn) return <SignIn />;
    if (session.locked) {
        return (
            <Screen>
                <Title>Grassroots Enterprise</Title>
                <Body muted>Unlock with your fingerprint, face or phone passcode.</Body>
                <Button title="Unlock" onPress={() => void session.unlock()} />
                <Button title="Sign out" variant="outline" onPress={() => void session.signOut()} />
            </Screen>
        );
    }
    return <>{children}</>;
}

function SignIn() {
    const { signIn } = useSession();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    async function submit() {
        setBusy(true);
        setError(null);
        try {
            await signIn(email.trim(), password);
        } catch (e) {
            setError(e instanceof ApiError ? (e.field('email') ?? e.message) : 'Something went wrong.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <Screen>
            <Title>Sign in</Title>
            <Body muted>Use the email and password you use on the website.</Body>
            <View style={{ gap: 10 }}>
                <TextInput
                    style={styles.input}
                    accessibilityLabel="Email"
                    placeholder="Email"
                    autoCapitalize="none"
                    autoComplete="email"
                    keyboardType="email-address"
                    value={email}
                    onChangeText={setEmail}
                />
                <TextInput
                    style={styles.input}
                    accessibilityLabel="Password"
                    placeholder="Password"
                    secureTextEntry
                    autoComplete="password"
                    value={password}
                    onChangeText={setPassword}
                />
                <ErrorNote message={error} />
                <Button title={busy ? 'Signing in…' : 'Sign in'} onPress={() => void submit()} disabled={busy || email === '' || password === ''} />
                <Button
                    title="New here? Join on the website"
                    variant="outline"
                    onPress={() => void Linking.openURL(`${process.env.EXPO_PUBLIC_API_URL ?? ''}/register`)}
                />
            </View>
        </Screen>
    );
}
