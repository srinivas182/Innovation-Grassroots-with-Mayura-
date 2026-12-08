import { useEffect, useState } from 'react';
import { TextInput } from 'react-native';

import { Body, Button, ErrorNote, Loading, Screen, Title, styles } from '../components/ui';
import { ApiError } from '../lib/api';
import { useSession } from '../lib/session';

/** S17.3 Delete my account (Apple requires it in the app): the platform's POPIA deletion request. */
export default function DeleteAccount() {
    const { api, signOut } = useSession();
    const [status, setStatus] = useState<{ requested: boolean; requestedOn: string | null } | null>(null);
    const [password, setPassword] = useState('');
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        void api
            .get<{ requested: boolean; requestedOn: string | null }>('/me/deletion')
            .then(setStatus)
            .catch(() => setStatus({ requested: false, requestedOn: null }));
    }, [api]);

    async function request() {
        setError(null);
        try {
            setStatus(await api.post<{ requested: boolean; requestedOn: string | null }>('/me/deletion', { password }));
        } catch (e) {
            setError(e instanceof ApiError ? (e.field('password') ?? e.message) : 'Something went wrong.');
        }
    }

    if (!status) return <Loading />;
    if (status.requested) {
        return (
            <Screen>
                <Title>Deletion requested</Title>
                <Body>
                    We received your request on {status.requestedOn}. Our team deletes your account and personal information within 30 days and tells
                    you by email. Records the law requires us to keep (for example signed investment documents) are kept without your details where
                    possible.
                </Body>
                <Button title="Sign out of this phone" variant="outline" onPress={() => void signOut()} />
            </Screen>
        );
    }

    return (
        <Screen>
            <Title>Delete my account</Title>
            <Body>
                This removes your profile and personal information from Grassroots Enterprise. Investments you hold stay yours: the escrow and nominee
                partners keep their own records. You cannot undo this.
            </Body>
            <TextInput
                style={styles.input}
                secureTextEntry
                accessibilityLabel="Your password"
                placeholder="Your password"
                value={password}
                onChangeText={setPassword}
            />
            <ErrorNote message={error} />
            <Button title="Delete my account" variant="danger" onPress={() => void request()} disabled={password === ''} />
        </Screen>
    );
}
