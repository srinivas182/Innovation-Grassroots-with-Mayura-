import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { type PrototypeStep } from '@/components/ventures/listing-card';
import AppLayout from '@/layouts/app-layout';

type Row = PrototypeStep & { venture: string; slug: string | null };

function Decide({ row }: { row: Row }) {
    const form = useForm({ decision: row.verified ? 'unverify' : 'verify', note: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('ventures.admin.prototypes.verify', row.id), { preserveScroll: true, onSuccess: () => form.reset('note') });
    };
    return (
        <form onSubmit={submit} className="flex flex-wrap items-start gap-2">
            <div className="min-w-56 flex-1">
                <Input
                    aria-label={`What you checked for ${row.venture}`}
                    placeholder={row.verified ? 'Why remove the verification?' : 'What you checked, for example: saw it working on a call'}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
                <InputError message={form.errors.note} />
            </div>
            <Button type="submit" size="sm" variant={row.verified ? 'outline' : 'default'} disabled={form.processing}>
                {row.verified ? 'Remove verification' : 'Mark verified'}
            </Button>
        </form>
    );
}

/** S19.1 Staff check prototype evidence before it shows as verified on the venture passport. */
export default function Prototypes({ evidence }: { evidence: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Prototypes', href: '/admin/prototypes' }]}>
            <Head title="Prototypes" />
            <div className="space-y-4 p-4 md:p-6">
                <PageHeader
                    title="Prototypes"
                    description="Founders add a step each time their prototype moves forward. Check it (a video call, a site visit, user feedback) before you mark it verified: investors rely on the badge."
                />
                {evidence.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Nothing yet.</p>
                ) : (
                    <ul className="space-y-3">
                        {evidence.map((row) => (
                            <li key={row.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    {row.slug ? (
                                        <Link href={`/ventures/${row.slug}/preview`} className="font-semibold hover:underline">
                                            {row.venture}
                                        </Link>
                                    ) : (
                                        <span className="font-semibold">{row.venture} (team, no venture yet)</span>
                                    )}
                                    <Badge variant="neutral">
                                        Level {row.level}: {row.label}
                                    </Badge>
                                    <Badge variant={row.verified ? 'success' : 'warning'}>
                                        {row.verified ? `Verified ${row.verifiedOn}` : 'Not checked'}
                                    </Badge>
                                    <span className="text-muted-foreground text-xs">Added {row.date}</span>
                                </div>
                                {row.usersTested > 0 && <p className="text-muted-foreground text-xs">Tested with {row.usersTested} people</p>}
                                <p>{row.summary}</p>
                                {row.mediaUrl && (
                                    <a href={row.mediaUrl} target="_blank" rel="noopener noreferrer" className="text-primary text-xs underline">
                                        Open the photo or video
                                    </a>
                                )}
                                {row.note && <p className="text-muted-foreground text-xs">Note: {row.note}</p>}
                                <Decide row={row} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
