import { Head, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Faq = {
    question: string;
    answer: string;
};

interface Props {
    story: {
        id: number;
        kind: string;
        slug: string;
        title: string;
        summary: string;
        body: string;
        venture_id: number | null;
        audio_url: string | null;
        duration_minutes: number | null;
        faqs: Faq[];
        people: string;
        consent: boolean;
        published: boolean;
        url: string;
    } | null;
    kinds: Record<string, string>;
    ventures: { id: number; name: string }[];
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S7-D1 Write a story, podcast episode or article (Markdown), with FAQs for answer engines. */
export default function StoryEdit({ story, kinds, ventures }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{
        kind: string;
        slug: string;
        title: string;
        summary: string;
        body: string;
        venture_id: string;
        audio_url: string;
        duration_minutes: string;
        faqs: Faq[];
        people: string;
        consent: boolean;
        published: boolean;
    }>({
        kind: story?.kind ?? 'story',
        slug: story?.slug ?? '',
        title: story?.title ?? '',
        summary: story?.summary ?? '',
        body: story?.body ?? '',
        venture_id: story?.venture_id ? String(story.venture_id) : '',
        audio_url: story?.audio_url ?? '',
        duration_minutes: story?.duration_minutes ? String(story.duration_minutes) : '',
        faqs: story?.faqs ?? [],
        people: story?.people ?? '',
        consent: story?.consent ?? false,
        published: story?.published ?? false,
    });
    const submit = () => {
        form.transform((d) => ({
            ...d,
            venture_id: d.venture_id || null,
            audio_url: d.audio_url || null,
            duration_minutes: d.duration_minutes || null,
        }));
        if (story) {
            form.put(route('ecosystem.admin.stories.update', story.id), { preserveScroll: true });
        } else {
            form.post(route('ecosystem.admin.stories.store'));
        }
    };
    const field = (key: 'title' | 'slug' | 'summary' | 'audio_url' | 'duration_minutes' | 'people', label: string, type = 'text') => (
        <label className="block space-y-1">
            <span>{label}</span>
            <Input type={type} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
            <InputError message={form.errors[key]} />
        </label>
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Stories', href: '/admin/stories' },
                { title: story ? story.title : 'New', href: '#' },
            ]}
        >
            <Head title={story ? `Edit ${story.title}` : 'New story'} />
            <div className="mx-auto w-full max-w-3xl space-y-4 p-4 text-sm md:p-6">
                <PageHeader eyebrow="Content" title={story ? story.title : 'New story, podcast or article'} />
                {flash?.status === 'story-saved' && <p className="text-green-700 dark:text-green-300">Saved.</p>}
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="space-y-1">
                        <span>Kind</span>
                        <select className={selectClass} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                            {Object.entries(kinds).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="space-y-1">
                        <span>Live venture</span>
                        <select className={selectClass} value={form.data.venture_id} onChange={(e) => form.setData('venture_id', e.target.value)}>
                            <option value="">None</option>
                            {ventures.map((v) => (
                                <option key={v.id} value={v.id}>
                                    {v.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.venture_id} />
                    </label>
                </div>
                {field('title', 'Title')}
                {field('slug', 'Address (lowercase words and dashes)')}
                {field('summary', 'Summary (shown in search results)')}
                <label className="block space-y-1">
                    <span>Body (Markdown)</span>
                    <Textarea rows={14} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                    <InputError message={form.errors.body} />
                </label>
                {form.data.kind === 'podcast' && (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {field('audio_url', 'Audio link (https)', 'url')}
                        {field('duration_minutes', 'Minutes', 'number')}
                    </div>
                )}
                {field('people', 'People featured (their platform emails, separated by commas)')}
                <label className="flex items-start gap-2">
                    <Checkbox
                        className="mt-0.5"
                        checked={form.data.consent}
                        onCheckedChange={(v) => form.setData('consent', v === true)}
                        aria-label="Consent"
                    />
                    Everyone named agreed to be featured, in writing.
                </label>
                <InputError message={form.errors.consent} />
                <section className="space-y-2">
                    <h2 className="font-semibold">Questions and answers</h2>
                    {form.data.faqs.map((f, i) => (
                        <div key={i} className="space-y-1 rounded-xl border p-3">
                            <Input
                                placeholder="Question"
                                value={f.question}
                                onChange={(e) =>
                                    form.setData(
                                        'faqs',
                                        form.data.faqs.map((x, j) => (j === i ? { ...x, question: e.target.value } : x)),
                                    )
                                }
                            />
                            <Textarea
                                rows={2}
                                placeholder="Answer"
                                value={f.answer}
                                onChange={(e) =>
                                    form.setData(
                                        'faqs',
                                        form.data.faqs.map((x, j) => (j === i ? { ...x, answer: e.target.value } : x)),
                                    )
                                }
                            />
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    form.setData(
                                        'faqs',
                                        form.data.faqs.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                Remove
                            </Button>
                        </div>
                    ))}
                    <Button size="sm" variant="outline" onClick={() => form.setData('faqs', [...form.data.faqs, { question: '', answer: '' }])}>
                        Add a question
                    </Button>
                </section>
                <label className="flex items-center gap-2">
                    <Checkbox checked={form.data.published} onCheckedChange={(v) => form.setData('published', v === true)} aria-label="Published" />
                    Published
                </label>
                <div className="flex flex-wrap gap-2">
                    <Button disabled={form.processing} onClick={submit}>
                        Save
                    </Button>
                    {story && (
                        <>
                            <Button asChild variant="outline">
                                <a href={story.url}>View</a>
                            </Button>
                            <Button variant="ghost" onClick={() => router.delete(route('ecosystem.admin.stories.destroy', story.id))}>
                                Delete
                            </Button>
                        </>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
