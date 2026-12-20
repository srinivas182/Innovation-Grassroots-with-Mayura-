import { Head, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BadgeCheck,
    Briefcase,
    Building2,
    Check,
    GraduationCap,
    HandCoins,
    Landmark,
    Lightbulb,
    LoaderCircle,
    MessageCircle,
    Smartphone,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';

import { FormStatus } from '@/components/auth/form-status';
import { PasswordStrength } from '@/components/auth/password-strength';
import { SocialButtons } from '@/components/auth/social-buttons';
import InputError from '@/components/input-error';
import { DataStatement, SIGN_UP_STATEMENT } from '@/components/privacy/data-statement';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import AuthLayout from '@/layouts/auth-layout';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string; hint: string | null };

type RegisterForm = {
    name: string;
    email: string;
    mobile: string;
    date_of_birth: string;
    password: string;
    password_confirmation: string;
    roles: string[];
    innovator_type: string;
    institution: string;
    study_year: string;
    preferred_channel: 'whatsapp' | 'sms';
    invitation_code: string;
    accept_terms: boolean;
    accept_data: boolean;
};

interface RoleInfo {
    icon: LucideIcon;
    title: string;
    blurb: string;
    gets: string[];
}

/** What each sign-up choice looks like and what the person gets (shown beside the form). */
const ROLE_INFO: Record<string, RoleInfo> = {
    innovator: {
        icon: GraduationCap,
        title: 'Student / Innovator',
        blurb: 'At university, or anyone with an idea.',
        gets: ['Free courses and certificates', 'Compare mentor offers, then apply', 'A venture passport investors trust'],
    },
    mentor: {
        icon: Users,
        title: 'Mentor',
        blurb: 'Guide teams and back prototypes.',
        gets: ['Choose the teams you guide', 'Show what you put in and what you ask for', 'A public portfolio of your results'],
    },
    investor: {
        icon: HandCoins,
        title: 'Investor',
        blurb: 'Back mentor-approved ventures.',
        gets: ['Only mentor-approved, checked pitches', 'Prototype and mentor history in one view', 'Your whole portfolio in one place'],
    },
    idea_buyer: {
        icon: Lightbulb,
        title: 'Idea buyer / Development partner',
        blurb: 'Buy or build ideas from the Idea Bank.',
        gets: ['Dated, protected idea records', 'Payment held safely until handover', 'Ideas looking for a team'],
    },
    organisation_admin: {
        icon: Building2,
        title: 'Support organisation',
        blurb: 'Incubators, NGOs, ESD and SETAs.',
        gets: ['Your own mentor community', 'Cohorts, programmes and demo days', 'Impact and B-BBEE reports'],
    },
    corporate_admin: {
        icon: Landmark,
        title: 'Corporate / Municipality',
        blurb: 'Challenges, pilots and suppliers.',
        gets: ['Post challenges and paid pilots', 'Find supplier-ready ventures', 'ESD spend and impact reporting'],
    },
    service_provider: {
        icon: Briefcase,
        title: 'Service provider',
        blurb: 'Legal, accounting, design and more.',
        gets: ['A verified listing', 'Requests from funded ventures', 'Reviews that build trust'],
    },
};

const PRIMARY = ['innovator', 'mentor', 'investor'];
const STEPS = ['Your role', 'Your account', 'Finish'];
const DRAFT_KEY = 'ge.signup.v1';

/** Which step each server field lives on, so an error returns the person to the right place. */
const FIELD_STEP: Record<string, number> = {
    roles: 0,
    innovator_type: 0,
    institution: 0,
    study_year: 0,
    name: 1,
    email: 1,
    mobile: 1,
    date_of_birth: 1,
    password: 1,
    password_confirmation: 1,
    preferred_channel: 2,
    invitation_code: 2,
    accept_terms: 2,
    accept_data: 2,
};

function ageFrom(dob: string): number | null {
    if (!dob) return null;
    const birth = new Date(dob);
    if (Number.isNaN(birth.getTime())) return null;
    const now = new Date();
    let age = now.getFullYear() - birth.getFullYear();
    const m = now.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && now.getDate() < birth.getDate())) age--;
    return age;
}

/** Turns "082 123 4567" or "82 123 4567" into +27821234567; anything starting with + is left for the server to check. */
function toInternational(mobile: string): string {
    const trimmed = mobile.trim();
    if (trimmed.startsWith('+')) return trimmed;
    const digits = trimmed.replace(/\D/g, '');
    return digits ? `+27${digits.replace(/^27(?=\d{9}$)/, '').replace(/^0/, '')}` : '';
}

function readDraft(): Partial<RegisterForm> {
    try {
        const raw = window.localStorage.getItem(DRAFT_KEY);
        return raw ? (JSON.parse(raw) as Partial<RegisterForm>) : {};
    } catch {
        return {};
    }
}

function RolePanel({ roles }: { roles: string[] }) {
    const key = roles.find((r) => PRIMARY.includes(r)) ?? roles[0];
    const info = key ? ROLE_INFO[key] : undefined;

    return (
        <div className="space-y-8">
            <div className="space-y-3">
                <p className="text-amber text-xs font-semibold tracking-[0.18em] uppercase">{info ? 'What you get' : 'Free to join'}</p>
                <h2 className="font-display max-w-md text-4xl leading-[1.1] font-semibold">
                    {info ? `As ${/^[aeiou]/i.test(info.title) ? 'an' : 'a'} ${info.title.toLowerCase()}` : 'One account for the whole journey'}
                </h2>
                <p className="max-w-md text-white/70">
                    {info ? info.blurb : 'Learn, find a mentor, build your prototype and raise funding. Switch between roles at any time.'}
                </p>
            </div>
            <ul className="max-w-md space-y-3">
                {(
                    info?.gets ?? [
                        'Free learning on your phone or WhatsApp',
                        'Vetted mentors and checked investors',
                        'Your data protected under POPIA',
                    ]
                ).map((g) => (
                    <li key={g} className="flex items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-4 py-3 backdrop-blur">
                        <span className="bg-primary flex size-7 shrink-0 items-center justify-center rounded-full">
                            <Check className="size-4 text-white" aria-hidden />
                        </span>
                        <span className="text-white/90">{g}</span>
                    </li>
                ))}
            </ul>
            {roles.length > 1 && <p className="text-sm text-white/60">You chose {roles.length} roles. Switch between them from your dashboard.</p>}
        </div>
    );
}

function RoleCard({ value, selected, onToggle, large }: { value: string; selected: boolean; onToggle: () => void; large?: boolean }) {
    const info = ROLE_INFO[value];
    if (!info) return null;
    const Icon = info.icon;

    return (
        <button
            type="button"
            role="checkbox"
            aria-checked={selected}
            onClick={onToggle}
            className={cn(
                'group relative flex w-full items-start gap-3 rounded-2xl border-2 text-left transition-all',
                'focus-visible:ring-primary/30 focus-visible:ring-4 focus-visible:outline-hidden',
                large ? 'p-4 sm:flex-col sm:gap-4 sm:p-5' : 'p-3.5',
                selected ? 'border-primary bg-primary/[0.06] shadow-sm' : 'border-border hover:border-primary/40 hover:bg-muted/50',
            )}
        >
            <span
                className={cn(
                    'flex shrink-0 items-center justify-center rounded-xl transition-colors',
                    large ? 'size-11' : 'size-9',
                    selected ? 'bg-primary text-white' : 'bg-primary/10 text-primary',
                )}
            >
                <Icon className={large ? 'size-5' : 'size-[18px]'} aria-hidden />
            </span>
            <span className="min-w-0 flex-1 pr-6">
                <span className={cn('block font-semibold', large ? 'text-base' : 'text-sm')}>{info.title}</span>
                <span className="text-muted-foreground mt-0.5 block text-sm">{info.blurb}</span>
            </span>
            <span
                className={cn(
                    'absolute top-3 right-3 flex size-5 items-center justify-center rounded-full border-2 transition-colors',
                    selected ? 'border-primary bg-primary' : 'border-muted-foreground/30',
                )}
                aria-hidden
            >
                {selected && <Check className="size-3 text-white" strokeWidth={3} />}
            </span>
        </button>
    );
}

function Stepper({ step }: { step: number }) {
    return (
        <div className="mb-8">
            <div className="text-muted-foreground mb-2 flex items-center justify-between text-xs font-medium">
                <span>
                    Step {step + 1} of {STEPS.length + 1}
                </span>
                <span>{step < STEPS.length - 1 ? `Next: ${STEPS[step + 1]}` : 'Next: verify your phone'}</span>
            </div>
            <div className="grid grid-cols-4 gap-1.5" aria-hidden>
                {[0, 1, 2, 3].map((i) => (
                    <span key={i} className={cn('h-1.5 rounded-full transition-colors', i <= step ? 'bg-primary' : 'bg-muted')} />
                ))}
            </div>
        </div>
    );
}

export default function Register({
    roles,
    innovatorTypes,
    social = null,
    status,
}: {
    roles: Option[];
    innovatorTypes: Record<string, string>;
    social?: { provider: string; name: string; email: string } | null;
    status?: string | null;
}) {
    const invitation = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('invite') ?? '') : '';
    const draft = typeof window !== 'undefined' ? readDraft() : {};

    const { data, setData, post, processing, errors, reset, transform } = useForm<RegisterForm>({
        name: social?.name || draft.name || '',
        email: social?.email || draft.email || '',
        mobile: draft.mobile ?? '',
        date_of_birth: draft.date_of_birth ?? '',
        password: '',
        password_confirmation: '',
        // QA WEB-004 "Become a mentor", "I'm an investor" and the like arrive with ?role= and start with that role chosen.
        roles:
            draft.roles ??
            (typeof window !== 'undefined' ? new URLSearchParams(window.location.search).getAll('role').filter((r) => r in ROLE_INFO) : []),
        innovator_type: draft.innovator_type ?? '',
        institution: draft.institution ?? '',
        study_year: draft.study_year ?? '',
        preferred_channel: draft.preferred_channel ?? 'whatsapp',
        invitation_code: invitation || draft.invitation_code || '',
        accept_terms: false,
        accept_data: false,
    });

    const [step, setStep] = useState(social && (draft.roles?.length ?? 0) > 0 ? 1 : 0);
    const [localErrors, setLocalErrors] = useState<Record<string, string>>({});
    const allErrors = { ...localErrors, ...errors } as Record<string, string | undefined>;
    const age = useMemo(() => ageFrom(data.date_of_birth), [data.date_of_birth]);
    const available = new Set(roles.map((r) => r.value));

    // Keep progress (never the password) so a dropped connection does not lose the form.
    useEffect(() => {
        try {
            const saved: Partial<RegisterForm> = { ...data };
            delete saved.password;
            delete saved.password_confirmation;
            delete saved.accept_terms;
            delete saved.accept_data;
            window.localStorage.setItem(DRAFT_KEY, JSON.stringify(saved));
        } catch {
            // Private browsing: carry on without saving.
        }
    }, [data]);

    // A server error sends the person back to the step that holds the field.
    useEffect(() => {
        const steps = Object.keys(errors).map((f) => FIELD_STEP[f] ?? 2);
        if (steps.length > 0) setStep(Math.min(...steps));
    }, [errors]);

    const toggleRole = (value: string) => {
        setLocalErrors({});
        setData('roles', data.roles.includes(value) ? data.roles.filter((r) => r !== value) : [...data.roles, value]);
    };

    const check = (fields: Record<string, string | false>) => {
        const found = Object.fromEntries(Object.entries(fields).filter((e): e is [string, string] => Boolean(e[1])));
        setLocalErrors(found);
        return Object.keys(found).length === 0;
    };

    const next = () => {
        const ok =
            step === 0
                ? check({
                      roles: data.roles.length === 0 && 'Choose at least one way you want to use the platform.',
                      innovator_type: data.roles.includes('innovator') && !data.innovator_type && 'Tell us which describes you.',
                      institution:
                          data.innovator_type === 'university' &&
                          data.roles.includes('innovator') &&
                          !data.institution.trim() &&
                          'Which university or college?',
                  })
                : check({
                      name: !data.name.trim() && 'Enter your full name.',
                      email: !/^\S+@\S+\.\S+$/.test(data.email) && 'Enter a valid email address.',
                      mobile: data.mobile.replace(/\D/g, '').length < 9 && 'Enter your mobile number, for example 082 123 4567.',
                      date_of_birth: !data.date_of_birth && 'Enter your date of birth.',
                      password: data.password.length < 8 && 'Use at least 8 characters.',
                      password_confirmation: data.password !== data.password_confirmation && 'The two passwords do not match.',
                  });
        if (ok) setStep((s) => s + 1);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (step < STEPS.length - 1) {
            next();
            return;
        }
        if (
            !check({
                accept_terms: !data.accept_terms && 'Please accept the terms to continue.',
                accept_data:
                    !data.accept_data && 'Tick the box to give us permission to hold your information. We cannot open an account without it.',
            })
        )
            return;
        transform((d) => ({ ...d, mobile: toInternational(d.mobile) }));
        post(route('register'), {
            onSuccess: () => {
                try {
                    window.localStorage.removeItem(DRAFT_KEY);
                } catch {
                    // ignore
                }
            },
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    const titles = [
        ['Join Grassroots Enterprise', 'Free to join. Tell us how you will use the platform: you can pick more than one.'],
        ['Create your account', 'You will use these details to log in.'],
        ['Almost done', 'How should we send your codes and updates?'],
    ];

    return (
        <AuthLayout title={titles[step][0]} description={titles[step][1]} wide aside={<RolePanel roles={data.roles} />}>
            <Head title="Create account" />
            <Stepper step={step} />

            <FormStatus message={social ? `Connected with ${social.provider}. Finish a few details to create your account.` : status} tone="info" />

            <form onSubmit={submit} noValidate className="grid gap-6">
                {step === 0 && (
                    <>
                        <fieldset className="grid gap-3">
                            <legend className="sr-only">How will you use the platform?</legend>
                            <div className="grid gap-3 sm:grid-cols-3">
                                {PRIMARY.filter((v) => available.has(v)).map((v) => (
                                    <RoleCard key={v} value={v} large selected={data.roles.includes(v)} onToggle={() => toggleRole(v)} />
                                ))}
                            </div>
                            <p className="text-muted-foreground pt-2 text-xs font-semibold tracking-wider uppercase">Organisations &amp; partners</p>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {roles
                                    .map((r) => r.value)
                                    .filter((v) => !PRIMARY.includes(v))
                                    .map((v) => (
                                        <RoleCard key={v} value={v} selected={data.roles.includes(v)} onToggle={() => toggleRole(v)} />
                                    ))}
                            </div>
                            <InputError message={allErrors.roles} />
                        </fieldset>

                        {data.roles.includes('innovator') && (
                            <fieldset className="bg-muted/40 grid gap-4 rounded-2xl border p-4 sm:p-5">
                                <legend className="sr-only">Which describes you?</legend>
                                <p className="text-sm font-semibold">Which describes you?</p>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {Object.entries(innovatorTypes).map(([value, label]) => (
                                        <button
                                            key={value}
                                            type="button"
                                            role="radio"
                                            aria-checked={data.innovator_type === value}
                                            onClick={() => setData('innovator_type', value)}
                                            className={cn(
                                                'bg-background flex min-h-12 items-center gap-3 rounded-xl border-2 px-4 py-2.5 text-left text-sm font-medium transition-colors',
                                                data.innovator_type === value ? 'border-primary' : 'border-border hover:border-primary/40',
                                            )}
                                        >
                                            {value === 'university' ? (
                                                <GraduationCap className="text-primary size-5 shrink-0" aria-hidden />
                                            ) : (
                                                <Lightbulb className="text-primary size-5 shrink-0" aria-hidden />
                                            )}
                                            {label}
                                        </button>
                                    ))}
                                </div>
                                <InputError message={allErrors.innovator_type} />
                                {data.innovator_type === 'university' && (
                                    <div className="grid items-start gap-3 sm:grid-cols-[1fr_9rem]">
                                        <div className="grid content-start gap-2">
                                            <Label htmlFor="institution">University or college</Label>
                                            <Input
                                                id="institution"
                                                placeholder="e.g. University of Johannesburg"
                                                value={data.institution}
                                                onChange={(e) => setData('institution', e.target.value)}
                                            />
                                            <InputError message={allErrors.institution} />
                                        </div>
                                        <div className="grid content-start gap-2">
                                            <Label htmlFor="study_year">Year of study</Label>
                                            <Input
                                                id="study_year"
                                                type="number"
                                                inputMode="numeric"
                                                min={1}
                                                max={8}
                                                placeholder="1"
                                                value={data.study_year}
                                                onChange={(e) => setData('study_year', e.target.value)}
                                            />
                                            <InputError message={allErrors.study_year} />
                                        </div>
                                    </div>
                                )}
                            </fieldset>
                        )}
                    </>
                )}

                {step === 1 && (
                    <>
                        {!social && <SocialButtons verb="Sign up" />}
                        <div className="grid gap-2">
                            <Label htmlFor="name">Full name</Label>
                            <Input
                                id="name"
                                autoComplete="name"
                                placeholder="As on your ID"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                autoFocus
                            />
                            <InputError message={allErrors.name} />
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    autoComplete="email"
                                    placeholder="you@example.com"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                />
                                <InputError message={allErrors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="mobile">Mobile number</Label>
                                <div className="border-input focus-within:ring-ring focus-within:ring-offset-background flex h-11 overflow-hidden rounded-md border focus-within:ring-2 focus-within:ring-offset-2">
                                    <span className="bg-muted text-muted-foreground flex items-center gap-1.5 border-r px-3 text-sm font-medium">
                                        <span aria-hidden>🇿🇦</span> +27
                                    </span>
                                    <input
                                        id="mobile"
                                        type="tel"
                                        inputMode="tel"
                                        autoComplete="tel-national"
                                        placeholder="82 123 4567"
                                        value={data.mobile}
                                        onChange={(e) => setData('mobile', e.target.value)}
                                        className="placeholder:text-muted-foreground min-w-0 flex-1 bg-transparent px-3 text-base outline-hidden md:text-sm"
                                    />
                                </div>
                                <InputError message={allErrors.mobile} />
                            </div>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="date_of_birth">Date of birth</Label>
                            <DateInput
                                id="date_of_birth"
                                autoComplete="bday"
                                value={data.date_of_birth}
                                className="sm:max-w-[14rem]"
                                onValue={(v) => setData('date_of_birth', v)}
                            />
                            <InputError message={allErrors.date_of_birth} />
                            {age !== null && age < 18 && age >= 10 && (
                                <p className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900" role="status">
                                    Because you are under 18, we will ask a parent or guardian to agree before you can start. You can still create
                                    your account now.
                                </p>
                            )}
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    id="password"
                                    autoComplete="new-password"
                                    placeholder="At least 8 characters"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                />
                                <InputError message={allErrors.password} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">Confirm password</Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    autoComplete="new-password"
                                    placeholder="Type it again"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                />
                                <InputError message={allErrors.password_confirmation} />
                            </div>
                        </div>
                        <PasswordStrength password={data.password} />
                    </>
                )}

                {step === 2 && (
                    <>
                        <fieldset className="grid gap-3">
                            <legend className="mb-1 text-sm font-semibold">Send my codes and reminders by</legend>
                            <div className="grid grid-cols-2 gap-3">
                                {(['whatsapp', 'sms'] as const).map((channel) => {
                                    const Icon = channel === 'whatsapp' ? MessageCircle : Smartphone;
                                    const on = data.preferred_channel === channel;
                                    return (
                                        <button
                                            key={channel}
                                            type="button"
                                            role="radio"
                                            aria-checked={on}
                                            onClick={() => setData('preferred_channel', channel)}
                                            className={cn(
                                                'flex min-h-14 items-center gap-3 rounded-xl border-2 px-4 text-left text-sm font-semibold transition-colors',
                                                on ? 'border-primary bg-primary/[0.06]' : 'border-border hover:border-primary/40',
                                            )}
                                        >
                                            <Icon className="text-primary size-5" aria-hidden />
                                            <span>
                                                {channel === 'whatsapp' ? 'WhatsApp' : 'SMS'}
                                                <span className="text-muted-foreground block text-xs font-normal">
                                                    {channel === 'whatsapp' ? 'Uses less data' : 'Works on any phone'}
                                                </span>
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </fieldset>

                        <div className="grid gap-2">
                            <Label htmlFor="invitation_code">
                                Invitation or referral code <span className="text-muted-foreground font-normal">(optional)</span>
                            </Label>
                            <Input
                                id="invitation_code"
                                placeholder="From your campus chapter, hub or mentor"
                                value={data.invitation_code}
                                onChange={(e) => setData('invitation_code', e.target.value)}
                            />
                            <InputError message={allErrors.invitation_code} />
                        </div>

                        <div className="bg-muted/40 grid gap-3 rounded-2xl border p-4">
                            <p className="flex items-center gap-2 text-sm font-semibold">
                                <BadgeCheck className="text-primary size-4" aria-hidden /> Your summary
                            </p>
                            <dl className="grid gap-1.5 text-sm sm:grid-cols-[8rem_1fr]">
                                <dt className="text-muted-foreground">Roles</dt>
                                <dd>{data.roles.map((r) => ROLE_INFO[r]?.title ?? r).join(', ')}</dd>
                                <dt className="text-muted-foreground">Name</dt>
                                <dd>{data.name}</dd>
                                <dt className="text-muted-foreground">Email</dt>
                                <dd className="break-all">{data.email}</dd>
                                <dt className="text-muted-foreground">Mobile</dt>
                                <dd>{toInternational(data.mobile).replace(/^\+27(\d{2})(\d{3})(\d{4})$/, '+27 $1 $2 $3')}</dd>
                            </dl>
                        </div>

                        <label className="flex cursor-pointer items-start gap-3 text-sm">
                            <Checkbox
                                className="mt-0.5"
                                checked={data.accept_terms}
                                onCheckedChange={(v) => setData('accept_terms', v === true)}
                                aria-label="Accept terms"
                            />
                            <span>
                                I agree to the{' '}
                                <a href="/terms" target="_blank" className="text-primary font-medium underline-offset-4 hover:underline">
                                    terms of use
                                </a>{' '}
                                and the{' '}
                                <a href="/privacy" target="_blank" className="text-primary font-medium underline-offset-4 hover:underline">
                                    privacy notice
                                </a>
                                .
                            </span>
                        </label>
                        <InputError message={allErrors.accept_terms} />
                        {/* S24 POPIA permission, asked on its own rather than bundled with the terms. */}
                        <div className="bg-muted/40 space-y-3 rounded-xl border p-3">
                            <details>
                                <summary className="cursor-pointer text-sm font-medium">What we hold about you, and why</summary>
                                <div className="mt-2">
                                    <DataStatement parts={SIGN_UP_STATEMENT} compact />
                                </div>
                            </details>
                            <label className="flex cursor-pointer items-start gap-3 text-sm">
                                <Checkbox
                                    className="mt-0.5"
                                    checked={data.accept_data}
                                    onCheckedChange={(v) => setData('accept_data', v === true)}
                                    aria-label="Give permission to hold my information"
                                />
                                <span>
                                    I give Grassroots Enterprise permission to hold and use my personal information as described, under POPIA.
                                </span>
                            </label>
                        </div>
                        <InputError message={allErrors.accept_data} />
                    </>
                )}

                <div className="flex items-center gap-3 pt-1">
                    {step > 0 && (
                        <Button type="button" variant="outline" size="lg" className="h-11" onClick={() => setStep((s) => s - 1)}>
                            <ArrowLeft className="size-4" aria-hidden /> Back
                        </Button>
                    )}
                    <Button type="submit" size="lg" className="h-11 flex-1 text-base" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {step < STEPS.length - 1 ? 'Continue' : 'Create my account'}
                        {!processing && <ArrowRight className="size-4" aria-hidden />}
                    </Button>
                </div>

                <p className="text-muted-foreground text-center text-sm">
                    Already have an account?{' '}
                    <TextLink href={route('login')} className="font-semibold">
                        Log in
                    </TextLink>
                </p>
            </form>
        </AuthLayout>
    );
}
