import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    page: {
        id: number;
        slug: string;
        title: string;
        body: string;
        seo_title: string | null;
        seo_description: string | null;
        published: boolean;
        url: string;
    } | null;
}

const LEGAL = ['privacy', 'terms', 'code-of-conduct'];

export default function PageEdit({ page }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        title: page?.title ?? '',
        slug: page?.slug ?? '',
        body: page?.body ?? '',
        seo_title: page?.seo_title ?? '',
        seo_description: page?.seo_description ?? '',
        published: page?.published ?? false,
    });
    const legal = !!page && LEGAL.includes(page.slug);
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (page) form.put(route('ecosystem.admin.pages.update', page.id), { preserveScroll: true });
        else form.post(route('ecosystem.admin.pages.store'));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pages', href: '/admin/pages' },
                { title: page?.title ?? 'New page', href: '#' },
            ]}
        >
            <Head title={page?.title ?? 'New page'} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Pages"
                    title={page?.title ?? 'New page'}
                    actions={
                        page && (
                            <Button asChild variant="outline">
                                <a href={page.url} target="_blank" rel="noopener noreferrer">
                                    View page
                                </a>
                            </Button>
                        )
                    }
                />
                {legal && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        This legal page has recommended default text. Have it reviewed by a South African legal adviser and replace the bracketed
                        details before launch.
                    </p>
                )}
                {flash?.status === 'page-saved' && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                <form onSubmit={submit} className="bg-card space-y-5 rounded-xl border p-4 md:p-6">
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="title">Title</Label>
                            <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                            <InputError message={form.errors.title} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="slug">Address</Label>
                            <Input
                                id="slug"
                                placeholder="about-us"
                                value={form.data.slug}
                                disabled={legal}
                                onChange={(e) => form.setData('slug', e.target.value.toLowerCase())}
                            />
                            <InputError message={form.errors.slug} />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="body">Content</Label>
                        <p className="text-muted-foreground text-xs">
                            Simple formatting: <code>## Heading</code>, <code>- list item</code>, <code>**bold**</code>,{' '}
                            <code>[link](https://…)</code>, <code>![description](image address)</code>. Copy image addresses from{' '}
                            <Link href="/admin/media" className="underline">
                                Media
                            </Link>
                            .
                        </p>
                        <Textarea
                            id="body"
                            rows={18}
                            className="font-mono text-sm"
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                        />
                        <InputError message={form.errors.body} />
                    </div>
                    <fieldset className="grid gap-4 rounded-lg border p-3 sm:grid-cols-2">
                        <legend className="px-1 text-sm font-medium">Search engines</legend>
                        <div className="grid gap-1.5">
                            <Label htmlFor="seo_title">SEO title ({form.data.seo_title.length}/70)</Label>
                            <Input
                                id="seo_title"
                                maxLength={70}
                                value={form.data.seo_title}
                                onChange={(e) => form.setData('seo_title', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="seo_description">Description ({form.data.seo_description.length}/170)</Label>
                            <Textarea
                                id="seo_description"
                                rows={2}
                                maxLength={170}
                                value={form.data.seo_description}
                                onChange={(e) => form.setData('seo_description', e.target.value)}
                            />
                        </div>
                    </fieldset>
                    <label className="flex min-h-11 items-center gap-3 text-sm">
                        <Checkbox
                            checked={form.data.published}
                            onCheckedChange={(v) => form.setData('published', v === true)}
                            aria-label="Published"
                        />
                        Published (visible to everyone)
                    </label>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={form.processing}>
                            Save page
                        </Button>
                        {page && !legal && (
                            <Button
                                type="button"
                                variant="destructive"
                                onClick={async () =>
                                    (await askConfirm('Delete this page?', { destructive: true })) &&
                                    router.delete(route('ecosystem.admin.pages.destroy', page.id))
                                }
                            >
                                Delete
                            </Button>
                        )}
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
