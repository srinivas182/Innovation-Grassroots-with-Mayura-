import { Head } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

import TextLink from '@/components/text-link';
import AuthLayout from '@/layouts/auth-layout';

export default function PendingGuardian() {
    return (
        <AuthLayout
            title="Waiting for your parent or guardian"
            description="Your account is ready. A parent or guardian needs to agree before you can start."
        >
            <Head title="Guardian consent" />
            <div className="bg-muted/50 flex flex-col items-center gap-3 rounded-xl p-6 text-center">
                <ShieldCheck className="text-primary size-10" aria-hidden />
                <p className="text-sm">
                    This keeps young people safe on the platform. Your school, campus ambassador or our support team can help your guardian complete
                    the consent. We will message you on WhatsApp as soon as it is done.
                </p>
            </div>
            <TextLink href={route('logout')} method="post" as="button" className="mx-auto text-sm">
                Log out
            </TextLink>
        </AuthLayout>
    );
}
