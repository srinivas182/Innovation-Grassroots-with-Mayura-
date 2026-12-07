import { Head, useForm, usePage } from '@inertiajs/react';
import { Camera, FileBadge, IdCard, LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { VerifiedBadge } from '@/components/verified-badge';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type SharedData } from '@/types';

interface Props {
    required: boolean;
    verifiedAt: string | null;
    latest: {
        status: 'submitted' | 'more_info' | 'approved' | 'rejected';
        statusLabel: string;
        submittedAt: string;
        reviewNote: string | null;
    } | null;
}

type KycForm = { id_document: File | null; selfie: File | null; company_certificate: File | null; note: string };

function FileField({
    id,
    label,
    hint,
    icon: Icon,
    accept,
    capture,
    onChange,
    error,
    file,
}: {
    id: string;
    label: string;
    hint: string;
    icon: typeof IdCard;
    accept: string;
    capture?: 'user';
    onChange: (f: File | null) => void;
    error?: string;
    file: File | null;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <label
                htmlFor={id}
                className="hover:bg-muted flex min-h-16 cursor-pointer items-center gap-3 rounded-lg border border-dashed px-4 py-3 text-sm"
            >
                <Icon className="text-primary size-6 shrink-0" aria-hidden />
                <span className="min-w-0 flex-1">
                    <span className="block truncate font-medium">{file ? file.name : 'Choose file or take a photo'}</span>
                    <span className="text-muted-foreground text-xs">{hint}</span>
                </span>
            </label>
            <input
                id={id}
                type="file"
                className="sr-only"
                accept={accept}
                capture={capture}
                onChange={(e) => onChange(e.target.files?.[0] ?? null)}
            />
            <InputError message={error} />
        </div>
    );
}

export default function VerifyIdentity({ required, verifiedAt, latest }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<KycForm>({ id_document: null, selfie: null, company_certificate: null, note: '' });
    const canSubmit = !verifiedAt && latest?.status !== 'submitted';

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('identity.verification.store'), { forceFormData: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Identity check', href: '/verify-identity' }]}>
            <Head title="Identity check" />
            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Identity check"
                        description={
                            required
                                ? 'Mentors, investors and organisations verify once. This keeps young learners and investors safe.'
                                : 'Your role does not need an identity check. You can still verify to show a Verified badge.'
                        }
                    />
                    {verifiedAt && (
                        <div className="flex items-center gap-3 rounded-lg border p-4 text-sm">
                            <VerifiedBadge /> Verified on {verifiedAt}.
                        </div>
                    )}
                    {latest && !verifiedAt && (
                        <div className="space-y-1 rounded-lg border p-4 text-sm" role="status">
                            <div className="flex items-center gap-2">
                                <Badge variant={latest.status === 'rejected' ? 'danger' : latest.status === 'more_info' ? 'warning' : 'info'}>
                                    {latest.statusLabel}
                                </Badge>
                                <span className="text-muted-foreground">Sent {latest.submittedAt}</span>
                            </div>
                            {latest.reviewNote && <p>{latest.reviewNote}</p>}
                            {latest.status === 'submitted' && (
                                <p className="text-muted-foreground">
                                    Our team usually reviews within one working day. We will message you on WhatsApp.
                                </p>
                            )}
                        </div>
                    )}
                    {flash?.status === 'kyc-submitted' && <p className="text-sm text-green-700">Thank you. Your documents were sent securely.</p>}
                    {canSubmit && (
                        <form onSubmit={submit} className="space-y-5">
                            <FileField
                                id="id_document"
                                label="ID document"
                                hint="Smart ID card (front) or green ID book. PDF, PNG or JPG, up to 10 MB."
                                icon={IdCard}
                                accept=".pdf,.png,.jpg,.jpeg"
                                file={form.data.id_document}
                                onChange={(f) => form.setData('id_document', f)}
                                error={form.errors.id_document}
                            />
                            <FileField
                                id="selfie"
                                label="Selfie"
                                hint="A clear photo of your face in good light. No hat or sunglasses."
                                icon={Camera}
                                accept=".png,.jpg,.jpeg"
                                capture="user"
                                file={form.data.selfie}
                                onChange={(f) => form.setData('selfie', f)}
                                error={form.errors.selfie}
                            />
                            <FileField
                                id="company_certificate"
                                label="Company certificate (optional)"
                                hint="CIPC registration certificate if you represent a company or fund."
                                icon={FileBadge}
                                accept=".pdf,.png,.jpg,.jpeg"
                                file={form.data.company_certificate}
                                onChange={(f) => form.setData('company_certificate', f)}
                                error={form.errors.company_certificate}
                            />
                            <div className="grid gap-2">
                                <Label htmlFor="note">Anything we should know? (optional)</Label>
                                <Textarea id="note" rows={2} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                            </div>
                            <p className="text-muted-foreground text-xs">
                                Files are stored privately and only our verification team can open them. See the privacy notice for how long we keep
                                them.
                            </p>
                            <Button type="submit" disabled={form.processing || !form.data.id_document || !form.data.selfie}>
                                {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                                Send for review
                            </Button>
                        </form>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
