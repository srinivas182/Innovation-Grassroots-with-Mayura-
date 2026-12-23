import { Head, Link } from '@inertiajs/react';
import { LifeBuoy, Mail, ShieldCheck } from 'lucide-react';

import PublicLayout from '@/layouts/public-layout';

interface Props {
    faqs: { question: string; answer: string }[];
    email: string | null;
    signedIn: boolean;
}

/** QA WEB-007 The public help page: common answers, how to reach the team, and where safety and status live. */
export default function Help({ faqs, email, signedIn }: Props) {
    return (
        <PublicLayout>
            <Head title="Help" />
            <div className="mx-auto max-w-3xl space-y-10 px-4 py-12 md:px-6">
                <header className="space-y-2">
                    <h1 className="font-display text-3xl font-semibold tracking-tight">Help</h1>
                    <p className="text-muted-foreground">Answers to common questions, and how to reach the team.</p>
                </header>

                <section aria-labelledby="contact-h" className="grid gap-4 sm:grid-cols-2">
                    <h2 id="contact-h" className="sr-only">
                        Contact us
                    </h2>
                    <div className="space-y-2 rounded-xl border p-5">
                        <LifeBuoy className="text-primary size-6" aria-hidden />
                        <h3 className="font-semibold">{signedIn ? 'Send us a request' : 'Have an account?'}</h3>
                        <p className="text-muted-foreground text-sm">
                            Report a problem or a safety worry, or ask for a copy of your data. You can follow the reply in your account.
                        </p>
                        <Link
                            href={signedIn ? '/support' : '/login'}
                            className="text-primary text-sm font-semibold underline-offset-4 hover:underline"
                        >
                            {signedIn ? 'Open support' : 'Log in to open support'}
                        </Link>
                    </div>
                    <div className="space-y-2 rounded-xl border p-5">
                        <Mail className="text-primary size-6" aria-hidden />
                        <h3 className="font-semibold">Email the team</h3>
                        <p className="text-muted-foreground text-sm">
                            For anything else, including questions before you join. We reply within 3 working days.
                        </p>
                        {email ? (
                            <a href={`mailto:${email}`} className="text-primary text-sm font-semibold underline-offset-4 hover:underline">
                                {email}
                            </a>
                        ) : (
                            <Link href="/register" className="text-primary text-sm font-semibold underline-offset-4 hover:underline">
                                Join free and ask from support
                            </Link>
                        )}
                    </div>
                </section>

                <section
                    className="flex gap-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300"
                    aria-label="Safety"
                >
                    <ShieldCheck className="size-5 shrink-0" aria-hidden />
                    <p>
                        If a child may be in danger, call the police on 10111 or Childline on 116. Read{' '}
                        <Link href="/p/child-safety" className="underline">
                            how we keep children safe
                        </Link>
                        . Check whether something is down on the{' '}
                        <Link href="/status" className="underline">
                            system status page
                        </Link>
                        .
                    </p>
                </section>

                <section aria-labelledby="faq-h" className="space-y-3">
                    <h2 id="faq-h" className="font-display text-xl font-semibold">
                        Common questions
                    </h2>
                    <div className="divide-y rounded-xl border">
                        {faqs.map((f) => (
                            <details key={f.question} className="group p-4">
                                <summary className="cursor-pointer font-medium">{f.question}</summary>
                                <p className="text-muted-foreground mt-2 text-sm">{f.answer}</p>
                            </details>
                        ))}
                    </div>
                </section>
            </div>
        </PublicLayout>
    );
}
