import { Head, Link, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

interface Check {
    status: string;
    statusLabel: string;
    note: string | null;
    submitted: string;
    expires: string | null;
    current: boolean;
}

/** S12.3 FICA for investing: needed once a year before paying into escrow. */
export default function Fica({
    identityVerified,
    partner,
    sources,
    check,
}: {
    identityVerified: boolean;
    partner: string | null;
    sources: Record<string, string>;
    check: Check | null;
}) {
    const form = useForm<{ source_of_funds: string; source_details: string; proof_of_address: File | null; declaration: boolean }>({
        source_of_funds: '',
        source_details: '',
        proof_of_address: null,
        declaration: false,
    });
    const canSubmit =
        identityVerified && (!check || check.status === 'more_info' || check.status === 'failed' || (check.current && check.expires !== null));

    return (
        <AppLayout breadcrumbs={[{ title: 'FICA for investing', href: '/investor/fica' }]}>
            <Head title="FICA for investing" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Investing"
                    title="FICA for investing"
                    description={`South African law (FICA) requires us to know where investment money comes from before you pay into escrow.${partner ? ` ${partner} checks it with us.` : ''} You confirm it once a year.`}
                />
                {check && (
                    <section className="bg-card space-y-1 rounded-xl border p-4 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="flex-1">Submitted {check.submitted}</span>
                            <Badge variant={check.current ? 'success' : check.status === 'submitted' ? 'info' : 'warning'}>{check.statusLabel}</Badge>
                        </div>
                        {check.expires && <p>Valid until {check.expires}.</p>}
                        {check.note && <p>From our team: {check.note}</p>}
                    </section>
                )}
                {!identityVerified && (
                    <p className="rounded-lg border p-3 text-sm">
                        Your identity check must be approved first. <Link href="/verify-identity">Verify your identity</Link>
                    </p>
                )}
                {canSubmit && (
                    <form
                        className="space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(route('investing.fica.store'), { forceFormData: true, preserveScroll: true });
                        }}
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="source">Where does the money you invest come from?</Label>
                            <select
                                id="source"
                                className={selectClass}
                                value={form.data.source_of_funds}
                                onChange={(e) => form.setData('source_of_funds', e.target.value)}
                            >
                                <option value="">Choose one</option>
                                {Object.entries(sources).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.source_of_funds} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="details">Tell us more (for example your employer or business, or what you sold)</Label>
                            <Textarea
                                id="details"
                                value={form.data.source_details}
                                onChange={(e) => form.setData('source_details', e.target.value)}
                            />
                            <InputError message={form.errors.source_details} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="proof">Proof of address, less than 3 months old (PDF or photo)</Label>
                            <Input
                                id="proof"
                                type="file"
                                accept="application/pdf,image/png,image/jpeg"
                                onChange={(e) => form.setData('proof_of_address', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={form.errors.proof_of_address} />
                        </div>
                        <label className="flex min-h-11 items-start gap-2 text-sm">
                            <Checkbox
                                checked={form.data.declaration}
                                onCheckedChange={(v) => form.setData('declaration', v === true)}
                                aria-label="I confirm this is true"
                            />
                            <span>I confirm this information is true and that the money is not from crime.</span>
                        </label>
                        <InputError message={form.errors.declaration} />
                        <Button type="submit" disabled={form.processing}>
                            Send for checking
                        </Button>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
