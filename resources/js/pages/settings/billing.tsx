import { Head } from '@inertiajs/react';
import { CreditCard } from 'lucide-react';

import HeadingSmall from '@/components/heading-small';
import { EmptyState } from '@/components/ui/empty-state';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

export default function Billing() {
    return (
        <AppLayout breadcrumbs={[{ title: 'Billing', href: '/settings/billing' }]}>
            <Head title="Billing" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Billing" description="Plans, invoices and payment methods." />
                    <EmptyState
                        icon={CreditCard}
                        title="You're on the free plan"
                        description="Learning, mentoring and pitching are free for students and founders. Paid plans open later."
                    />
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
