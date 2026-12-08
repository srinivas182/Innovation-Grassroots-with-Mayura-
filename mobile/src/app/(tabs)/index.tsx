import { router } from 'expo-router';

import { Badge, Body, Card, ErrorNote, Loading, OfflineNote, Screen, Title } from '../../components/ui';
import { useSession } from '../../lib/session';
import type { CourseCard } from '../../lib/types';
import { useCached } from '../../lib/useCached';

/** S16.4 Learner home: courses with progress; each opens offline once downloaded. */
export default function Learn() {
    const { me, waiting } = useSession();
    const { data, offline, savedAt, error, loading, reload } = useCached<{ courses: CourseCard[] }>('/learning/courses');

    return (
        <Screen refreshing={loading} onRefresh={reload}>
            <Title>Hello{me ? `, ${me.name.split(' ')[0]}` : ''}</Title>
            <OfflineNote offline={offline} savedAt={savedAt} />
            {waiting > 0 && <Body muted>{waiting} finished lesson(s) will be sent when you are back online.</Body>}
            <ErrorNote message={error?.message} />
            {loading && !data ? <Loading /> : null}
            {data?.courses.map((c) => (
                <Card
                    key={c.slug}
                    onPress={() => router.push(`/course/${c.slug}`)}
                    label={`${c.title}, ${c.completedLessons} of ${c.lessons} lessons done`}
                >
                    <Body style={{ fontWeight: '600' }}>{c.title}</Body>
                    {c.summary ? <Body muted>{c.summary}</Body> : null}
                    <Body muted>
                        {c.completedLessons} of {c.lessons} lessons · {c.minutes} min
                    </Body>
                    {c.completed ? <Badge tone="success">Certificate earned</Badge> : null}
                </Card>
            ))}
        </Screen>
    );
}
