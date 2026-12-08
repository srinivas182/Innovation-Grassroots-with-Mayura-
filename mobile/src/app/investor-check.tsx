import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, TextInput, View } from 'react-native';

import { Body, Button, Card, ErrorNote, Heading, Loading, Screen, Title, colors, rand, styles } from '../components/ui';
import { ApiError } from '../lib/api';
import { useSession } from '../lib/session';

interface Check {
    categories: Record<string, string>;
    reasons: Record<string, string>;
    questions: { prompt: string; options: string[] }[];
    saved: { category: string | null; reasons: string[]; netWorth: number | null; passedOn: string | null };
    warnAbove: number | null;
}

function Choice({ label, checked, onPress, role = 'radio' }: { label: string; checked: boolean; onPress: () => void; role?: 'radio' | 'checkbox' }) {
    return (
        <Pressable
            onPress={onPress}
            accessibilityRole={role}
            accessibilityState={{ checked }}
            style={{
                minHeight: 44,
                justifyContent: 'center',
                borderWidth: 1,
                borderRadius: 10,
                paddingHorizontal: 12,
                borderColor: checked ? colors.brand : colors.border,
            }}
        >
            <Body>{label}</Body>
        </Pressable>
    );
}

/** S16.4 Before you invest: category, four questions and an optional net worth, the same check as the website. */
export default function InvestorCheck() {
    const { api } = useSession();
    const [check, setCheck] = useState<Check | null>(null);
    const [category, setCategory] = useState<string | null>(null);
    const [reasons, setReasons] = useState<string[]>([]);
    const [netWorth, setNetWorth] = useState('');
    const [answers, setAnswers] = useState<(number | null)[]>([]);
    const [results, setResults] = useState<{ correct: boolean; explanation: string }[] | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        void api
            .get<Check>('/investing/check')
            .then((c) => {
                setCheck(c);
                setCategory(c.saved.category);
                setReasons(c.saved.reasons);
                setNetWorth(c.saved.netWorth === null ? '' : String(c.saved.netWorth));
                setAnswers(c.questions.map(() => null));
            })
            .catch((e) => setError(e instanceof ApiError ? e.message : 'Something went wrong.'));
    }, [api]);

    if (!check)
        return error ? (
            <Screen>
                <ErrorNote message={error} />
            </Screen>
        ) : (
            <Loading />
        );

    async function submit() {
        setError(null);
        try {
            await api.post('/investing/check', { category, reasons, net_worth: netWorth === '' ? null : Number(netWorth), answers });
            router.back();
        } catch (e) {
            if (e instanceof ApiError && Array.isArray(e.body.results)) {
                setResults(e.body.results as { correct: boolean; explanation: string }[]);
                setError('Some answers are not right yet. Read the explanations and try again.');
            } else {
                setError(e instanceof ApiError ? (e.field('reasons') ?? e.message) : 'Something went wrong.');
            }
        }
    }

    return (
        <Screen>
            <Title>Before you invest</Title>
            {check.saved.passedOn ? <Body muted>You passed on {check.saved.passedOn}. You can update your answers.</Body> : null}
            <Heading>Your investor category</Heading>
            {Object.entries(check.categories).map(([key, label]) => (
                <Choice key={key} label={label} checked={category === key} onPress={() => setCategory(key)} />
            ))}
            {category === 'sophisticated' &&
                Object.entries(check.reasons).map(([key, label]) => (
                    <Choice
                        key={key}
                        role="checkbox"
                        label={label}
                        checked={reasons.includes(key)}
                        onPress={() => setReasons(reasons.includes(key) ? reasons.filter((r) => r !== key) : [...reasons, key])}
                    />
                ))}
            <Heading>Net worth (optional)</Heading>
            <Body muted>Not counting your home. Only used to warn you when one investment is more than 5% of it; never shared, never a block.</Body>
            <TextInput
                style={styles.input}
                keyboardType="number-pad"
                accessibilityLabel="Net worth in rand"
                value={netWorth}
                onChangeText={setNetWorth}
            />
            {check.warnAbove !== null ? <Body muted>You will be warned above {rand(check.warnAbove)} per investment.</Body> : null}
            <Heading>Four questions</Heading>
            {check.questions.map((q, i) => (
                <Card key={i}>
                    <Body style={{ fontWeight: '600' }}>
                        {i + 1}. {q.prompt}
                    </Body>
                    <View style={{ gap: 6 }}>
                        {q.options.map((o, j) => (
                            <Choice
                                key={j}
                                label={o}
                                checked={answers[i] === j}
                                onPress={() => setAnswers(answers.map((a, k) => (k === i ? j : a)))}
                            />
                        ))}
                    </View>
                    {results?.[i] ? (
                        <Body muted>
                            {results[i].correct ? 'Right. ' : 'Not quite. '}
                            {results[i].explanation}
                        </Body>
                    ) : null}
                </Card>
            ))}
            <ErrorNote message={error} />
            <Button title="Save" onPress={() => void submit()} disabled={category === null || answers.some((a) => a === null)} />
        </Screen>
    );
}
