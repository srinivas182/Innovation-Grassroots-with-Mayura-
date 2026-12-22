import { Head, Link, useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { type Licence, LicencePicker, type Option, selectClass } from '@/components/organisations/licences';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

type OrgRow = { slug: string; name: string; type: string; verified: boolean; role: string | null; href: string };
type RegisterForm = {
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

export default function Organisations({
    organisations,
    types,
    provinces,
    licences,
}: {
    organisations: OrgRow[];
    types: Option[];
    provinces: Option[];
    licences: Record<string, Licence>;
}) {
    const form = useForm<RegisterForm>({
        name: '',
        type: types[0]?.value ?? '',
        registration_number: '',
        province: '',
        website: '',
        contact_email: '',
        tagline: '',
        about: '',
        licence: 'starter',
        logo: null,
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('ecosystem.organisations.store'), { forceFormData: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Organisations', href: '/organisations' }]}>
            <Head title="Organisations" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Partners"
                    title="Your organisations"
                    description="Incubators, universities, TVET colleges, schools, NGOs, SETAs and corporates run programmes and cohorts here."
                />
                {organisations.length > 0 && (
                    <ul className="divide-y rounded-xl border">
                        {organisations.map((o) => (
                            <li key={o.slug} className="flex flex-wrap items-center gap-2 p-4 text-sm">
                                <Building2 className="text-muted-foreground size-4" />
                                <Link href={o.href} className="flex-1 font-medium hover:underline">
                                    {o.name}
                                </Link>
                                <span className="text-muted-foreground">{o.type}</span>
                                <Badge variant={o.verified ? 'success' : 'warning'}>{o.verified ? 'Verified' : 'Waiting for verification'}</Badge>
                            </li>
                        ))}
                    </ul>
                )}
                <form onSubmit={submit} className="bg-card space-y-4 rounded-xl border p-4 md:p-6">
                    <h2 className="font-semibold">Register an organisation</h2>
                    <div className="grid gap-1.5">
                        <Label htmlFor="name">Organisation name</Label>
                        <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid items-start gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="type">Type</Label>
                            <select id="type" className={selectClass} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                                {types.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="province">Province</Label>
                            <select
                                id="province"
                                className={selectClass}
                                value={form.data.province}
                                onChange={(e) => form.setData('province', e.target.value)}
                            >
                                <option value="">National</option>
                                {provinces.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="registration_number">CIPC or NPO number</Label>
                        <Input
                            id="registration_number"
                            placeholder="2021/123456/07 or 123-456 NPO"
                            value={form.data.registration_number}
                            onChange={(e) => form.setData('registration_number', e.target.value)}
                        />
                        <p className="text-muted-foreground text-xs">Our team checks this before your page goes public.</p>
                        <InputError message={form.errors.registration_number} />
                    </div>
                    <div className="grid items-start gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="website">Website</Label>
                            <Input
                                id="website"
                                type="url"
                                placeholder="https://"
                                value={form.data.website}
                                onChange={(e) => form.setData('website', e.target.value)}
                            />
                            <InputError message={form.errors.website} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="contact_email">Contact email</Label>
                            <Input
                                id="contact_email"
                                type="email"
                                value={form.data.contact_email}
                                onChange={(e) => form.setData('contact_email', e.target.value)}
                            />
                            <InputError message={form.errors.contact_email} />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="tagline">One-line description</Label>
                        <Input id="tagline" value={form.data.tagline} onChange={(e) => form.setData('tagline', e.target.value)} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="about">About</Label>
                        <Textarea id="about" rows={3} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="logo">Logo (PNG, JPG or WebP, up to 2 MB)</Label>
                        <Input
                            id="logo"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            onChange={(e) => form.setData('logo', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={form.errors.logo} />
                    </div>
                    <div className="space-y-2">
                        <Label>Licence</Label>
                        <LicencePicker licences={licences} value={form.data.licence} onChange={(v) => form.setData('licence', v)} />
                        <p className="text-muted-foreground text-xs">
                            We send an invoice after verification. You can set up programmes straight away.
                        </p>
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Register
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
