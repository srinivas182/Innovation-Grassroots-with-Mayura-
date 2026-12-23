import { Head, useForm } from '@inertiajs/react';
import { AlertTriangle, BadgeCheck, CheckCircle2, Circle } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';

interface Item {
    kind: string;
    label: string;
    hint: string;
    referenceLabel: string | null;
    expires: boolean;
    reference: string | null;
    bbbeeLevel: number | null;
    issuedOn: string | null;
    expiresOn: string | null;
    documentId: number | null;
    fileName: string | null;
    state: 'missing' | 'expired' | 'expiring' | 'current';
}

interface Props {
    venture: { slug: string; name: string; registered: boolean };
    readiness: { ready: boolean; done: number; total: number; expiringSoon: { label: string; expiresOn: string }[]; items: Item[] };
    links: Record<string, string>;
    limits: { maxMb: number };
}

const states: Record<Item['state'], { text: string; variant: 'success' | 'warning' | 'danger' | 'neutral' }> = {
    current: { text: 'Current', variant: 'success' },
    expiring: { text: 'Expires soon', variant: 'warning' },
    expired: { text: 'Expired', variant: 'danger' },
    missing: { text: 'Missing', variant: 'neutral' },
};

function ItemForm({ slug, item, link }: { slug: string; item: Item; link?: string }) {
    const form = useForm<{ file: File | null; reference: string; bbbee_level: string; issued_on: string; expires_on: string }>({
        file: null,
        reference: item.reference ?? '',
        bbbee_level: item.bbbeeLevel ? String(item.bbbeeLevel) : '',
        issued_on: item.issuedOn ?? '',
        expires_on: item.expiresOn ?? '',
    });
    const Icon = item.state === 'current' || item.state === 'expiring' ? CheckCircle2 : item.state === 'expired' ? AlertTriangle : Circle;

    return (
        <article className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Icon className="size-4" />
                <h2 className="flex-1 font-semibold">{item.label}</h2>
                <Badge variant={states[item.state].variant}>{states[item.state].text}</Badge>
            </div>
            <p className="text-muted-foreground">{item.hint}</p>
            {item.fileName && link && (
                <p>
                    On file:{' '}
                    <a className="underline" href={link}>
                        {item.fileName}
                    </a>
                    {item.expiresOn && ` · expires ${item.expiresOn}`}
                </p>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                {item.referenceLabel && (
                    <label className="space-y-1">
                        <span>{item.referenceLabel}</span>
                        <Input value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} />
                        <InputError message={form.errors.reference} />
                    </label>
                )}
                {item.kind === 'bbbee' && (
                    <label className="space-y-1">
                        <span>B-BBEE level (1 to 8)</span>
                        <Input
                            type="number"
                            min={1}
                            max={8}
                            value={form.data.bbbee_level}
                            onChange={(e) => form.setData('bbbee_level', e.target.value)}
                        />
                        <InputError message={form.errors.bbbee_level} />
                    </label>
                )}
                <label className="space-y-1">
                    <span>Issued on (optional)</span>
                    <DateInput value={form.data.issued_on} onValue={(v) => form.setData('issued_on', v)} />
                    <InputError message={form.errors.issued_on} />
                </label>
                <label className="space-y-1">
                    <span>Expires on{item.expires ? '' : ' (optional)'}</span>
                    <DateInput value={form.data.expires_on} onValue={(v) => form.setData('expires_on', v)} />
                    <InputError message={form.errors.expires_on} />
                </label>
            </div>
            <label className="block space-y-1">
                <span>{item.documentId ? 'Replace the file (optional)' : 'File (PDF or picture)'}</span>
                <input
                    type="file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    className="file:bg-muted block w-full text-sm file:mr-3 file:rounded-md file:border file:px-3 file:py-1.5 file:text-sm"
                    onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                />
                <InputError message={form.errors.file} />
            </label>
            <Button
                size="sm"
                disabled={form.processing}
                onClick={() => form.post(route('ecosystem.supplier.store', [slug, item.kind]), { forceFormData: true, preserveScroll: true })}
            >
                Save
            </Button>
        </article>
    );
}

/** S5-D2 The founders' supplier pack, with the supplier-ready badge. */
export default function Supplier({ venture, readiness, links, limits }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: venture.name, href: `/ventures/${venture.slug}/pitch` },
                { title: 'Supplier pack', href: `/ventures/${venture.slug}/supplier` },
            ]}
        >
            <Head title={`Supplier pack · ${venture.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <VentureTabs slug={venture.slug} current="supplier" />
                <PageHeader
                    eyebrow="Supplier readiness"
                    title="Get ready to sell to corporates and government"
                    description={`Upload what buyers ask for. Files up to ${limits.maxMb} MB. Only your team and our staff can open them; organisations see the badge, your B-BBEE level and CSD number.`}
                />
                {readiness.ready ? (
                    <p className="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <BadgeCheck className="size-4" /> Supplier ready. The badge shows on your listing and in supplier searches. It goes away if a
                        document expires.
                    </p>
                ) : (
                    <p className="rounded-xl bg-sky-50 p-4 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                        {readiness.done} of {readiness.total} done. Finish every item to earn the supplier-ready badge.
                    </p>
                )}
                {readiness.expiringSoon.length > 0 && (
                    <p className="rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        Expiring soon: {readiness.expiringSoon.map((e) => `${e.label} (${e.expiresOn})`).join(', ')}. We remind you 30 and 7 days
                        before.
                    </p>
                )}
                {!venture.registered && (
                    <p className="text-muted-foreground text-sm">
                        Supplier packs are for registered businesses. Add your CIPC number in the venture details first.
                    </p>
                )}
                {readiness.items.map((item) => (
                    <ItemForm key={item.kind} slug={venture.slug} item={item} link={links[item.kind]} />
                ))}
            </div>
        </AppLayout>
    );
}
