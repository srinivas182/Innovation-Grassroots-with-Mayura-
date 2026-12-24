import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Copy, Trash2, Upload } from 'lucide-react';
import { FormEventHandler } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

export default function MediaLibrary({ media }: { media: { id: number; name: string; alt: string | null; url: string; size: number }[] }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ file: File | null; alt: string }>({ file: null, alt: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('ecosystem.admin.media.store'), { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Media', href: '/admin/media' }]}>
            <Head title="Media library" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Media library"
                    description="Public images for pages. Keep images under 500 KB so pages load on small data bundles."
                />
                <form onSubmit={submit} className="bg-card grid gap-3 rounded-xl border p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                    <div className="grid gap-1.5">
                        <Label htmlFor="file">Image (PNG, JPG or WebP, up to 5 MB)</Label>
                        <input
                            id="file"
                            type="file"
                            accept=".png,.jpg,.jpeg,.webp"
                            className="text-sm"
                            onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={form.errors.file} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="alt">Description for screen readers</Label>
                        <Input id="alt" value={form.data.alt} onChange={(e) => form.setData('alt', e.target.value)} />
                        <InputError message={form.errors.alt} />
                    </div>
                    <Button type="submit" disabled={form.processing || !form.data.file}>
                        <Upload className="size-4" /> Upload
                    </Button>
                </form>
                {flash?.status === 'media-uploaded' && <p className="text-sm text-green-700 dark:text-green-300">Uploaded.</p>}
                <ul className="grid grid-cols-2 gap-4 md:grid-cols-4 xl:grid-cols-6">
                    {media.map((m) => (
                        <li key={m.id} className="bg-card overflow-hidden rounded-xl border">
                            <img src={m.url} alt={m.alt ?? ''} loading="lazy" className="aspect-square w-full object-cover" />
                            <div className="flex items-center gap-1 p-2">
                                <span className="min-w-0 flex-1 truncate text-xs">{m.name}</span>
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    aria-label="Copy image markup"
                                    onClick={() => navigator.clipboard?.writeText(`![${m.alt ?? ''}](${m.url})`)}
                                >
                                    <Copy className="size-4" />
                                </Button>
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Delete ${m.name}`}
                                    onClick={async () =>
                                        (await askConfirm('Delete this image?', { destructive: true })) &&
                                        router.delete(route('ecosystem.admin.media.destroy', m.id), { preserveScroll: true })
                                    }
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
