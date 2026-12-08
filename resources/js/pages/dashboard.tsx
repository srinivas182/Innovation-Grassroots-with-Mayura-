import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import { VerifiedBadge } from '@/components/verified-badge';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

interface Props {
    nextStep: { title: string; description: string; href: string; action: string };
    profileProgress: number;
    checkinDay?: number | null;
}

export default function Dashboard({ nextStep, profileProgress, checkinDay }: Props) {
    const { auth } = usePage<SharedData>().props;
    const firstName = auth.user.name.split(' ')[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Welcome"
                    title={`Sawubona, ${firstName}`}
                    description="Here is the one thing to do next."
                    actions={auth.user.verified_at ? <VerifiedBadge /> : undefined}
                />

                {checkinDay ? (
                    <section aria-labelledby="checkin" className="flex flex-wrap items-center gap-3 rounded-xl border p-4">
                        <p id="checkin" className="flex-1 text-sm">
                            <strong>{checkinDay === 7 ? 'How is your first week going?' : 'One month in: how is it going?'}</strong> Three quick
                            questions help us improve the platform.
                        </p>
                        <Button asChild size="sm">
                            <Link href="/check-in">Answer</Link>
                        </Button>
                    </section>
                ) : null}

                <section aria-labelledby="next-step" className="bg-navy relative overflow-hidden rounded-2xl p-6 text-white md:p-8">
                    <div className="bg-emerald/30 absolute -top-16 -right-16 size-56 rounded-full blur-3xl" aria-hidden />
                    <p className="text-amber text-xs font-semibold tracking-wider uppercase">Next step</p>
                    <h2 id="next-step" className="mt-2 text-2xl font-semibold">
                        {nextStep.title}
                    </h2>
                    <p className="mt-2 max-w-xl text-sm text-white/80">{nextStep.description}</p>
                    <Button asChild className="mt-6">
                        <Link href={nextStep.href}>
                            {nextStep.action} <ArrowRight className="size-4" />
                        </Link>
                    </Button>
                </section>

                {profileProgress < 100 && (
                    <section className="bg-card rounded-xl border p-4">
                        <ProgressBar value={profileProgress} label="Profile complete" showValue />
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
