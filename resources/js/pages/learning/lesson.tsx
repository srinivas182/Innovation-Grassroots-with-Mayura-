import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Award, CheckCircle2, WifiOff, XCircle } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { RichText } from '@/components/learning/rich-text';
import { VideoPlayer } from '@/components/learning/video-player';
import { Button } from '@/components/ui/button';
import { ProgressBar } from '@/components/ui/progress-bar';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

interface Question {
    id: number;
    prompt: string;
    options: string[];
}

interface QuizResult {
    score: number;
    passed: boolean;
    results: { id: number; chosen: number | null; correct: number; isCorrect: boolean; explanation: string | null }[];
}

interface Props {
    course: { slug: string; title: string };
    lesson: {
        id: number;
        title: string;
        type: 'text' | 'video' | 'quiz';
        body: string | null;
        videoUrl: string | null;
        summary: string | null;
        minutes: number;
        questions: Question[];
    };
    lowData: boolean;
    completed: boolean;
    position: { index: number; total: number };
    previousId: number | null;
    nextId: number | null;
    quizResult: QuizResult | null;
    certificateCode: string | null;
    courseComplete?: boolean;
    earnedCode?: string | null;
}

export default function LessonPlayer({
    course,
    lesson,
    lowData,
    completed,
    position,
    previousId,
    nextId,
    quizResult: serverResult,
    certificateCode,
    courseComplete = false,
    earnedCode = null,
}: Props) {
    const form = useForm<{ answers: Record<number, number> }>({ answers: {} });
    // S57 "Try again" clears the answers and the marking, so the learner answers afresh (it used to resend the same answers).
    const [cleared, setCleared] = useState(false);
    const quizResult = cleared ? null : serverResult;
    const retry = () => {
        form.setData('answers', {});
        setCleared(true);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };
    const resultFor = (id: number) => quizResult?.results.find((r) => r.id === id);
    const code = certificateCode ?? earnedCode;
    const finished = courseComplete && !nextId;
    const allAnswered = lesson.questions.every((q) => form.data.answers[q.id] !== undefined);

    const submit = () =>
        form.post(route('learning.lessons.complete', [course.slug, lesson.id]), { preserveScroll: true, onSuccess: () => setCleared(false) });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Learning Academy', href: '/learn' },
                { title: course.title, href: `/learn/courses/${course.slug}` },
            ]}
        >
            <Head title={lesson.title} />
            <article className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <ProgressBar value={Math.round((position.index / position.total) * 100)} label={`Lesson ${position.index} of ${position.total}`} />
                <header>
                    <p className="text-muted-foreground text-xs">
                        {course.title} · {lesson.minutes} min
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold">{lesson.title}</h1>
                </header>

                {(certificateCode || finished) && (
                    <div className="bg-navy flex flex-col items-start gap-3 rounded-2xl p-6 text-white" role="status">
                        <Award className="text-amber size-10" aria-hidden />
                        <h2 className="text-xl font-semibold">Course complete. Well done!</h2>
                        {code && <p className="text-sm text-white/80">Your certificate code is {code}. Anyone can check it online.</p>}
                        <div className="flex flex-wrap gap-2">
                            {code && (
                                <Button asChild>
                                    <a href={route('learning.certificates.verify', code)}>View certificate</a>
                                </Button>
                            )}
                            <Button asChild variant="outline" className="text-navy">
                                <Link href={route('learning.home')}>Back to academy</Link>
                            </Button>
                        </div>
                    </div>
                )}

                {lesson.type === 'video' &&
                    (lesson.videoUrl ? (
                        <VideoPlayer url={lesson.videoUrl} title={lesson.title} />
                    ) : (
                        lowData && (
                            <p className="bg-muted flex items-center gap-2 rounded-lg px-3 py-2 text-sm">
                                <WifiOff className="size-4" aria-hidden /> Low-data mode is on: showing the text version of this video.
                            </p>
                        )
                    ))}
                {lesson.type === 'video' && lesson.summary && (!lesson.videoUrl || lowData) && <RichText text={lesson.summary} />}
                {lesson.body && <RichText text={lesson.body} />}

                {lesson.type === 'quiz' && (
                    <section className="space-y-6" aria-label="Quiz">
                        {quizResult && (
                            <div
                                className={cn(
                                    'rounded-xl p-4 text-sm font-medium',
                                    quizResult.passed
                                        ? 'bg-green-50 text-green-800 dark:bg-green-950/40 dark:text-green-300'
                                        : 'bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-300',
                                )}
                                role="status"
                            >
                                You scored {quizResult.score}%.{' '}
                                {quizResult.passed ? 'You passed!' : 'You need 70% to pass. Read the explanations and try again.'}
                            </div>
                        )}
                        {lesson.questions.map((q, qi) => {
                            const r = resultFor(q.id);
                            return (
                                <fieldset key={q.id} className="space-y-2">
                                    <legend className="mb-2 font-medium">
                                        {qi + 1}. {q.prompt}
                                    </legend>
                                    {q.options.map((opt, oi) => {
                                        const chosen = form.data.answers[q.id] === oi;
                                        const showRight = r && oi === r.correct;
                                        const showWrong = r && r.chosen === oi && !r.isCorrect;
                                        return (
                                            <label
                                                key={oi}
                                                className={cn(
                                                    'flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm',
                                                    chosen && !r && 'border-primary bg-primary/5',
                                                    showRight && 'border-green-600 bg-green-50 dark:bg-green-950/40',
                                                    showWrong && 'border-red-600 bg-red-50 dark:bg-red-950/40',
                                                )}
                                            >
                                                <input
                                                    type="radio"
                                                    name={`q${q.id}`}
                                                    className="accent-primary size-4"
                                                    checked={chosen}
                                                    onChange={() => form.setData('answers', { ...form.data.answers, [q.id]: oi })}
                                                />
                                                <span className="flex-1">{opt}</span>
                                                {showRight && (
                                                    <CheckCircle2 className="size-4 text-green-700 dark:text-green-300" aria-label="Correct answer" />
                                                )}
                                                {showWrong && <XCircle className="size-4 text-red-700 dark:text-red-300" aria-label="Your answer" />}
                                            </label>
                                        );
                                    })}
                                    {r?.explanation && <p className="text-muted-foreground text-sm">{r.explanation}</p>}
                                </fieldset>
                            );
                        })}
                        <InputError message={form.errors.answers} />
                        {!quizResult?.passed && (
                            <Button onClick={quizResult ? retry : submit} disabled={form.processing || (!quizResult && !allAnswered)}>
                                {quizResult ? 'Try again' : 'Check my answers'}
                            </Button>
                        )}
                    </section>
                )}

                <nav className="flex items-center justify-between gap-2 border-t pt-4" aria-label="Lesson navigation">
                    {previousId ? (
                        <Button asChild variant="ghost">
                            <Link href={route('learning.lessons.show', [course.slug, previousId])}>
                                <ArrowLeft className="size-4" /> Previous
                            </Link>
                        </Button>
                    ) : (
                        <span />
                    )}
                    {lesson.type !== 'quiz' && !completed ? (
                        <Button onClick={submit} disabled={form.processing}>
                            Mark complete <ArrowRight className="size-4" />
                        </Button>
                    ) : nextId ? (
                        <Button asChild>
                            <Link href={route('learning.lessons.show', [course.slug, nextId])}>
                                Next <ArrowRight className="size-4" />
                            </Link>
                        </Button>
                    ) : (
                        completed && (
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="outline">
                                    <Link href={route('learning.courses.show', course.slug)}>Back to course</Link>
                                </Button>
                                {finished && (
                                    <Button asChild>
                                        <Link href={route('learning.home')}>Back to academy</Link>
                                    </Button>
                                )}
                            </div>
                        )
                    )}
                </nav>
            </article>
        </AppLayout>
    );
}
