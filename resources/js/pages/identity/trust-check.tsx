import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { BadgeCheck, Camera, CheckCircle2, Circle, Clock, FileUp, LoaderCircle, ShieldCheck, type LucideIcon } from 'lucide-react';
import { useState } from 'react';

import CampusPicker, { type CampusOption } from '@/components/campus-picker';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

interface Step {
    key: string;
    label: string;
    who: 'You' | 'HQ';
    passed: boolean;
    hint: string;
}

interface Props {
    role: { value: string; label: string };
    status: 'in_progress' | 'submitted' | 'more_info' | 'approved' | 'rejected';
    statusLabel: string;
    note: string | null;
    steps: Step[];
    readyToSend: boolean;
    identity: { status: string; note: string | null } | null;
    documents: { id: number; name: string; kind: string | null }[];
    needsRegistration: boolean;
    isMentor: boolean;
    campuses: CampusOption[];
    campusId: number | null;
    screening: { enabled: boolean; status: string | null; statusLabel: string | null; hasId: boolean; nextDue: string | null; consented: boolean };
}

function FileField({
    id,
    label,
    hint,
    icon: Icon,
    accept,
    capture,
    file,
    onChange,
    error,
}: {
    id: string;
    label: string;
    hint: string;
    icon: LucideIcon;
    accept: string;
    capture?: 'user' | 'environment';
    file: File | null;
    onChange: (f: File | null) => void;
    error?: string;
}) {
    return (
        // S66 min-w-0 so a long file name is cut short instead of pushing into the next box.
        <div className="grid min-w-0 gap-1.5">
            <span className="text-sm font-medium">{label}</span>
            <label
                htmlFor={id}
                className="hover:bg-muted flex min-h-14 min-w-0 cursor-pointer items-center gap-3 rounded-lg border border-dashed px-4 py-3 text-sm"
            >
                <Icon className="text-primary size-5 shrink-0" aria-hidden />
                <span className="min-w-0 flex-1">
                    <span className="block truncate font-medium">{file ? file.name : 'Choose a file or take a photo'}</span>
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

/** S26 Part B Verified member: the steps for this role. Until HQ approves, this is the page the person sees. */
export default function TrustCheck({
    role,
    status,
    statusLabel,
    note,
    steps,
    readyToSend,
    identity,
    documents,
    needsRegistration,
    isMentor,
    campuses,
    campusId,
    screening,
}: Props) {
    const [sending, setSending] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const locked = status === 'submitted' || status === 'approved';
    const id = useForm<{ id_document: File | null; selfie: File | null; from: string }>({ id_document: null, selfie: null, from: 'trust' });
    const reg = useForm<{ kind: string; file: File | null }>({ kind: 'registration', file: null });
    const [conduct, setConduct] = useState(false);
    const [criminal, setCriminal] = useState(false);
    // S52 With automatic checks (HURU) on, the check needs the South African ID number; people without one are checked by HQ by hand.
    const [idNumber, setIdNumber] = useState('');
    const [notSa, setNotSa] = useState(false);
    const youLeft = steps.filter((s) => s.who === 'You' && !s.passed).length;

    return (
        <AppLayout breadcrumbs={[{ title: 'Verified member', href: '/trust-check' }]}>
            <Head title="Verified member" />
            <div className="mx-auto max-w-3xl space-y-6 p-4 md:p-6">
                <header className="space-y-2">
                    <p className="text-primary flex items-center gap-2 text-sm font-semibold">
                        <ShieldCheck className="size-4" aria-hidden /> {role.label}
                    </p>
                    <h1 className="text-2xl font-bold tracking-tight md:text-3xl">Become a Verified member</h1>
                    <p className="text-muted-foreground">
                        Everyone on Grassroots Enterprise except students works near young people, so HQ checks every member once: your ID, the code
                        of conduct and a criminal record check{isMentor ? ', plus two references' : ''}
                        {needsRegistration ? ', plus your registration documents' : ''}. Once approved you get the Verified badge and everything opens
                        up.
                    </p>
                </header>

                <div
                    className={cn(
                        'flex items-start gap-3 rounded-xl border p-4 text-sm',
                        status === 'approved' &&
                            'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
                        status === 'submitted' && 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-300',
                        (status === 'more_info' || status === 'rejected') &&
                            'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300',
                    )}
                    role="status"
                >
                    {status === 'approved' ? (
                        <BadgeCheck className="size-5 shrink-0" aria-hidden />
                    ) : status === 'submitted' ? (
                        <Clock className="size-5 shrink-0" aria-hidden />
                    ) : (
                        <ShieldCheck className="size-5 shrink-0" aria-hidden />
                    )}
                    <div className="space-y-1">
                        <p className="font-semibold">{statusLabel}</p>
                        <p>
                            {status === 'approved'
                                ? 'You are a Verified member.'
                                : status === 'submitted'
                                  ? 'HQ is checking your details, usually within two working days. We will message you.'
                                  : youLeft > 0
                                    ? `${youLeft} ${youLeft === 1 ? 'step' : 'steps'} left for you, then send it to HQ.`
                                    : 'All your steps are done. Send it to HQ.'}
                        </p>
                        {note && <p>HQ says: {note}</p>}
                        {status === 'approved' && (
                            <Link href="/dashboard" className="font-semibold underline">
                                Go to your dashboard
                            </Link>
                        )}
                    </div>
                </div>

                <ol className="divide-y rounded-xl border">
                    {steps.map((s, i) => (
                        <li key={s.key} className="space-y-3 p-4">
                            <div className="flex items-start gap-3">
                                {s.passed ? (
                                    <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-300" aria-label="Done" />
                                ) : (
                                    <Circle className="text-muted-foreground mt-0.5 size-5 shrink-0" aria-label="Not done" />
                                )}
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">
                                        {i + 1}. {s.label}
                                    </p>
                                    <p className="text-muted-foreground text-sm">{s.hint}</p>
                                </div>
                                <Badge variant={s.passed ? 'success' : s.who === 'HQ' ? 'neutral' : 'warning'}>
                                    {s.passed ? 'Done' : s.who === 'HQ' ? 'HQ does this' : 'For you'}
                                </Badge>
                            </div>

                            {!locked && s.key === 'identity' && !s.passed && (
                                <form
                                    className="grid gap-3 sm:grid-cols-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        id.post(route('identity.verification.store'), { forceFormData: true, preserveScroll: true });
                                    }}
                                >
                                    <FileField
                                        id="id_document"
                                        label="ID, passport or driving licence"
                                        hint="PDF or photo, up to 10 MB"
                                        icon={FileUp}
                                        accept="application/pdf,image/*"
                                        capture="environment"
                                        file={id.data.id_document}
                                        onChange={(f) => id.setData('id_document', f)}
                                        error={id.errors.id_document}
                                    />
                                    <FileField
                                        id="selfie"
                                        label="Selfie holding the document"
                                        hint="A clear photo of your face"
                                        icon={Camera}
                                        accept="image/*"
                                        capture="user"
                                        file={id.data.selfie}
                                        onChange={(f) => id.setData('selfie', f)}
                                        error={id.errors.selfie}
                                    />
                                    <Button
                                        type="submit"
                                        className="sm:col-span-2"
                                        disabled={id.processing || !id.data.id_document || !id.data.selfie}
                                    >
                                        {id.processing && <LoaderCircle className="size-4 animate-spin" />} Upload ID and selfie
                                    </Button>
                                </form>
                            )}
                            {s.key === 'identity' && identity && <p className="text-muted-foreground text-xs">Uploaded · {identity.status}</p>}

                            {!locked && s.key === 'campus' && (
                                <div className="space-y-2">
                                    <CampusPicker
                                        forAmbassador
                                        campuses={campuses}
                                        value={campusId}
                                        onChange={(campus_id) => router.post(route('identity.trust.campus'), { campus_id }, { preserveScroll: true })}
                                        invalid={!!errors.campus_id}
                                    />
                                    <InputError message={errors.campus_id} />
                                </div>
                            )}

                            {!locked && s.key === 'conduct' && !s.passed && (
                                <div className="space-y-2">
                                    <label className="flex items-start gap-3 text-sm">
                                        <Checkbox checked={conduct} onCheckedChange={(v) => setConduct(v === true)} className="mt-0.5" />
                                        <span>
                                            I have read and accept the{' '}
                                            <a href="/p/code-of-conduct" target="_blank" className="text-primary underline">
                                                code of conduct
                                            </a>
                                            , including how to keep students and young people safe.
                                        </span>
                                    </label>
                                    <Button
                                        size="sm"
                                        disabled={!conduct}
                                        onClick={() => router.post(route('identity.trust.conduct'), { accept: true }, { preserveScroll: true })}
                                    >
                                        Accept
                                    </Button>
                                    <InputError message={errors.accept} />
                                </div>
                            )}

                            {!locked && s.key === 'criminal_consent' && !s.passed && (
                                <div className="space-y-3">
                                    {screening.enabled && (
                                        <div className="space-y-2">
                                            <label htmlFor="id_number" className="text-sm font-medium">
                                                South African ID number
                                            </label>
                                            <input
                                                id="id_number"
                                                inputMode="numeric"
                                                autoComplete="off"
                                                maxLength={13}
                                                disabled={notSa}
                                                value={idNumber}
                                                onChange={(e) => setIdNumber(e.target.value.replace(/\D/g, ''))}
                                                aria-invalid={errors.id_number ? true : undefined}
                                                className="border-input bg-background h-11 w-full max-w-xs rounded-md border px-3 text-base tracking-wider disabled:opacity-50"
                                            />
                                            <p className="text-muted-foreground text-xs">
                                                Used only for the fingerprint check with SAPS, kept encrypted, and never shown to anyone else on the
                                                platform.
                                            </p>
                                            <label className="flex items-start gap-3 text-sm">
                                                <Checkbox checked={notSa} onCheckedChange={(v) => setNotSa(v === true)} className="mt-0.5" />
                                                <span>I do not have a South African ID number (HQ will arrange the check with you).</span>
                                            </label>
                                            <InputError message={errors.id_number} />
                                        </div>
                                    )}
                                    <label className="flex items-start gap-3 text-sm">
                                        <Checkbox checked={criminal} onCheckedChange={(v) => setCriminal(v === true)} className="mt-0.5" />
                                        <span>
                                            I give Grassroots Enterprise permission to run a criminal record check on me (through SAPS or an
                                            accredited screening company)
                                            {screening.enabled ? ', and again once a year while I am a verified member,' : ''} and to keep the result,
                                            under POPIA.
                                        </span>
                                    </label>
                                    <InputError message={errors.accept} />
                                    <Button
                                        size="sm"
                                        className="min-h-11"
                                        disabled={!criminal}
                                        onClick={() =>
                                            router.post(
                                                route('identity.trust.criminal-consent'),
                                                { accept: true, ...(screening.enabled ? { id_number: notSa ? '' : idNumber, not_sa: notSa } : {}) },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Give permission
                                    </Button>
                                </div>
                            )}

                            {s.key === 'criminal_consent' && s.passed && screening.enabled && screening.hasId && (
                                <div className="bg-muted/50 space-y-1 rounded-lg p-3 text-sm">
                                    {screening.status === 'awaiting_capture' ? (
                                        <>
                                            <p className="font-medium">Next: have your fingerprints taken</p>
                                            <p className="text-muted-foreground">
                                                Go to any PostNet or Jetline with your ID. It is free and needs no booking. We start the check as soon
                                                as they are on file.
                                            </p>
                                        </>
                                    ) : (
                                        screening.statusLabel && <p className="text-muted-foreground">{screening.statusLabel}</p>
                                    )}
                                    {screening.nextDue && <p className="text-muted-foreground">Next yearly check: {screening.nextDue}</p>}
                                    {status === 'approved' && (
                                        <button
                                            type="button"
                                            className="text-muted-foreground inline-flex min-h-10 items-center text-xs underline"
                                            onClick={() => router.post(route('identity.trust.criminal-withdraw'), {}, { preserveScroll: true })}
                                        >
                                            Withdraw permission for yearly checks
                                        </button>
                                    )}
                                </div>
                            )}

                            {!locked && s.key === 'application' && !s.passed && (
                                <Button asChild size="sm">
                                    <Link href="/mentor/apply">Fill in the mentor application</Link>
                                </Button>
                            )}

                            {!locked && (s.key === 'registration' || (s.key === 'criminal_consent' && s.passed)) && (
                                <form
                                    className="grid gap-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        reg.post(route('identity.trust.upload'), {
                                            forceFormData: true,
                                            preserveScroll: true,
                                            onSuccess: () => reg.reset('file'),
                                        });
                                    }}
                                >
                                    <FileField
                                        id={`file-${s.key}`}
                                        label={
                                            s.key === 'registration'
                                                ? 'Registration document'
                                                : 'Police clearance certificate (optional, makes it faster)'
                                        }
                                        hint="PDF or photo, up to 10 MB"
                                        icon={FileUp}
                                        accept="application/pdf,image/*"
                                        file={
                                            reg.data.kind === (s.key === 'registration' ? 'registration' : 'police_clearance') ? reg.data.file : null
                                        }
                                        onChange={(f) =>
                                            reg.setData({ kind: s.key === 'registration' ? 'registration' : 'police_clearance', file: f })
                                        }
                                        error={reg.errors.file}
                                    />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        disabled={
                                            reg.processing ||
                                            !reg.data.file ||
                                            reg.data.kind !== (s.key === 'registration' ? 'registration' : 'police_clearance')
                                        }
                                    >
                                        Upload
                                    </Button>
                                </form>
                            )}
                            {(s.key === 'registration' || s.key === 'criminal_consent') && documents.length > 0 && (
                                <ul className="text-muted-foreground text-xs">
                                    {documents
                                        .filter((d) => (s.key === 'registration' ? d.kind === 'registration' : d.kind === 'police_clearance'))
                                        .map((d) => (
                                            <li key={d.id}>Uploaded · {d.name}</li>
                                        ))}
                                </ul>
                            )}
                        </li>
                    ))}
                </ol>

                {!locked && (
                    <div className="space-y-2">
                        <Button
                            size="lg"
                            className="h-11 w-full"
                            disabled={!readyToSend || sending}
                            onClick={() => {
                                // S30 One press only: the button waits until HQ has it.
                                setSending(true);
                                router.post(route('identity.trust.send'), {}, { preserveScroll: true, onFinish: () => setSending(false) });
                            }}
                        >
                            {sending ? 'Sending…' : 'Send to HQ for verification'}
                        </Button>
                        <InputError message={errors.send} />
                        {!readyToSend && <p className="text-muted-foreground text-center text-xs">Finish the steps marked "For you" first.</p>}
                    </div>
                )}
                <p className="text-muted-foreground text-center text-sm">
                    Questions?{' '}
                    <Link href="/support" className="text-primary underline">
                        Contact HQ
                    </Link>{' '}
                    · You can still change your details in{' '}
                    <Link href="/settings/profile" className="text-primary underline">
                        Settings
                    </Link>
                    .
                </p>
            </div>
        </AppLayout>
    );
}
