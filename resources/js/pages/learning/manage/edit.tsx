import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

interface Question {
    id: number;
    prompt: string;
    options: string[];
    correct_option: number;
    explanation: string | null;
}
interface LessonRow {
    id: number;
    title: string;
    type: 'text' | 'video' | 'quiz';
    body: string | null;
    videoUrl: string | null;
    summary: string | null;
    minutes: number;
    questions: Question[];
}
interface Props {
    course: {
        slug: string;
        title: string;
        summary: string | null;
        track: string;
        level: string;
        language: string;
        position: number;
        published: boolean;
    };
    lessons: LessonRow[];
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

function LessonForm({ slug, lesson, onDone }: { slug: string; lesson?: LessonRow; onDone?: () => void }) {
    const form = useForm({
        title: lesson?.title ?? '',
        type: lesson?.type ?? 'text',
        body: lesson?.body ?? '',
        video_url: lesson?.videoUrl ?? '',
        summary: lesson?.summary ?? '',
        minutes: lesson?.minutes ?? 5,
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => (lesson ? onDone?.() : form.reset()) };
        if (lesson) form.patch(route('learning.manage.lessons.update', [slug, lesson.id]), opts);
        else form.post(route('learning.manage.lessons.store', slug), opts);
    };
    return (
        <form onSubmit={submit} className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-[1fr_140px_100px]">
                <div className="grid gap-1.5">
                    <Label htmlFor={`title-${lesson?.id ?? 'new'}`}>Lesson title</Label>
                    <Input id={`title-${lesson?.id ?? 'new'}`} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    <InputError message={form.errors.title} />
                </div>
                <div className="grid gap-1.5">
                    <Label>Type</Label>
                    <select
                        className={selectClass}
                        value={form.data.type}
                        onChange={(e) => form.setData('type', e.target.value as LessonRow['type'])}
                    >
                        <option value="text">Text</option>
                        <option value="video">Video</option>
                        <option value="quiz">Quiz</option>
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label>Minutes</Label>
                    <Input type="number" min={1} value={form.data.minutes} onChange={(e) => form.setData('minutes', Number(e.target.value))} />
                </div>
            </div>
            {form.data.type === 'video' && (
                <>
                    <div className="grid gap-1.5">
                        <Label>Video link (https)</Label>
                        <Input
                            value={form.data.video_url}
                            onChange={(e) => form.setData('video_url', e.target.value)}
                            placeholder="https://youtu.be/…"
                        />
                        <InputError message={form.errors.video_url} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label>Text summary (shown in low-data mode)</Label>
                        <Textarea rows={3} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                        <InputError message={form.errors.summary} />
                    </div>
                </>
            )}
            <div className="grid gap-1.5">
                <Label>{form.data.type === 'quiz' ? 'Instructions' : 'Lesson text'}</Label>
                <Textarea rows={form.data.type === 'text' ? 6 : 2} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
            </div>
            <Button type="submit" size="sm" disabled={form.processing}>
                {lesson ? 'Save lesson' : 'Add lesson'}
            </Button>
        </form>
    );
}

function QuestionForm({ slug, lessonId }: { slug: string; lessonId: number }) {
    const form = useForm({ prompt: '', options: ['', '', '', ''], correct_option: 0, explanation: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, options: d.options.filter((o) => o.trim() !== '') }));
        form.post(route('learning.manage.questions.store', [slug, lessonId]), { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <form onSubmit={submit} className="bg-muted/40 space-y-2 rounded-lg p-3">
            <Input placeholder="Question" value={form.data.prompt} onChange={(e) => form.setData('prompt', e.target.value)} />
            <InputError message={form.errors.prompt} />
            {form.data.options.map((o, i) => (
                <label key={i} className="flex items-center gap-2">
                    <input
                        type="radio"
                        name={`correct-${lessonId}`}
                        className="accent-primary size-4"
                        checked={form.data.correct_option === i}
                        onChange={() => form.setData('correct_option', i)}
                        aria-label={`Option ${i + 1} is correct`}
                    />
                    <Input
                        placeholder={`Option ${i + 1}`}
                        value={o}
                        onChange={(e) =>
                            form.setData(
                                'options',
                                form.data.options.map((x, j) => (j === i ? e.target.value : x)),
                            )
                        }
                    />
                </label>
            ))}
            <InputError message={form.errors.options ?? form.errors.correct_option} />
            <Input
                placeholder="Why is that the right answer?"
                value={form.data.explanation}
                onChange={(e) => form.setData('explanation', e.target.value)}
            />
            <Button type="submit" size="sm" variant="outline" disabled={form.processing}>
                Add question
            </Button>
        </form>
    );
}

export default function EditCourse({ course, lessons }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState<number | null>(null);
    const form = useForm({ ...course, summary: course.summary ?? '' });

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.patch(route('learning.manage.update', course.slug), { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Course builder', href: '/learn/manage' },
                { title: course.title, href: `/learn/manage/${course.slug}` },
            ]}
        >
            <Head title={`Edit · ${course.title}`} />
            <div className="mx-auto w-full max-w-3xl space-y-8 p-4 md:p-6">
                <PageHeader
                    title={course.title}
                    eyebrow="Edit course"
                    actions={course.published ? <Badge variant="success">Published</Badge> : <Badge variant="neutral">Draft</Badge>}
                />
                <form onSubmit={save} className="bg-card space-y-4 rounded-xl border p-4 md:p-6">
                    <div className="grid gap-2">
                        <Label htmlFor="ctitle">Title</Label>
                        <Input id="ctitle" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="csummary">Summary</Label>
                        <Textarea id="csummary" rows={3} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <select
                            aria-label="Track"
                            className={selectClass}
                            value={form.data.track}
                            onChange={(e) => form.setData('track', e.target.value)}
                        >
                            <option value="foundation">Foundation</option>
                            <option value="elective">Elective</option>
                            <option value="investor">Angel Investor Academy</option>
                        </select>
                        <select
                            aria-label="Level"
                            className={selectClass}
                            value={form.data.level}
                            onChange={(e) => form.setData('level', e.target.value)}
                        >
                            <option value="beginner">Beginner</option>
                            <option value="intermediate">Intermediate</option>
                            <option value="advanced">Advanced</option>
                        </select>
                        <Input aria-label="Language" value={form.data.language} onChange={(e) => form.setData('language', e.target.value)} />
                    </div>
                    <label className="flex min-h-11 items-center gap-3 text-sm">
                        <Checkbox
                            checked={form.data.published}
                            onCheckedChange={(v) => form.setData('published', v === true)}
                            aria-label="Published"
                        />
                        Published (visible to learners)
                    </label>
                    <InputError message={errors.published} />
                    <Button type="submit" disabled={form.processing}>
                        Save course
                    </Button>
                </form>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Lessons</h2>
                    <ol className="space-y-3">
                        {lessons.map((l, i) => (
                            <li key={l.id} className="bg-card space-y-3 rounded-xl border p-4">
                                <div className="flex items-center gap-2">
                                    <span className="text-muted-foreground text-xs">{i + 1}.</span>
                                    <span className="flex-1 font-medium">{l.title}</span>
                                    <Badge variant="neutral">{l.type}</Badge>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        aria-label="Move up"
                                        disabled={i === 0}
                                        onClick={() =>
                                            router.patch(
                                                route('learning.manage.lessons.move', [course.slug, l.id]),
                                                { direction: 'up' },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <ArrowUp className="size-4" />
                                    </Button>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        aria-label="Move down"
                                        disabled={i === lessons.length - 1}
                                        onClick={() =>
                                            router.patch(
                                                route('learning.manage.lessons.move', [course.slug, l.id]),
                                                { direction: 'down' },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <ArrowDown className="size-4" />
                                    </Button>
                                    <Button size="sm" variant="outline" onClick={() => setEditing(editing === l.id ? null : l.id)}>
                                        {editing === l.id ? 'Close' : 'Edit'}
                                    </Button>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        aria-label="Delete lesson"
                                        onClick={async () =>
                                            (await askConfirm('Delete this lesson?', { destructive: true })) &&
                                            router.delete(route('learning.manage.lessons.destroy', [course.slug, l.id]), { preserveScroll: true })
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                                {editing === l.id && <LessonForm slug={course.slug} lesson={l} onDone={() => setEditing(null)} />}
                                {l.type === 'quiz' && (
                                    <div className="space-y-2">
                                        {l.questions.map((q) => (
                                            <div key={q.id} className="flex items-start gap-2 text-sm">
                                                <span className="flex-1">
                                                    {q.prompt} <span className="text-muted-foreground">({q.options[q.correct_option]})</span>
                                                </span>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label="Delete question"
                                                    onClick={() =>
                                                        router.delete(route('learning.manage.questions.destroy', [course.slug, l.id, q.id]), {
                                                            preserveScroll: true,
                                                        })
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        ))}
                                        <QuestionForm slug={course.slug} lessonId={l.id} />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ol>
                    <div className="bg-card rounded-xl border border-dashed p-4">
                        <h3 className="mb-3 font-medium">Add a lesson</h3>
                        <LessonForm slug={course.slug} />
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
