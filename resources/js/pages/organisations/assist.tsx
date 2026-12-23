import { Head, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    organisation: { slug: string; name: string; province: string | null };
    assisted: { id: number; name: string; mobile: string | null; done: boolean; at: string | null }[];
    provinces: { value: string; label: string }[];
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S7-B2 Assisted sign-up at a community hub (SO-10). There is no password field here, on purpose. */
export default function Assist({ organisation, assisted, provinces }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ name: string; mobile: string; email: string; date_of_birth: string; province: string; role: string; consent: boolean }>({
        name: '',
        mobile: '',
        email: '',
        date_of_birth: '',
        province: organisation.province ?? '',
        role: 'student',
        consent: false,
    });

    return (
        <AppLayout
            breadcrumbs={[
                { title: organisation.name, href: `/organisations/${organisation.slug}` },
                { title: 'Help someone sign up', href: `/organisations/${organisation.slug}/assist` },
            ]}
        >
            <Head title="Help someone sign up" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={organisation.name}
                    title="Help someone sign up"
                    description="We send a link to their phone so they choose their own password. You never see or type it."
                />
                {flash?.status === 'assisted-created' && (
                    <p className="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Account started. Ask them to open the link on their phone now.
                    </p>
                )}
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    {(
                        [
                            ['name', 'Full name', 'text'],
                            ['mobile', 'Mobile number', 'tel'],
                            ['email', 'Email (optional)', 'email'],
                            ['date_of_birth', 'Date of birth', 'date'],
                        ] as const
                    ).map(([key, label, type]) => (
                        <label key={key} className="block space-y-1">
                            <span>{label}</span>
                            <Input type={type} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
                            <InputError message={form.errors[key]} />
                        </label>
                    ))}
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="space-y-1">
                            <span>Province</span>
                            <select className={selectClass} value={form.data.province} onChange={(e) => form.setData('province', e.target.value)}>
                                <option value="">Choose</option>
                                {provinces.map((p) => (
                                    <option key={p.value} value={p.value}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.province} />
                        </label>
                        <label className="space-y-1">
                            <span>They want to</span>
                            <select className={selectClass} value={form.data.role} onChange={(e) => form.setData('role', e.target.value)}>
                                <option value="student">Learn and join a team</option>
                                <option value="founder">Grow their business</option>
                            </select>
                        </label>
                    </div>
                    <label className="flex items-start gap-2">
                        <Checkbox
                            className="mt-0.5"
                            checked={form.data.consent}
                            onCheckedChange={(v) => form.setData('consent', v === true)}
                            aria-label="They agree"
                        />
                        They asked me to start their account and agree to us sending them a link.
                    </label>
                    <InputError message={form.errors.consent} />
                    <Button
                        disabled={form.processing}
                        onClick={() =>
                            form.post(route('ecosystem.hub.store', organisation.slug), { preserveScroll: true, onSuccess: () => form.reset() })
                        }
                    >
                        Start the account and send the link
                    </Button>
                </section>
                {assisted.length > 0 && (
                    <section className="space-y-2 text-sm">
                        <h2 className="font-semibold">People you helped</h2>
                        <ul className="divide-y rounded-xl border">
                            {assisted.map((a) => (
                                <li key={a.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <span className="flex-1">
                                        {a.name} <span className="text-muted-foreground">{a.mobile}</span>
                                    </span>
                                    {a.done ? (
                                        <Badge variant="success">Password set</Badge>
                                    ) : (
                                        <>
                                            <Badge variant="warning">Waiting for them</Badge>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(
                                                        route('ecosystem.hub.resend', [organisation.slug, a.id]),
                                                        {},
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                Send the link again
                                            </Button>
                                        </>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
