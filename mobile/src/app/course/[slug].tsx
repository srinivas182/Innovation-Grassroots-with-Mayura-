import { useLocalSearchParams } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { useState } from 'react';
import { Pressable, View } from 'react-native';

import { Badge, Body, Button, Card, ErrorNote, Heading, Loading, OfflineNote, Screen, Title, colors } from '../../components/ui';
import { ApiError } from '../../lib/api';
import { loadMedia } from '../../lib/dataSaver';
import { offlineStore } from '../../lib/device';
import { enqueue } from '../../lib/queue';
import { useSession } from '../../lib/session';
import type { CoursePack, Lesson } from '../../lib/types';
import { useCached } from '../../lib/useCached';

interface QuizResult {
    passed: boolean;
    score: number | null;
    results: { id: number; isCorrect: boolean; explanation: string | null }[];
    certificate: { code: string } | null;
}

/**
 * S16.4 A course, downloaded for offline use. Lessons read without signal; finishing a lesson or a
 * quiz offline waits in the queue and the server marks it when the phone is back online.
 */
export default function Course() {
    const { slug } = useLocalSearchParams<{ slug: string }>();
    const { data, offline, savedAt, error, loading, reload } = useCached<CoursePack>(`/learning/courses/${slug}`);
    const [open, setOpen] = useState<number | null>(null);

    if (loading && !data) return <Loading />;
    if (!data)
        return (
            <Screen>
                <ErrorNote message={error?.message ?? 'This course is not saved on your phone yet. Connect once to download it.'} />
            </Screen>
        );

    return (
        <Screen refreshing={loading} onRefresh={reload}>
            <Title>{data.title}</Title>
            <OfflineNote offline={offline} savedAt={savedAt} />
            <Body muted>Saved on your phone: you can read it without signal.</Body>
            {data.lessons.map((l) => (
                <View key={l.id} style={{ gap: 6 }}>
                    <Card
                        onPress={() => setOpen(open === l.id ? null : l.id)}
                        label={`Lesson ${l.position}: ${l.title}${data.completedLessonIds.includes(l.id) ? ', done' : ''}`}
                    >
                        <Body style={{ fontWeight: '600' }}>
                            {l.position}. {l.title}
                        </Body>
                        <View style={{ flexDirection: 'row', gap: 6 }}>
                            <Badge tone="neutral">{l.type === 'quiz' ? 'Quiz' : `${l.minutes} min`}</Badge>
                            {data.completedLessonIds.includes(l.id) && <Badge tone="success">Done</Badge>}
                        </View>
                    </Card>
                    {open === l.id && <LessonView lesson={l} done={data.completedLessonIds.includes(l.id)} onDone={reload} />}
                </View>
            ))}
        </Screen>
    );
}

function LessonView({ lesson, done, onDone }: { lesson: Lesson; done: boolean; onDone: () => void }) {
    const session = useSession();
    const [answers, setAnswers] = useState<Record<number, number>>({});
    const [result, setResult] = useState<QuizResult | null>(null);
    const [note, setNote] = useState<string | null>(null);
    const [tapped, setTapped] = useState(false);
    const path = `/learning/lessons/${lesson.id}/complete`;

    async function complete() {
        const body = lesson.type === 'quiz' ? { answers, offline: false } : { offline: false };
        try {
            const r = await session.api.post<QuizResult>(path, body);
            setResult(r);
            setNote(
                r.passed
                    ? r.certificate
                        ? `Course finished. Certificate ${r.certificate.code}.`
                        : 'Done.'
                    : `Score ${r.score}%. You need 70%. Read the explanations and try again.`,
            );
            if (r.passed) onDone();
        } catch (e) {
            if (e instanceof ApiError && e.offline) {
                await enqueue(offlineStore, { method: 'POST', path, body: { ...body, offline: true }, label: lesson.title });
                await session.sync();
                setNote('Saved. It will be sent and marked when you are back online.');
            } else {
                setNote(e instanceof ApiError ? e.message : 'Something went wrong.');
            }
        }
    }

    return (
        <Card>
            {lesson.body ? <Body>{lesson.body}</Body> : null}
            {lesson.videoUrl ? (
                loadMedia(session.dataSaver, session.connection, tapped) ? (
                    <Button title="Watch the video" variant="outline" onPress={() => void WebBrowser.openBrowserAsync(lesson.videoUrl!)} />
                ) : (
                    <View style={{ gap: 6 }}>
                        <Body muted>Data saver is on. {lesson.summary ?? ''}</Body>
                        <Button title="Load the video anyway" variant="outline" onPress={() => setTapped(true)} />
                    </View>
                )
            ) : null}
            {lesson.questions.map((q) => {
                const res = result?.results.find((r) => r.id === q.id);
                return (
                    <View key={q.id} style={{ gap: 6 }}>
                        <Heading>{q.prompt}</Heading>
                        {q.options.map((o, i) => (
                            <Pressable
                                key={i}
                                onPress={() => setAnswers({ ...answers, [q.id]: i })}
                                accessibilityRole="radio"
                                accessibilityState={{ checked: answers[q.id] === i }}
                                style={{
                                    minHeight: 44,
                                    justifyContent: 'center',
                                    borderWidth: 1,
                                    borderRadius: 10,
                                    paddingHorizontal: 12,
                                    borderColor: answers[q.id] === i ? colors.brand : colors.border,
                                }}
                            >
                                <Body>{o}</Body>
                            </Pressable>
                        ))}
                        {res ? (
                            <Body muted>
                                {res.isCorrect ? 'Right. ' : 'Not quite. '}
                                {res.explanation ?? ''}
                            </Body>
                        ) : null}
                    </View>
                );
            })}
            {note ? <Body>{note}</Body> : null}
            {!done && (
                <Button
                    title={lesson.type === 'quiz' ? 'Check my answers' : 'Mark as done'}
                    onPress={() => void complete()}
                    disabled={lesson.type === 'quiz' && Object.keys(answers).length < lesson.questions.length}
                />
            )}
        </Card>
    );
}
