import { Head, Link, router } from '@inertiajs/react';
import { Wrench } from 'lucide-react';

import { ProviderCard, type ProviderCardData } from '@/components/providers/provider-card';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { Pager, type Paginated } from '@/components/ui/pager';
import AppLayout from '@/layouts/app-layout';

interface Props {
    providers: Paginated<ProviderCardData>;
    filters: { specialism?: string; province?: string };
    options: { specialisms: Record<string, string>; provinces: { value: string; label: string }[] };
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S6-D1 Service-provider marketplace. */
export default function Providers({ providers, filters, options }: Props) {
    const filter = (key: string, value: string) => {
        const next: Record<string, string> = { ...filters, [key]: value };
        if (!value) delete next[key];
        router.get('/providers', next, { preserveState: true, preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Service providers', href: '/providers' }]}>
            <Head title="Service providers" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Services"
                    title="Get help from checked specialists"
                    description="Accountants, lawyers, designers and more. Our team checks each provider's registration or membership."
                    actions={
                        <div className="flex gap-2">
                            <Button asChild variant="outline">
                                <Link href="/quotes">My quotes</Link>
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href="/provider">Offer your services</Link>
                            </Button>
                        </div>
                    }
                />
                <div className="grid gap-3 sm:grid-cols-2">
                    <select
                        className={selectClass}
                        value={filters.specialism ?? ''}
                        onChange={(e) => filter('specialism', e.target.value)}
                        aria-label="Specialism"
                    >
                        <option value="">All specialisms</option>
                        {Object.entries(options.specialisms).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                    <select
                        className={selectClass}
                        value={filters.province ?? ''}
                        onChange={(e) => filter('province', e.target.value)}
                        aria-label="Province"
                    >
                        <option value="">Any province</option>
                        {options.provinces.map((p) => (
                            <option key={p.value} value={p.value}>
                                {p.label}
                            </option>
                        ))}
                    </select>
                </div>
                {providers.data.length === 0 ? (
                    <EmptyState icon={Wrench} title="No providers match" description="Try another specialism or province." />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {providers.data.map((p) => (
                            <ProviderCard key={p.slug} provider={p} specialisms={options.specialisms} />
                        ))}
                    </div>
                )}
                <Pager page={providers} />
            </div>
        </AppLayout>
    );
}
