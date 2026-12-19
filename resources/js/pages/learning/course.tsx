import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, Circle, FileQuestion, FileText, PlayCircle } from 'lucide-react';

import { levelLabel, type CourseCard as Course } from '@/components/learning/types';
import { LowDataToggle } from '@/components/low-data-toggle';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import AppLayout from '@/layouts/app-layout';

interface LessonRow {
    id: number;
    title: string;
    type: 'text' | 'video' | 'quiz';
    minutes: number;
    completed: boolean;
}

const typeIcon = { text: FileText, video: PlayCircle, quiz: FileQuestion };

export default function CourseOverview({
    course,
    lessons,
    enrolled,
    nextLessonId,
}: {
    course: Course;
    lessons: LessonRow[];
    enrolled: boolean;
    nextLessonId: number | null;
}) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Learning Academy', href: '/learn' },
                { title: course.title, href: `/learn/courses/${course.slug}` },
            ]}
        >
            <Head title={course.title} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap gap-2">
                    {course.track === 'foundation' && <Badge variant="warning">Foundation track</Badge>}
                    <Badge variant="neutral">{levelLabel(course.level)}</Badge>
                    <Badge variant="neutral">{course.language}</Badge>
                </div>
                <PageHeader title={course.title} description={course.summary ?? undefined} />
                <div className="max-w-sm">
                    <LowDataToggle />
                </div>
                {enrolled && <ProgressBar value={course.progress} label="Your progress" showValue />}
                {enrolled ? (
                    nextLessonId && (
                        <Button asChild>
                            <Link href={route('learning.lessons.show', [course.slug, nextLessonId])}>
                                {course.progress > 0 ? 'Continue' : 'Start first lesson'}
                            </Link>
                        </Button>
                    )
                ) : (
                    <Button onClick={() => router.post(route('learning.courses.enroll', course.slug))}>Start course · {course.minutes} min</Button>
                )}
                <ol className="divide-y rounded-xl border">
                    {lessons.map((l, i) => {
                        const Icon = typeIcon[l.type];
                        const body = (
                            <>
                                {l.completed ? (
                                    <CheckCircle2 className="text-primary size-5 shrink-0" aria-label="Done" />
                                ) : (
                                    <Circle className="text-muted-foreground size-5 shrink-0" aria-hidden />
                                )}
                                <span className="flex-1">
                                    <span className="text-muted-foreground mr-2 text-xs">{i + 1}.</span>
                                    {l.title}
                                </span>
                                <Icon className="text-muted-foreground size-4" aria-hidden />
                                <span className="text-muted-foreground w-12 text-right text-xs">{l.minutes} min</span>
                            </>
                        );
                        return (
                            <li key={l.id}>
                                {enrolled ? (
                                    <Link
                                        href={route('learning.lessons.show', [course.slug, l.id])}
                                        className="hover:bg-muted flex min-h-12 items-center gap-3 px-4 text-sm"
                                    >
                                        {body}
                                    </Link>
                                ) : (
                                    <div className="flex min-h-12 items-center gap-3 px-4 text-sm">{body}</div>
                                )}
                            </li>
                        );
                    })}
                </ol>
            </div>
        </AppLayout>
    );
}
