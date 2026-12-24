import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Circle, Download, Eye, FolderPlus, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import { Textarea } from '@/components/ui/textarea';
import { fileSize } from '@/components/ventures/format';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';

interface Doc {
    id: number;
    name: string;
    size: number;
    checklistItem: string | null;
    uploadedAt: string;
    url: string;
    views: { name: string; at: string; ago: string }[];
}
interface Props {
    venture: { slug: string; name: string; ndaRequired: boolean; ndaText: string };
    folders: { id: number; name: string; isDefault: boolean; documents: Doc[] }[];
    checklist: { done: number; total: number; items: { key: string; label: string; folder: string; hint: string; done: boolean }[] };
    limits: { maxMb: number; extensions: string[] };
    agreements: { id: number; title: string; signedOn: string | null }[];
    recentViews: { name: string; document: string; ago: string; at: string }[];
}

export default function DataRoom({ venture, folders, checklist, limits, agreements, recentViews }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const opts = { preserveScroll: true };
    const folderForm = useForm({ name: '' });
    const nda = useForm({ nda_required: venture.ndaRequired, nda_text: venture.ndaText });
    const upload = useForm<{ file: File | null; folder_id: number; checklist_item: string }>({ file: null, folder_id: 0, checklist_item: '' });
    const [openViews, setOpenViews] = useState<number | null>(null);

    const send = (folderId: number, el: HTMLInputElement, checklistItem = '') => {
        const file = el.files?.[0];
        if (!file) return;
        upload.transform(() => ({ file, folder_id: folderId, checklist_item: checklistItem }));
        upload.post(route('ventures.documents.store', venture.slug), { forceFormData: true, preserveScroll: true, onFinish: () => (el.value = '') });
    };
    const folderByName = (name: string) => folders.find((f) => f.name === name) ?? folders[0];
    const accept = limits.extensions.map((x) => `.${x}`).join(',');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: venture.name, href: `/ventures/${venture.slug}/data-room` },
            ]}
        >
            <Head title={`Data room · ${venture.name}`} />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Data room"
                    title={venture.name}
                    description="Private documents for investors. You see who opened what, and when."
                />
                <VentureTabs slug={venture.slug} current="data-room" />
                <InputError message={upload.errors.file ?? upload.errors.folder_id ?? errors.folder} />
                <div className="grid gap-6 lg:grid-cols-[1fr_320px]">
                    <div className="space-y-4">
                        {folders.map((f) => (
                            <section key={f.id} className="rounded-xl border" aria-label={f.name}>
                                <div className="flex items-center gap-2 border-b px-3 py-2">
                                    <h2 className="flex-1 font-medium">{f.name}</h2>
                                    <label className="hover:bg-muted inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md px-3 text-sm font-medium">
                                        <Upload className="size-4" aria-hidden /> Upload
                                        <input
                                            type="file"
                                            className="sr-only"
                                            accept={accept}
                                            aria-label={`Upload to ${f.name}`}
                                            onChange={(e) => send(f.id, e.target)}
                                        />
                                    </label>
                                    {!f.isDefault && (
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Remove folder ${f.name}`}
                                            onClick={() => router.delete(route('ventures.folders.destroy', [venture.slug, f.id]), opts)}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    )}
                                </div>
                                {f.documents.length === 0 ? (
                                    <p className="text-muted-foreground px-3 py-3 text-sm">No files yet.</p>
                                ) : (
                                    <ul className="divide-y">
                                        {f.documents.map((d) => (
                                            <li key={d.id} className="px-3 py-2 text-sm">
                                                <div className="flex items-center gap-2">
                                                    <span className="min-w-0 flex-1 truncate">{d.name}</span>
                                                    <span className="text-muted-foreground hidden text-xs sm:inline">{fileSize(d.size)}</span>
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        aria-expanded={openViews === d.id}
                                                        onClick={() => setOpenViews(openViews === d.id ? null : d.id)}
                                                    >
                                                        <Eye className="size-4" /> {d.views.length}
                                                    </Button>
                                                    <Button asChild size="icon" variant="ghost" aria-label={`Download ${d.name}`}>
                                                        <a href={d.url}>
                                                            <Download className="size-4" />
                                                        </a>
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label={`Delete ${d.name}`}
                                                        onClick={async () =>
                                                            (await askConfirm(`Delete ${d.name}?`, { destructive: true })) &&
                                                            router.delete(route('ventures.documents.destroy', d.id), opts)
                                                        }
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </div>
                                                {openViews === d.id && (
                                                    <ul className="bg-surface mt-2 space-y-1 rounded-md p-2 text-xs">
                                                        {d.views.length === 0 ? (
                                                            <li className="text-muted-foreground">Nobody else has opened this yet.</li>
                                                        ) : (
                                                            d.views.map((v, i) => (
                                                                <li key={i} title={v.at}>
                                                                    <span className="font-medium">{v.name}</span> · {v.ago}
                                                                </li>
                                                            ))
                                                        )}
                                                    </ul>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        ))}
                        <form
                            className="flex gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                folderForm.post(route('ventures.folders.store', venture.slug), { ...opts, onSuccess: () => folderForm.reset() });
                            }}
                        >
                            <Input
                                aria-label="New folder name"
                                placeholder="New folder name"
                                value={folderForm.data.name}
                                onChange={(e) => folderForm.setData('name', e.target.value)}
                            />
                            <Button type="submit" variant="outline" disabled={!folderForm.data.name}>
                                <FolderPlus className="size-4" /> Add folder
                            </Button>
                        </form>
                        <InputError message={folderForm.errors.name} />
                    </div>
                    <aside className="space-y-4">
                        {/* QA GE-006 The view log across the whole data room, so it is visible before anyone opens a document. */}
                        <section className="bg-card space-y-3 rounded-xl border p-4" aria-labelledby="views-h">
                            <h2 id="views-h" className="font-semibold">
                                Who opened what
                            </h2>
                            {recentViews.length === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    Nobody has opened a document yet. Each time an investor opens one, their name and the time appear here and on the
                                    document.
                                </p>
                            ) : (
                                <ul className="space-y-2 text-sm">
                                    {recentViews.map((v, i) => (
                                        <li key={i}>
                                            <span className="font-medium">{v.name}</span> opened {v.document}{' '}
                                            <time className="text-muted-foreground text-xs" dateTime={v.at}>
                                                {v.ago}
                                            </time>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <section className="bg-card space-y-3 rounded-xl border p-4" aria-labelledby="checklist-h">
                            <h2 id="checklist-h" className="font-semibold">
                                Required documents
                            </h2>
                            <ProgressBar
                                value={checklist.total ? Math.round((checklist.done / checklist.total) * 100) : 0}
                                label={`${checklist.done} of ${checklist.total}`}
                                showValue
                            />
                            <ul className="space-y-2 text-sm">
                                {checklist.items.map((i) => (
                                    <li key={i.key} className="flex gap-2">
                                        {i.done ? (
                                            <CheckCircle2 className="text-primary mt-0.5 size-4 shrink-0" aria-label="Uploaded" />
                                        ) : (
                                            <Circle className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-label="Missing" />
                                        )}
                                        <div className="min-w-0 flex-1">
                                            <p className={i.done ? '' : 'font-medium'}>{i.label}</p>
                                            {!i.done && (
                                                <>
                                                    <p className="text-muted-foreground text-xs">{i.hint}</p>
                                                    <label className="text-primary inline-flex min-h-9 cursor-pointer items-center text-xs font-medium underline">
                                                        Upload to {i.folder}
                                                        <input
                                                            type="file"
                                                            className="sr-only"
                                                            accept={accept}
                                                            aria-label={`Upload ${i.label}`}
                                                            onChange={(e) => send(folderByName(i.folder).id, e.target, i.key)}
                                                        />
                                                    </label>
                                                </>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </section>
                        <section className="bg-card space-y-3 rounded-xl border p-4" aria-labelledby="nda-h">
                            <h2 id="nda-h" className="flex items-center justify-between font-semibold">
                                NDA {venture.ndaRequired && <Badge variant="success">On</Badge>}
                            </h2>
                            <label className="flex min-h-11 items-center gap-3 text-sm">
                                <Checkbox
                                    checked={nda.data.nda_required}
                                    onCheckedChange={(v) => nda.setData('nda_required', v === true)}
                                    aria-label="Require NDA"
                                />
                                Investors must accept an NDA before opening files
                            </label>
                            {nda.data.nda_required && (
                                <Textarea
                                    rows={6}
                                    aria-label="NDA text"
                                    value={nda.data.nda_text}
                                    onChange={(e) => nda.setData('nda_text', e.target.value)}
                                />
                            )}
                            <InputError message={nda.errors.nda_text} />
                            <Button size="sm" onClick={() => nda.patch(route('ventures.nda.update', venture.slug), opts)} disabled={nda.processing}>
                                Save NDA setting
                            </Button>
                        </section>
                        {agreements.length > 0 && (
                            <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                                <h2 className="font-semibold">Signed agreements</h2>
                                <ul className="space-y-1">
                                    {agreements.map((a) => (
                                        <li key={a.id}>
                                            <a className="text-primary underline" href={`/documents/legal/${a.id}`}>
                                                {a.title}
                                            </a>
                                            {a.signedOn && <span className="text-muted-foreground"> · {a.signedOn}</span>}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
