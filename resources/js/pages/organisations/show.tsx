import { Head } from '@inertiajs/react';
import { BadgeCheck, Globe, Mail, MapPin } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import PublicLayout from '@/layouts/public-layout';
import { label } from '@/lib/labels';

interface Props {
    organisation: {
        name: string;
        tagline: string | null;
        about: string | null;
        province: string | null;
        website: string | null;
        contact_email: string | null;
        typeLabel: string;
        logoUrl: string | null;
        verified: boolean;
    };
    programmes: { name: string; description: string | null }[];
}

/** SO-03 Branded public page for a verified organisation. */
export default function OrganisationPage({ organisation: o, programmes }: Props) {
    return (
        <PublicLayout>
            <Head title={o.name} />
            <article className="mx-auto max-w-3xl space-y-8 px-4 py-10 md:py-14">
                {!o.verified && <Badge variant="warning">Preview: this page goes public once our team verifies the organisation</Badge>}
                <header className="flex flex-wrap items-center gap-4">
                    {o.logoUrl && <img src={o.logoUrl} alt={`${o.name} logo`} className="size-20 rounded-xl border bg-white object-contain p-2" />}
                    <div>
                        <p className="text-muted-foreground text-sm">{o.typeLabel}</p>
                        <h1 className="font-display flex items-center gap-2 text-4xl font-semibold">
                            {o.name}
                            {o.verified && <BadgeCheck className="text-emerald size-7" aria-label="Verified organisation" />}
                        </h1>
                        {o.tagline && <p className="mt-1 text-lg">{o.tagline}</p>}
                    </div>
                </header>
                <ul className="text-muted-foreground flex flex-wrap gap-4 text-sm">
                    {o.province && (
                        <li className="flex items-center gap-1">
                            <MapPin className="size-4" /> {label(o.province)}
                        </li>
                    )}
                    {o.website && (
                        <li className="flex items-center gap-1">
                            <Globe className="size-4" />
                            <a href={o.website} rel="noopener noreferrer nofollow" target="_blank" className="hover:underline">
                                {o.website.replace(/^https?:\/\//, '')}
                            </a>
                        </li>
                    )}
                    {o.contact_email && (
                        <li className="flex items-center gap-1">
                            <Mail className="size-4" />
                            <a href={`mailto:${o.contact_email}`} className="hover:underline">
                                {o.contact_email}
                            </a>
                        </li>
                    )}
                </ul>
                {o.about && <p className="leading-relaxed whitespace-pre-line">{o.about}</p>}
                {programmes.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="font-display text-2xl font-semibold">Programmes</h2>
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {programmes.map((p) => (
                                <li key={p.name} className="bg-card rounded-xl border p-4">
                                    <h3 className="font-semibold">{p.name}</h3>
                                    {p.description && <p className="text-muted-foreground mt-1 text-sm">{p.description}</p>}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </article>
        </PublicLayout>
    );
}
