import { Head, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Landmark } from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';

/** S22.3 Licensed escrow, intermediary, nominee, custody and FICA partners apply to work with the platform. */
export default function PartnerApply({ roles }: { roles: Record<string, string> }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({
        company_name: '',
        registration_number: '',
        regulator: '',
        licence_number: '',
        roles: [] as string[],
        integration: 'manual',
        fees: '',
        website: '',
        contact_name: '',
        contact_email: '',
        contact_mobile: '',
        technical_email: '',
        message: '',
        consent: false as boolean,
    });
    const sent = flash?.status === 'partner-application-sent';
    const field = (name: keyof typeof form.data, label: string, type = 'text', hint?: string) => (
        <label className="space-y-1 text-sm">
            <span className="font-medium">{label}</span>
            <Input type={type} value={String(form.data[name])} onChange={(e) => form.setData(name, e.target.value as never)} />
            {hint && <span className="text-muted-foreground block text-xs">{hint}</span>}
            <InputError message={form.errors[name]} />
        </label>
    );

    return (
        <PublicLayout>
            <Head title="Become a partner">
                <meta name="description" content="Licensed escrow, investment and FICA partners: apply to work with Grassroots Enterprise." />
            </Head>
            <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-10">
                <div className="space-y-2">
                    <Landmark className="text-primary size-8" aria-hidden />
                    <h1 className="text-3xl font-bold">Become a licensed partner</h1>
                    <p className="text-muted-foreground">
                        Grassroots Enterprise never holds investors’ or buyers’ money. Licensed partners hold it in escrow, act as intermediary or
                        nominee, keep custody of shares and check investors (FICA). Tell us about your firm; our team checks your licence, company,
                        contract, a test transaction and data-protection terms before you are added.
                    </p>
                </div>
                {sent ? (
                    <div className="flex gap-3 rounded-xl border border-emerald-300 bg-emerald-50 p-5 text-sm text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <CheckCircle2 className="size-5 text-emerald-700 dark:text-emerald-300" aria-hidden />
                        <p>Thank you. We received your application and will contact you at the email you gave, usually within five working days.</p>
                    </div>
                ) : (
                    <form
                        className="space-y-6"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(route('investing.partners.apply.store'), { preserveScroll: true });
                        }}
                    >
                        <section className="grid gap-4 sm:grid-cols-2">
                            {field('company_name', 'Registered company name')}
                            {field('registration_number', 'CIPC registration number')}
                            {field('regulator', 'Regulator', 'text', 'For example FSCA or SARB (PASA)')}
                            {field('licence_number', 'Licence or FSP number')}
                        </section>
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">What you can do for us</legend>
                            {Object.entries(roles).map(([key, label]) => (
                                <label key={key} className="flex min-h-11 items-center gap-3 rounded-lg border px-3 text-sm">
                                    <Checkbox
                                        checked={form.data.roles.includes(key)}
                                        onCheckedChange={(v) =>
                                            form.setData('roles', v === true ? [...form.data.roles, key] : form.data.roles.filter((r) => r !== key))
                                        }
                                    />
                                    {label}
                                </label>
                            ))}
                            <InputError message={form.errors.roles} />
                        </fieldset>
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">How we would work together</legend>
                            {[
                                ['manual', 'Manually: our team and yours each work in our own portals'],
                                ['api', 'Through your API (we connect to it)'],
                            ].map(([value, label]) => (
                                <label key={value} className="flex min-h-11 items-center gap-3 rounded-lg border px-3 text-sm">
                                    <input
                                        type="radio"
                                        name="integration"
                                        checked={form.data.integration === value}
                                        onChange={() => form.setData('integration', value)}
                                        className="accent-primary"
                                    />
                                    {label}
                                </label>
                            ))}
                        </fieldset>
                        <label className="block space-y-1 text-sm">
                            <span className="font-medium">Your fees</span>
                            <Textarea value={form.data.fees} onChange={(e) => form.setData('fees', e.target.value)} rows={2} />
                        </label>
                        <section className="grid gap-4 sm:grid-cols-2">
                            {field('website', 'Website', 'url')}
                            {field('contact_name', 'Contact person')}
                            {field(
                                'contact_email',
                                'Contact email',
                                'email',
                                'If this person has a Grassroots Enterprise account with this email, it gets the partner portal.',
                            )}
                            {field('contact_mobile', 'Contact mobile', 'tel')}
                            {field('technical_email', 'Technical contact email (for API partners)', 'email')}
                        </section>
                        <label className="block space-y-1 text-sm">
                            <span className="font-medium">Anything else</span>
                            <Textarea value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} rows={3} />
                        </label>
                        <label className="flex items-start gap-3 text-sm">
                            <Checkbox className="mt-0.5" checked={form.data.consent} onCheckedChange={(v) => form.setData('consent', v === true)} />
                            <span>We agree that Grassroots Enterprise may check these details, including on the regulator’s public register.</span>
                        </label>
                        <InputError message={form.errors.consent} />
                        <Button disabled={form.processing}>Send the application</Button>
                    </form>
                )}
            </div>
        </PublicLayout>
    );
}
