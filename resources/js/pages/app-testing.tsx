import { Head } from '@inertiajs/react';

import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

/** S17.4 How a tester installs the test app on their phone. */
export default function AppTestingPage({
    links,
    invited,
}: {
    links: { testflight: string | null; play: string | null; note: string | null } | null;
    invited: boolean;
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'The app', href: '/app' }]}>
            <Head title="The Grassroots Enterprise app" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 text-sm md:p-6">
                <PageHeader
                    title="The Grassroots Enterprise app"
                    description="Learn offline, follow your ventures and investments, and get a notification when something needs you."
                />
                {!links ? (
                    <p className="rounded-lg border p-3">The app arrives in the App Store and Google Play soon. We will tell you when it is ready.</p>
                ) : (
                    <>
                        {links.note && <p className="rounded-lg border p-3">{links.note}</p>}
                        {links.testflight && (
                            <section className="space-y-2 rounded-xl border p-4">
                                <h2 className="font-semibold">iPhone</h2>
                                <ol className="list-decimal space-y-1 pl-5">
                                    <li>Install TestFlight from the App Store.</li>
                                    <li>
                                        Open{' '}
                                        <a className="underline" href={links.testflight}>
                                            the test invitation
                                        </a>{' '}
                                        on your iPhone and tap Install.
                                    </li>
                                    <li>Sign in with the email and password you use here.</li>
                                </ol>
                            </section>
                        )}
                        {links.play && (
                            <section className="space-y-2 rounded-xl border p-4">
                                <h2 className="font-semibold">Android</h2>
                                <ol className="list-decimal space-y-1 pl-5">
                                    <li>
                                        Open{' '}
                                        <a className="underline" href={links.play}>
                                            the testing page
                                        </a>{' '}
                                        on your phone with the Google account you use for Play, and tap "Become a tester".
                                    </li>
                                    <li>Install the app from Google Play and sign in with the email and password you use here.</li>
                                </ol>
                            </section>
                        )}
                        <p className="text-muted-foreground">
                            {invited ? 'Thank you for testing. ' : ''}Found a problem? Use "Report a problem" here on the website, or tell your
                            programme coordinator.
                        </p>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
