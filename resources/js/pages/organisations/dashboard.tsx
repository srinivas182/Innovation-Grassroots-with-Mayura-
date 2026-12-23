import { type Briefing, DashboardBriefing } from '@/components/ai/dashboard-briefing';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { type Licence, LicencePicker, type Option, selectClass, zar } from '@/components/organisations/licences';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';
import { type SharedData } from '@/types';

interface Organisation {
    slug: string;
    name: string;
    tagline: string | null;
    about: string | null;
    registration_number: string | null;
    province: string | null;
    website: string | null;
    contact_email: string | null;
    licence: string;
    licence_status: string;
    type: string;
    typeLabel: string;
    verified: boolean;
    logoUrl: string | null;
}
interface Programme {
    id: number;
    name: string;
    description: string | null;
    published: boolean;
    cohorts: { id: number; name: string; startsOn: string | null; participants: number }[];
}
interface Props {
    briefing: Briefing | null;
    organisation: Organisation;
    licence: Licence & { key: string };
    stats: Record<'programmes' | 'cohorts' | 'participants' | 'joined' | 'teams' | 'mentored', number>;
    programmes: Programme[];
    admins: { id: number; name: string; email: string }[];
    types: Option[];
    provinces: Option[];
    licences: Record<string, Licence>;
}
type DetailsForm = {
    name: string;
    type: string;
    registration_number: string;
    province: string;
    website: string;
    contact_email: string;
    tagline: string;
    about: string;
    licence: string;
    logo: File | null;
};

function NewCohort({ programmeId }: { programmeId: number }) {
    const form = useForm({ name: '', starts_on: '', ends_on: '' });
    return (
        <form
            className="grid gap-2 sm:grid-cols-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('ecosystem.cohorts.store', programmeId));
            }}
        >
            <Input
                aria-label="Cohort name"
                placeholder="Cohort, e.g. 2027 intake"
                value={form.data.name}
                onChange={(e) => form.setData('name', e.target.value)}
            />
            <DateInput aria-label="Starts" value={form.data.starts_on} onValue={(v) => form.setData('starts_on', v)} />
            <DateInput aria-label="Ends" value={form.data.ends_on} onValue={(v) => form.setData('ends_on', v)} />
            <Button type="submit" variant="outline" disabled={!form.data.name}>
                Add cohort
            </Button>
            <InputError message={form.errors.name ?? form.errors.ends_on} />
        </form>
    );
}

export default function OrganisationDashboard({ organisation: o, licence, stats, programmes, admins, types, provinces, licences, briefing }: Props) {
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState(false);
    const details = useForm<DetailsForm>({
        name: o.name,
        type: o.type,
        registration_number: o.registration_number ?? '',
        province: o.province ?? '',
        website: o.website ?? '',
        contact_email: o.contact_email ?? '',
        tagline: o.tagline ?? '',
        about: o.about ?? '',
        licence: o.licence,
        logo: null,
    });
    const programme = useForm({ name: '', description: '', published: true });
    const admin = useForm({ email: '' });
    const saveDetails: FormEventHandler = (e) => {
        e.preventDefault();
        details.post(route('ecosystem.organisations.update', o.slug), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Organisations', href: '/organisations' },
                { title: o.name, href: `/organisations/${o.slug}` },
            ]}
        >
            <Head title={o.name} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={o.typeLabel}
                    title={o.name}
                    description={o.tagline ?? undefined}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <a href={`/o/${o.slug}`} target="_blank" rel="noopener noreferrer">
                                    <ExternalLink className="size-4" /> Public page
                                </a>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={`/organisations/${o.slug}/challenges`}>Challenges</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={`/organisations/${o.slug}/pilots`}>Pilots</Link>
                            </Button>
                            {o.type === 'campus_chapter' && (
                                <Button asChild variant="outline">
                                    <Link href={`/organisations/${o.slug}/chapter`}>Chapter and leaderboard</Link>
                                </Button>
                            )}
                            <Button asChild variant="outline">
                                <Link href={`/organisations/${o.slug}/mentors`}>Our mentors</Link>
                            </Button>
                            {['corporate', 'esd_programme', 'municipality'].includes(o.type) && (
                                <Button asChild variant="outline">
                                    <Link href={`/organisations/${o.slug}/esd`}>ESD and B-BBEE report</Link>
                                </Button>
                            )}
                            <Button asChild variant="outline">
                                <Link href={`/organisations/${o.slug}/demographics`}>Demographics</Link>
                            </Button>
                            {['community_hub', 'maker_space', 'living_lab'].includes(o.type) && (
                                <Button asChild variant="outline">
                                    <Link href={`/organisations/${o.slug}/assist`}>Help someone sign up</Link>
                                </Button>
                            )}
                            <Button asChild variant="outline">
                                <Link href={`/organisations/${o.slug}/suppliers`}>Find suppliers</Link>
                            </Button>
                            <Button variant="outline" onClick={() => setEditing(!editing)}>
                                {editing ? 'Close' : 'Edit details'}
                            </Button>
                        </div>
                    }
                />
                {briefing && <DashboardBriefing context="organisation" briefing={briefing} title="Programme briefing (AI)" />}
                <div className="flex flex-wrap gap-2">
                    <Badge variant={o.verified ? 'success' : 'warning'}>{o.verified ? 'Verified' : 'Waiting for verification'}</Badge>
                    <Badge variant="info">
                        {licence.label} licence · {licence.price === null ? 'on quote' : `${zar(licence.price)}/year`}
                    </Badge>
                    {o.licence_status === 'active' && <Badge variant="success">Licence paid</Badge>}
                    {o.licence_status !== 'active' && licence.price !== null && (
                        <Button asChild size="sm">
                            <Link href={`/billing/checkout/${licence.plan ?? `organisation_${o.licence}`}?organisation=${o.slug}`}>Pay licence</Link>
                        </Button>
                    )}
                    {o.licence_status !== 'active' && licence.price === null && <Badge variant="neutral">Enterprise: we will send a quote</Badge>}
                </div>
                {flash?.status === 'organisation-saved' && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                {editing && (
                    <form onSubmit={saveDetails} className="bg-card space-y-4 rounded-xl border p-4">
                        <div className="grid items-start gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="name">Name</Label>
                                <Input id="name" value={details.data.name} onChange={(e) => details.setData('name', e.target.value)} />
                                <InputError message={details.errors.name} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="registration_number">CIPC or NPO number</Label>
                                <Input
                                    id="registration_number"
                                    value={details.data.registration_number}
                                    onChange={(e) => details.setData('registration_number', e.target.value)}
                                />
                                <InputError message={details.errors.registration_number} />
                            </div>
                            <select
                                aria-label="Type"
                                className={selectClass}
                                value={details.data.type}
                                onChange={(e) => details.setData('type', e.target.value)}
                            >
                                {types.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>
                            <select
                                aria-label="Province"
                                className={selectClass}
                                value={details.data.province}
                                onChange={(e) => details.setData('province', e.target.value)}
                            >
                                <option value="">National</option>
                                {provinces.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                            <Input
                                aria-label="Website"
                                type="url"
                                placeholder="Website"
                                value={details.data.website}
                                onChange={(e) => details.setData('website', e.target.value)}
                            />
                            <Input
                                aria-label="Contact email"
                                type="email"
                                placeholder="Contact email"
                                value={details.data.contact_email}
                                onChange={(e) => details.setData('contact_email', e.target.value)}
                            />
                        </div>
                        <Input
                            aria-label="Tagline"
                            placeholder="One-line description"
                            value={details.data.tagline}
                            onChange={(e) => details.setData('tagline', e.target.value)}
                        />
                        <Textarea aria-label="About" rows={3} value={details.data.about} onChange={(e) => details.setData('about', e.target.value)} />
                        <div className="grid gap-1.5">
                            <Label htmlFor="logo">Logo</Label>
                            {o.logoUrl && <img src={o.logoUrl} alt="" className="size-14 rounded-lg border object-contain" />}
                            <Input
                                id="logo"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                onChange={(e) => details.setData('logo', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={details.errors.logo} />
                        </div>
                        <LicencePicker licences={licences} value={details.data.licence} onChange={(v) => details.setData('licence', v)} />
                        <Button type="submit" disabled={details.processing}>
                            Save
                        </Button>
                    </form>
                )}
                <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
                    <StatTile label="Programmes" value={`${stats.programmes}${licence.programmes ? ` / ${licence.programmes}` : ''}`} />
                    <StatTile label="Cohorts" value={String(stats.cohorts)} />
                    <StatTile
                        label="Participants"
                        value={`${stats.participants}${licence.participants ? ` / ${licence.participants}` : ''}`}
                        hint={`${stats.joined} joined`}
                    />
                    <StatTile label="Teams" value={String(stats.teams)} />
                    <StatTile label="Teams with a mentor" value={String(stats.mentored)} />
                </div>
                <section className="space-y-3">
                    <h2 className="font-semibold">Programmes</h2>
                    {programmes.map((p) => (
                        <div key={p.id} className="bg-card space-y-3 rounded-xl border p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <h3 className="flex-1 font-medium">{p.name}</h3>
                                <Badge variant={p.published ? 'success' : 'neutral'}>{p.published ? 'On public page' : 'Hidden'}</Badge>
                            </div>
                            {p.description && <p className="text-muted-foreground text-sm">{p.description}</p>}
                            {p.cohorts.length > 0 && (
                                <ul className="divide-y rounded-lg border text-sm">
                                    {p.cohorts.map((c) => (
                                        <li key={c.id} className="flex items-center gap-2 p-3">
                                            <Link href={`/cohorts/${c.id}`} className="flex-1 font-medium hover:underline">
                                                {c.name}
                                            </Link>
                                            <span className="text-muted-foreground">
                                                {plural(c.participants, 'participant')}
                                                {c.startsOn && ` · starts ${c.startsOn}`}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <NewCohort programmeId={p.id} />
                        </div>
                    ))}
                    {licence.programmes !== null && stats.programmes >= licence.programmes ? (
                        <p className="bg-surface text-muted-foreground rounded-xl border p-4 text-sm">
                            Your {licence.label} licence includes {licence.programmes} programme(s). Choose a bigger licence under Edit details to add
                            more.
                        </p>
                    ) : (
                        <form
                            className="bg-surface space-y-2 rounded-xl border p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                programme.post(route('ecosystem.programmes.store', o.slug), {
                                    preserveScroll: true,
                                    onSuccess: () => programme.reset(),
                                });
                            }}
                        >
                            <Input
                                aria-label="Programme name"
                                placeholder="New programme, e.g. Youth Enterprise Bootcamp"
                                value={programme.data.name}
                                onChange={(e) => programme.setData('name', e.target.value)}
                            />
                            <Textarea
                                aria-label="Programme description"
                                rows={2}
                                placeholder="Short description"
                                value={programme.data.description}
                                onChange={(e) => programme.setData('description', e.target.value)}
                            />
                            <InputError message={programme.errors.name ?? errors.programme} />
                            <Button type="submit" disabled={!programme.data.name}>
                                Add programme
                            </Button>
                        </form>
                    )}
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">Administrators</h2>
                    <ul className="divide-y rounded-xl border text-sm">
                        {admins.map((a) => (
                            <li key={a.id} className="p-3">
                                {a.name} <span className="text-muted-foreground">{a.email}</span>
                            </li>
                        ))}
                    </ul>
                    <form
                        className="flex flex-wrap gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            admin.post(route('ecosystem.organisations.admins', o.slug), { preserveScroll: true, onSuccess: () => admin.reset() });
                        }}
                    >
                        <Input
                            aria-label="Email of new administrator"
                            className="max-w-xs"
                            type="email"
                            placeholder="Email"
                            value={admin.data.email}
                            onChange={(e) => admin.setData('email', e.target.value)}
                        />
                        <Button type="submit" variant="outline">
                            Add administrator
                        </Button>
                    </form>
                    <InputError message={admin.errors.email} />
                </section>
            </div>
        </AppLayout>
    );
}
