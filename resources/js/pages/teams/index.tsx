import { Head, Link, useForm } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { TeamFields, type TeamForm, type TeamOptions } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';

interface Props {
    teams: { slug: string; name: string; members: number; role: string | null; mentor: string | null }[];
    options: TeamOptions;
    code: string | null;
}

export default function Teams({ teams, options, code }: Props) {
    const create = useForm<TeamForm>({ name: '', description: '', sector: '', province: '', stage: '', languages: [] });
    const join = useForm({ code: code ?? '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        create.post(route('mentorship.teams.store'));
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Teams', href: '/teams' }]}>
            <Head title="Teams" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader title="Your teams" description="Work alone or with up to seven others. Your team applies to mentors together." />
                <form
                    className="bg-card flex flex-wrap items-end gap-2 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        join.post(route('mentorship.teams.join'));
                    }}
                >
                    <div className="grid flex-1 gap-1.5">
                        <label htmlFor="code" className="text-sm font-medium">
                            Have an invite code?
                        </label>
                        <Input
                            id="code"
                            maxLength={6}
                            className="font-mono tracking-widest uppercase"
                            placeholder="ABC123"
                            value={join.data.code}
                            onChange={(e) => join.setData('code', e.target.value.toUpperCase())}
                        />
                    </div>
                    <Button type="submit" variant="outline" disabled={join.data.code.length !== 6 || join.processing}>
                        Join team
                    </Button>
                    <InputError message={join.errors.code} className="w-full" />
                </form>
                {teams.length === 0 ? (
                    <EmptyState icon={Users} title="No team yet" description="Create a team below, or join one with a code from your team lead." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {teams.map((t) => (
                            <li key={t.slug}>
                                <Link href={route('mentorship.teams.show', t.slug)} className="hover:bg-muted flex items-center gap-3 p-4">
                                    <span className="flex-1">
                                        <span className="block font-medium">{t.name}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {plural(t.members, 'member')} · {t.mentor ? `Mentor: ${t.mentor}` : 'No mentor yet'}
                                        </span>
                                    </span>
                                    {t.role === 'lead' && <Badge variant="info">Lead</Badge>}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <form onSubmit={submit} className="bg-card space-y-4 rounded-xl border p-4 md:p-6">
                    <h2 className="font-semibold">Create a team</h2>
                    <TeamFields data={create.data} set={(k, v) => create.setData(k, v)} errors={create.errors} options={options} />
                    <Button type="submit" disabled={create.processing}>
                        Create team
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
