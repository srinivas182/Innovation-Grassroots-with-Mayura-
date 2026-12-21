import { Head, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Eye, EyeOff, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';
import { cn } from '@/lib/utils';

interface IndustryRow {
    id: number;
    slug: string;
    name: string;
    active: boolean;
    used: number;
}

/** S25 Part A HQ's list of industries that mentors, investors, students and idea buyers choose from. */
export default function Industries({ industries }: { industries: IndustryRow[] }) {
    const add = useForm({ name: '' });
    const [editing, setEditing] = useState<number | null>(null);
    const [name, setName] = useState('');
    const [error, setError] = useState<string | undefined>();

    const patch = (row: IndustryRow, data: Record<string, unknown>, after?: () => void) =>
        router.patch(`/admin/industries/${row.id}`, data as never, {
            preserveScroll: true,
            onSuccess: () => after?.(),
            onError: (e) => setError(e.name),
        });

    const shown = industries.filter((i) => i.active).length;

    return (
        <AppLayout breadcrumbs={[{ title: 'Industries', href: '/admin/industries' }]}>
            <Head title="Industries" />
            <div className="mx-auto max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Industries"
                    description={`The list people choose from when they sign up, apply to mentor, invest or post an idea. ${shown} shown of ${industries.length}. Hiding an industry keeps it on older records but stops new choices.`}
                />

                <form
                    className="flex flex-wrap items-start gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        add.post('/admin/industries', { preserveScroll: true, onSuccess: () => add.reset() });
                    }}
                >
                    <div className="min-w-60 flex-1">
                        <Input
                            aria-label="New industry name"
                            placeholder="Add an industry, for example Aquaculture"
                            value={add.data.name}
                            onChange={(e) => add.setData('name', e.target.value)}
                        />
                        <InputError message={add.errors.name} />
                    </div>
                    <Button type="submit" disabled={add.processing || add.data.name.trim() === ''}>
                        <Plus className="size-4" aria-hidden /> Add
                    </Button>
                </form>

                <ul className="divide-y rounded-xl border">
                    {industries.map((row, i) => (
                        <li key={row.id} className={cn('flex flex-wrap items-center gap-3 p-3', !row.active && 'bg-muted/40')}>
                            {editing === row.id ? (
                                <form
                                    className="flex flex-1 flex-wrap items-start gap-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        patch(row, { name }, () => setEditing(null));
                                    }}
                                >
                                    <div className="min-w-48 flex-1">
                                        <Input
                                            aria-label={`New name for ${row.name}`}
                                            value={name}
                                            onChange={(e) => setName(e.target.value)}
                                            autoFocus
                                        />
                                        <InputError message={error} />
                                    </div>
                                    <Button type="submit" size="sm">
                                        Save
                                    </Button>
                                    <Button type="button" size="sm" variant="ghost" onClick={() => setEditing(null)}>
                                        Cancel
                                    </Button>
                                </form>
                            ) : (
                                <>
                                    <div className="min-w-0 flex-1">
                                        <p className={cn('font-medium', !row.active && 'text-muted-foreground')}>{row.name}</p>
                                        <p className="text-muted-foreground text-xs">
                                            {row.used > 0 ? `Used by ${plural(row.used, 'record')}` : 'Not used yet'}
                                        </p>
                                    </div>
                                    {!row.active && <Badge variant="neutral">Hidden</Badge>}
                                    <div className="flex items-center gap-1">
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Move ${row.name} up`}
                                            disabled={i === 0}
                                            onClick={() => patch(row, { move: 'up' })}
                                        >
                                            <ArrowUp className="size-4" aria-hidden />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Move ${row.name} down`}
                                            disabled={i === industries.length - 1}
                                            onClick={() => patch(row, { move: 'down' })}
                                        >
                                            <ArrowDown className="size-4" aria-hidden />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Rename ${row.name}`}
                                            onClick={() => {
                                                setEditing(row.id);
                                                setName(row.name);
                                                setError(undefined);
                                            }}
                                        >
                                            <Pencil className="size-4" aria-hidden />
                                        </Button>
                                        <Button size="sm" variant="outline" onClick={() => patch(row, { active: !row.active })}>
                                            {row.active ? <EyeOff className="size-4" aria-hidden /> : <Eye className="size-4" aria-hidden />}
                                            {row.active ? 'Hide' : 'Show'}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
