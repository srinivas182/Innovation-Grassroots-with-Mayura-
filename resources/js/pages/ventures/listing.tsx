import { Head, Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { type Listing, ListingCard } from '@/components/ventures/listing-card';
import AppLayout from '@/layouts/app-layout';

/** FO-08 Live listing preview. */
export default function ListingPreview({ listing, preview, slug }: { listing: Listing; preview: boolean; slug: string }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: listing.name, href: `/ventures/${slug}/pitch` },
                { title: 'Preview', href: `/ventures/${slug}/preview` },
            ]}
        >
            <Head title={`Preview · ${listing.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                {preview && (
                    <div className="flex flex-wrap items-center gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        <span className="flex-1">Preview: this is how verified investors will see your pitch once it passes due diligence.</span>
                        <Button asChild size="sm" variant="outline">
                            <Link href={`/ventures/${slug}/pitch`}>Edit pitch</Link>
                        </Button>
                    </div>
                )}
                <ListingCard listing={listing} />
            </div>
        </AppLayout>
    );
}
