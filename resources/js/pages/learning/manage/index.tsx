import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Row {
    slug: string;
    title: string;
    track: string;
    lessons: number;
    learners: number;
    published: boolean;
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

export default function ManageCourses({ courses }: { courses: Row[] }) {
    const form = useForm({ title: '', summary: '', track: 'elective', level: 'beginner', language: 'English' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('learning.manage.store'));
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Course builder', href: '/learn/manage' }]}>
            <Head title="Course builder" />
            <div className="space-y-8 p-4 md:p-6">
                <PageHeader eyebrow="Staff" title="Course builder" description="Create courses, add lessons and quizzes, then publish." />
                <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="p-3 font-medium">Course</th>
                                <th className="p-3 font-medium">Track</th>
                                <th className="p-3 text-right font-medium">Lessons</th>
                                <th className="p-3 text-right font-medium">Learners</th>
                                <th className="p-3 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {courses.map((c) => (
                                <tr key={c.slug}>
                                    <td className="p-3">
                                        <Link className="text-primary font-medium hover:underline" href={route('learning.manage.edit', c.slug)}>
                                            {c.title}
                                        </Link>
                                    </td>
                                    <td className="p-3 capitalize">{c.track}</td>
                                    <td className="p-3 text-right">{c.lessons}</td>
                                    <td className="p-3 text-right">{c.learners}</td>
                                    <td className="p-3">
                                        {c.published ? <Badge variant="success">Published</Badge> : <Badge variant="neutral">Draft</Badge>}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <form onSubmit={submit} className="bg-card max-w-2xl space-y-4 rounded-xl border p-4 md:p-6">
                    <h2 className="font-semibold">New course</h2>
                    <div className="grid gap-2">
                        <Label htmlFor="title">Title</Label>
                        <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="track">Track</Label>
                            <select
                                id="track"
                                className={selectClass}
                                value={form.data.track}
                                onChange={(e) => form.setData('track', e.target.value)}
                            >
                                <option value="foundation">Foundation</option>
                                <option value="elective">Elective</option>
                                <option value="investor">Angel Investor Academy</option>
                            </select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="level">Level</Label>
                            <select
                                id="level"
                                className={selectClass}
                                value={form.data.level}
                                onChange={(e) => form.setData('level', e.target.value)}
                            >
                                <option value="beginner">Beginner</option>
                                <option value="intermediate">Intermediate</option>
                                <option value="advanced">Advanced</option>
                            </select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="language">Language</Label>
                            <Input id="language" value={form.data.language} onChange={(e) => form.setData('language', e.target.value)} />
                        </div>
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Create course
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
