import { Head, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Briefcase,
    Building2,
    Check,
    GraduationCap,
    HandCoins,
    HandHeart,
    Landmark,
    Lightbulb,
    LoaderCircle,
    MapPin,
    Megaphone,
    MessageCircle,
    Smartphone,
    User,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';

import { AddressBox } from '@/components/address-box';
import { FormStatus } from '@/components/auth/form-status';
import { PasswordStrength } from '@/components/auth/password-strength';
import { SocialButtons } from '@/components/auth/social-buttons';
import CampusPicker, { type CampusOption } from '@/components/campus-picker';
import { IndustryPicker } from '@/components/industry-picker';
import InputError from '@/components/input-error';
import { DataStatement, SIGN_UP_STATEMENT } from '@/components/privacy/data-statement';
import { SearchSelect } from '@/components/search-select';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import AuthLayout from '@/layouts/auth-layout';
import { focusFirstError } from '@/lib/focus-error';
import { completeSouthAfricanMobile, typeMobile } from '@/lib/phone';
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
    // S25 Part B
    industries: string[];
    assistance: string[];
    idea_summary: string;
    organisation_id: string;
    organisation_name: string;
    gender: string;
    country: string;
    province: string;
    municipality_code: string;
    region: string;
    city: string;
    suburb: string;
    street: string;
    postal_code: string;
    // S27
    campus_id: string;
    sponsor_type: string;
};

type Municipality = { code: string; name: string; district: string | null };
type OrgOption = { id: number; name: string; type: string };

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
    campus_ambassador: {
        icon: Megaphone,
        title: 'Campus ambassador',
        blurb: 'Bring students on your campus to the platform.',
        gets: ['Your own campus and referral link', 'A leaderboard for your chapter', 'Rewards paid by sponsors'],
    },
    sponsor: {
        icon: HandHeart,
        title: 'Sponsor / funder',
        blurb: 'Departments, SETAs, companies and foundations.',
        gets: ['Fund campus ambassadors and programmes', 'Approve payouts in your sponsor portal', 'Impact reports with totals only'],
    },
    service_provider: {
        icon: Briefcase,
        title: 'Service provider',
        blurb: 'Legal, accounting, design and more.',
        gets: ['A verified listing', 'Requests from funded ventures', 'Reviews that build trust'],
    },
};

const PRIMARY = ['innovator', 'mentor', 'investor'];
/** S25 Part B Two paths: people choose one personal role, organisations one organisation role. */
const PEOPLE = ['innovator', 'mentor', 'investor', 'idea_buyer', 'campus_ambassador'];
const ORGANISATIONS = ['organisation_admin', 'corporate_admin', 'sponsor', 'service_provider'];
/** S28 Only investors may live outside South Africa. */
const ABROAD_OK = ['investor'];
const NEEDS_INDUSTRIES = ['innovator', 'mentor', 'investor', 'idea_buyer'];
const STEPS = ['Your role', 'About your role', 'Where you are', 'Your account'];
const DRAFT_KEY = 'ge.signup.v2';
/** S27 An idea needs enough words for a mentor to understand it. */
const IDEA_MIN = 30;
/** S27 How many kinds of help show before "Show all". */
const HELP_SHOWN = 6;
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-base md:text-sm';

/** Which step each server field lives on, so an error returns the person to the right place. */
const FIELD_STEP: Record<string, number> = {
    roles: 0,
    innovator_type: 1,
    institution: 1,
    study_year: 1,
    industries: 1,
    assistance: 1,
    idea_summary: 1,
    organisation_id: 1,
    organisation_name: 1,
    campus_id: 1,
    sponsor_type: 1,
    gender: 2,
    country: 2,
    province: 2,
    municipality_code: 2,
    region: 2,
    city: 2,
    suburb: 2,
    street: 2,
    postal_code: 2,
    name: 3,
    email: 3,
    mobile: 3,
    date_of_birth: 3,
    password: 3,
    password_confirmation: 3,
    preferred_channel: 3,
    invitation_code: 3,
    accept_terms: 3,
    accept_data: 3,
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
function toInternational(mobile: string, abroad = false): string {
    const trimmed = mobile.trim();
    if (abroad) return `+${trimmed.replace(/\D/g, '')}`;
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
    // S25 Part B One main role: the cards behave as radio buttons.
    const info = ROLE_INFO[value];
    if (!info) return null;
    const Icon = info.icon;

    return (
        <button
            type="button"
            role="radio"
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
                    selected ? 'bg-primary text-white' : 'bg-primary/10 text-[#0b5f46] dark:text-emerald-200',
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
            <div className="grid grid-cols-5 gap-1.5" aria-hidden>
                {[0, 1, 2, 3, 4].map((i) => (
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
    industries = [],
    assistance = {},
    genders = {},
    provinces = [],
    municipalities = {},
    countries = [],
    organisations = { mentor: [], student: [] },
    campuses = [],
    sponsorTypes = {},
}: {
    roles: Option[];
    innovatorTypes: Record<string, string>;
    social?: { provider: string; name: string; email: string } | null;
    status?: string | null;
    industries?: string[];
    assistance?: Record<string, string>;
    genders?: Record<string, string>;
    provinces?: { value: string; label: string }[];
    municipalities?: Record<string, Municipality[]>;
    countries?: { value: string; label: string }[];
    organisations?: { mentor: OrgOption[]; student: OrgOption[] };
    campuses?: CampusOption[];
    sponsorTypes?: Record<string, string>;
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
            (typeof window !== 'undefined'
                ? new URLSearchParams(window.location.search)
                      .getAll('role')
                      .filter((r) => r in ROLE_INFO)
                      .slice(0, 1)
                : []),
        innovator_type: draft.innovator_type ?? '',
        institution: draft.institution ?? '',
        study_year: draft.study_year ?? '',
        preferred_channel: draft.preferred_channel ?? 'whatsapp',
        invitation_code: invitation || draft.invitation_code || '',
        accept_terms: false,
        accept_data: false,
        industries: draft.industries ?? [],
        assistance: draft.assistance ?? [],
        idea_summary: draft.idea_summary ?? '',
        organisation_id: draft.organisation_id ?? '',
        organisation_name: draft.organisation_name ?? '',
        gender: draft.gender ?? '',
        country: draft.country ?? 'ZA',
        province: draft.province ?? '',
        municipality_code: draft.municipality_code ?? '',
        region: draft.region ?? '',
        city: draft.city ?? '',
        suburb: draft.suburb ?? '',
        street: draft.street ?? '',
        postal_code: draft.postal_code ?? '',
        campus_id: draft.campus_id ?? '',
        sponsor_type: draft.sponsor_type ?? '',
    });
    const role = data.roles[0] ?? '';
    const [path, setPath] = useState<'person' | 'organisation'>(ORGANISATIONS.includes(role) ? 'organisation' : 'person');
    const abroad = ABROAD_OK.includes(role) && data.country !== 'ZA';
    const municipality = (municipalities[data.province] ?? []).find((m) => m.code === data.municipality_code);
    const orgKind = role === 'mentor' ? 'mentor' : role === 'innovator' ? 'student' : null;
    const orgOptions = orgKind ? organisations[orgKind] : [];

    const [step, setStep] = useState(0);
    // S27 Each step starts at the top, so nobody has to scroll back up to find the first question.
    useEffect(() => {
        if (typeof window !== 'undefined') window.scrollTo({ top: 0, behavior: 'instant' as ScrollBehavior });
    }, [step]);
    const [notListed, setNotListed] = useState(Boolean(draft.institution) && !draft.campus_id);
    const [partOf, setPartOf] = useState<'yes' | 'no' | ''>(draft.organisation_id || draft.organisation_name ? 'yes' : '');
    const [allHelp, setAllHelp] = useState(false);
    const [orgOther, setOrgOther] = useState(!draft.organisation_id && Boolean(draft.organisation_name));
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
        const steps = Object.keys(errors).map((f) => FIELD_STEP[f.split('.')[0]] ?? STEPS.length - 1);
        if (steps.length > 0) setStep(Math.min(...steps));
    }, [errors]);

    const chooseRole = (value: string) => {
        setLocalErrors({});
        setData((d) => ({ ...d, roles: [value], organisation_id: '', country: ABROAD_OK.includes(value) ? d.country : 'ZA' }));
    };

    const check = (fields: Record<string, string | false>) => {
        const found = Object.fromEntries(Object.entries(fields).filter((e): e is [string, string] => Boolean(e[1])));
        setLocalErrors(found);
        return Object.keys(found).length === 0;
    };

    const next = () => {
        const ok =
            step === 0
                ? check({ roles: data.roles.length === 0 && 'Choose how you will use the platform.' })
                : step === 1
                  ? check({
                        innovator_type: role === 'innovator' && !data.innovator_type && 'Tell us which describes you.',
                        institution:
                            data.innovator_type === 'university' &&
                            role === 'innovator' &&
                            (notListed ? !data.institution.trim() : !data.campus_id) &&
                            'Choose your university or college.',
                        idea_summary:
                            role === 'innovator' &&
                            data.idea_summary.trim().length < IDEA_MIN &&
                            `Describe your idea in at least ${IDEA_MIN} characters, so mentors understand it.`,
                        industries: NEEDS_INDUSTRIES.includes(role) && data.industries.length === 0 && 'Choose at least one industry.',
                        assistance:
                            (role === 'innovator' || role === 'mentor') &&
                            data.assistance.length === 0 &&
                            (role === 'mentor' ? 'Choose at least one way you can help.' : 'Choose at least one kind of help you want.'),
                        organisation_name: ORGANISATIONS.includes(role) && !data.organisation_name.trim() && 'Enter the name of your organisation.',
                        campus_id: role === 'campus_ambassador' && !data.campus_id && 'Choose your campus.',
                        sponsor_type: role === 'sponsor' && !data.sponsor_type && 'Choose what kind of organisation you are.',
                    })
                  : step === 2
                    ? check({
                          gender: !data.gender && 'Choose an answer, or "Prefer not to say".',
                          province: !abroad && !data.province && 'Choose your province.',
                          municipality_code: !abroad && !data.municipality_code && 'Choose your municipality.',
                          region: abroad && !data.region.trim() && 'Enter your state, province or region.',
                          city: abroad && !data.city.trim() && 'Enter your city or town.',
                          suburb: !abroad && !data.suburb.trim() && 'Enter your suburb, township or town.',
                          street: !data.street.trim() && 'Enter your street address.',
                          postal_code: abroad
                              ? !data.postal_code.trim() && 'Enter your postal code.'
                              : !/^\d{4}$/.test(data.postal_code.trim()) && 'A South African postal code has 4 digits.',
                      })
                    : check({
                          name: !data.name.trim() && 'Enter your full name.',
                          email: !/^\S+@\S+\.\S+$/.test(data.email) && 'Enter a valid email address.',
                          mobile: abroad
                              ? !/^\+[1-9]\d{7,14}$/.test(data.mobile.replace(/\s/g, '')) &&
                                'Enter your number with its country code, for example +44 7700 900123.'
                              : !completeSouthAfricanMobile(data.mobile) &&
                                'Enter a South African mobile number: 10 digits, for example 082 123 4567.',
                          date_of_birth:
                              (!data.date_of_birth && 'Enter your date of birth.') ||
                              (age !== null && age < 10 && 'Check your date of birth: you must be at least 10 years old.'),
                          password: data.password.length < 8 && 'Use at least 8 characters.',
                          password_confirmation: data.password !== data.password_confirmation && 'The two passwords do not match.',
                      });
        if (ok) setStep((s) => s + 1);
        else focusFirstError();
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (step < STEPS.length - 1) {
            next();
            return;
        }
        if (
            !check({
                name: !data.name.trim() && 'Enter your full name.',
                email: !/^\S+@\S+\.\S+$/.test(data.email) && 'Enter a valid email address.',
                mobile:
                    !(abroad ? /^\+[1-9]\d{7,14}$/.test(data.mobile.replace(/\s/g, '')) : completeSouthAfricanMobile(data.mobile)) &&
                    'Enter your mobile number.',
                date_of_birth:
                    (!data.date_of_birth && 'Enter your date of birth.') ||
                    (age !== null && age < 10 && 'Check your date of birth: you must be at least 10 years old.'),
                password: data.password.length < 8 && 'Use at least 8 characters.',
                password_confirmation: data.password !== data.password_confirmation && 'The two passwords do not match.',
                accept_terms: !data.accept_terms && 'Please accept the terms to continue.',
                accept_data:
                    !data.accept_data && 'Tick the box to give us permission to hold your information. We cannot open an account without it.',
            })
        ) {
            focusFirstError();
            return;
        }
        transform((d) => {
            // S28 Send only the chosen role's answers (the form keeps others the person looked at first).
            const sent: Record<string, unknown> = { ...d, mobile: toInternational(d.mobile, abroad) };
            if (role !== 'innovator') for (const f of ['innovator_type', 'institution', 'study_year', 'idea_summary']) delete sent[f];
            if (role !== 'innovator' && role !== 'campus_ambassador') delete sent.campus_id;
            if (role !== 'sponsor') delete sent.sponsor_type;
            return sent as typeof d;
        });
        post(route('register'), {
            onSuccess: () => {
                try {
                    window.localStorage.removeItem(DRAFT_KEY);
                } catch {
                    // ignore
                }
            },
            onError: () => focusFirstError(),
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    const titles = [
        ['Join Grassroots Enterprise', 'Free to join. Are you joining as a person, or registering an organisation?'],
        [ROLE_INFO[role]?.title ?? 'About your role', 'A few questions so we can match you with the right people.'],
        ['Where you are', 'For matching and for our impact reports. Only HQ sees totals; nobody else sees your address.'],
        ['Create your account', 'You will use these details to log in.'],
    ];

    return (
        <AuthLayout title={titles[step][0]} description={titles[step][1]} wide aside={<RolePanel roles={data.roles} />}>
            <Head title="Create account" />
            <Stepper step={step} />
            {/* S28 Server answers that no box on this step shows still get said, so "Create my account" never just jumps back. */}
            {Object.keys(errors).length > 0 && (
                <div role="alert" className="border-destructive/40 bg-destructive/5 text-destructive mb-6 rounded-md border p-3 text-sm">
                    <p className="font-medium">Please check these and try again:</p>
                    <ul className="mt-1 list-disc pl-5">
                        {[...new Set(Object.values(errors))].map((m) => (
                            <li key={m}>{m}</li>
                        ))}
                    </ul>
                </div>
            )}

            <FormStatus message={social ? `Connected with ${social.provider}. Finish a few details to create your account.` : status} tone="info" />

            <form onSubmit={submit} noValidate className="grid gap-6">
                {step === 0 && (
                    <>
                        {/* S25 Part B First choose the path, then one role on it. */}
                        <div className="grid grid-cols-2 gap-3" role="radiogroup" aria-label="How are you joining?">
                            {(
                                [
                                    ['person', User, 'Join as a person', 'Student, innovator, mentor, investor or idea buyer'],
                                    [
                                        'organisation',
                                        Building2,
                                        'Register an organisation',
                                        'Support organisation, corporate, municipality or service provider',
                                    ],
                                ] as const
                            ).map(([value, Icon, title, hint]) => (
                                <button
                                    key={value}
                                    type="button"
                                    role="radio"
                                    aria-checked={path === value}
                                    onClick={() => {
                                        setPath(value);
                                        if (!(value === 'person' ? PEOPLE : ORGANISATIONS).includes(role)) setData('roles', []);
                                    }}
                                    className={cn(
                                        'flex min-h-20 flex-col items-start gap-1 rounded-2xl border-2 p-4 text-left transition-colors',
                                        path === value ? 'border-primary bg-primary/[0.06]' : 'border-border hover:border-primary/40',
                                    )}
                                >
                                    <Icon className="text-primary size-5" aria-hidden />
                                    <span className="font-semibold">{title}</span>
                                    <span className="text-muted-foreground text-xs">{hint}</span>
                                </button>
                            ))}
                        </div>
                        <fieldset className="grid gap-3">
                            <legend className="mb-2 text-sm font-semibold">{path === 'person' ? 'I am joining as' : 'We are'}</legend>
                            <div className="grid gap-3 sm:grid-cols-2" role="radiogroup">
                                {(path === 'person' ? PEOPLE : ORGANISATIONS)
                                    .filter((v) => available.has(v))
                                    .map((v) => (
                                        <RoleCard
                                            key={v}
                                            value={v}
                                            large={PRIMARY.includes(v)}
                                            selected={role === v}
                                            onToggle={() => chooseRole(v)}
                                        />
                                    ))}
                            </div>
                            <InputError message={allErrors.roles} />
                            <p className="text-muted-foreground text-xs">
                                You can add another role later in Settings, for example a mentor who also invests.
                            </p>
                        </fieldset>
                    </>
                )}

                {step === 1 && (
                    <>
                        {role === 'innovator' && (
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
                                            <Label htmlFor="institution">University or college campus</Label>
                                            {notListed ? (
                                                <Input
                                                    id="institution"
                                                    placeholder="Name of your college and campus"
                                                    value={data.institution}
                                                    onChange={(e) => setData('institution', e.target.value)}
                                                />
                                            ) : (
                                                <CampusPicker
                                                    id="institution"
                                                    campuses={campuses}
                                                    value={data.campus_id ? Number(data.campus_id) : null}
                                                    onChange={(id) => setData((d) => ({ ...d, campus_id: String(id), institution: '' }))}
                                                    province={data.province}
                                                    invalid={!!allErrors.institution}
                                                />
                                            )}
                                            <button
                                                type="button"
                                                className="text-primary justify-self-start text-xs underline"
                                                onClick={() => {
                                                    setNotListed((v) => !v);
                                                    setData((d) => ({ ...d, campus_id: '', institution: '' }));
                                                }}
                                            >
                                                {notListed ? 'Choose from the list instead' : 'My college is not on the list'}
                                            </button>
                                            <InputError message={allErrors.institution ?? allErrors.campus_id} />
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

                        {role === 'innovator' && (
                            <div className="grid gap-2">
                                <Label htmlFor="idea_summary">Your idea in a sentence or two</Label>
                                <textarea
                                    id="idea_summary"
                                    rows={3}
                                    maxLength={280}
                                    placeholder="For example: a solar fridge that lets spaza shops sell cold drinks without load-shedding losses"
                                    value={data.idea_summary}
                                    onChange={(e) => setData('idea_summary', e.target.value)}
                                    className="border-input bg-background rounded-md border px-3 py-2 text-base md:text-sm"
                                />
                                <p className="text-muted-foreground text-xs">
                                    {data.idea_summary.trim().length < IDEA_MIN
                                        ? `At least ${IDEA_MIN} characters (${data.idea_summary.trim().length} so far).`
                                        : `${data.idea_summary.length} of 280.`}{' '}
                                    Mentors see this when you apply.
                                </p>
                                <InputError message={allErrors.idea_summary} />
                            </div>
                        )}

                        {NEEDS_INDUSTRIES.includes(role) && (
                            <div className="grid gap-2">
                                <Label>
                                    {role === 'innovator'
                                        ? 'Which industry is your idea in?'
                                        : role === 'mentor'
                                          ? 'Industries you mentor in'
                                          : role === 'investor'
                                            ? 'Industries you invest in'
                                            : 'Industries you are interested in'}
                                </Label>
                                <IndustryPicker
                                    name="Industries"
                                    options={industries}
                                    value={data.industries}
                                    onChange={(v) => setData('industries', v)}
                                    max={role === 'innovator' ? 3 : 10}
                                    invalid={Boolean(allErrors.industries)}
                                />
                                <InputError message={allErrors.industries} />
                            </div>
                        )}

                        {(role === 'innovator' || role === 'mentor') && (
                            <div className="grid gap-2">
                                <Label>{role === 'mentor' ? 'How you can help' : 'What help do you want from a mentor?'}</Label>
                                {/* S27 Two to a row on phones, first six shown, so the list does not run for screens. */}
                                <div
                                    className="grid grid-cols-2 gap-2"
                                    role="group"
                                    aria-label={role === 'mentor' ? 'How you can help' : 'Help you want'}
                                >
                                    {Object.entries(assistance)
                                        .filter(([value], i) => allHelp || i < HELP_SHOWN || data.assistance.includes(value))
                                        .map(([value, text]) => {
                                            const on = data.assistance.includes(value);
                                            return (
                                                <button
                                                    key={value}
                                                    type="button"
                                                    aria-pressed={on}
                                                    onClick={() =>
                                                        setData(
                                                            'assistance',
                                                            on ? data.assistance.filter((a) => a !== value) : [...data.assistance, value],
                                                        )
                                                    }
                                                    className={cn(
                                                        'flex min-h-11 items-center gap-2 rounded-lg border px-3 py-2 text-left text-sm leading-snug transition-colors',
                                                        on
                                                            ? 'border-primary bg-primary/10 ring-primary font-medium ring-1'
                                                            : 'bg-background hover:bg-muted',
                                                    )}
                                                >
                                                    <span
                                                        className={cn(
                                                            'flex size-4 shrink-0 items-center justify-center rounded border',
                                                            on ? 'border-primary bg-primary text-primary-foreground' : 'border-input',
                                                        )}
                                                        aria-hidden
                                                    >
                                                        {on && <Check className="size-3" />}
                                                    </span>
                                                    {text}
                                                </button>
                                            );
                                        })}
                                </div>
                                {Object.keys(assistance).length > HELP_SHOWN && (
                                    <button
                                        type="button"
                                        className="text-primary justify-self-start text-sm underline"
                                        onClick={() => setAllHelp((v) => !v)}
                                    >
                                        {allHelp ? 'Show fewer' : `Show all ${Object.keys(assistance).length}`}
                                    </button>
                                )}
                                <InputError message={allErrors.assistance} />
                            </div>
                        )}

                        {orgKind && (
                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    {role === 'mentor'
                                        ? 'Do you mentor with an organisation, such as an incubator or company?'
                                        : 'Are you part of an incubator, hub or programme?'}{' '}
                                    <span className="text-muted-foreground font-normal">(optional)</span>
                                </legend>
                                <div className="grid grid-cols-2 gap-2" role="radiogroup">
                                    {(['no', 'yes'] as const).map((answer) => (
                                        <button
                                            key={answer}
                                            type="button"
                                            role="radio"
                                            aria-checked={partOf === answer}
                                            onClick={() => {
                                                setPartOf(answer);
                                                if (answer === 'no') {
                                                    setOrgOther(false);
                                                    setData((d) => ({ ...d, organisation_id: '', organisation_name: '' }));
                                                }
                                            }}
                                            className={cn(
                                                'h-11 rounded-md border text-sm font-medium',
                                                partOf === answer ? 'border-primary bg-primary/5 ring-primary ring-1' : 'hover:bg-muted',
                                            )}
                                        >
                                            {answer === 'yes' ? 'Yes' : 'No'}
                                        </button>
                                    ))}
                                </div>
                                {partOf === 'yes' && (
                                    <div className="grid gap-2">
                                        <SearchSelect
                                            id="organisation_id"
                                            options={[
                                                ...orgOptions.map((o) => ({ value: String(o.id), label: o.name })),
                                                { value: 'other', label: 'It is not on the list' },
                                            ]}
                                            value={data.organisation_id || (orgOther ? 'other' : '')}
                                            onChange={(v) => {
                                                setOrgOther(v === 'other');
                                                setData((d) => ({ ...d, organisation_id: v === 'other' ? '' : v, organisation_name: '' }));
                                            }}
                                            placeholder="Type its name"
                                        />
                                        {orgOther && (
                                            <Input
                                                aria-label="Name of the incubator, hub or programme"
                                                placeholder="Its name, for example Riversands Incubation Hub"
                                                value={data.organisation_name}
                                                onChange={(e) => setData('organisation_name', e.target.value)}
                                            />
                                        )}
                                        <p className="text-muted-foreground text-xs">
                                            {data.organisation_id
                                                ? 'They will be asked to confirm you. You can start using the platform straight away.'
                                                : 'Organisations HQ has checked are listed. If yours is not, type its name and HQ will invite them.'}
                                        </p>
                                    </div>
                                )}
                                <InputError message={allErrors.organisation_id ?? allErrors.organisation_name} />
                            </fieldset>
                        )}

                        {role === 'campus_ambassador' && (
                            <div className="grid gap-2">
                                <Label htmlFor="campus_id">Your campus</Label>
                                <CampusPicker
                                    id="campus_id"
                                    forAmbassador
                                    campuses={campuses}
                                    value={data.campus_id ? Number(data.campus_id) : null}
                                    onChange={(id) => setData('campus_id', String(id))}
                                    province={data.province}
                                    invalid={!!allErrors.campus_id}
                                />
                                <InputError message={allErrors.campus_id} />
                            </div>
                        )}

                        {role === 'sponsor' && (
                            <div className="grid gap-2">
                                <Label htmlFor="sponsor_type">What kind of organisation are you?</Label>
                                <select
                                    id="sponsor_type"
                                    className={selectClass}
                                    value={data.sponsor_type}
                                    onChange={(e) => setData('sponsor_type', e.target.value)}
                                    aria-invalid={!!allErrors.sponsor_type}
                                >
                                    <option value="">Choose…</option>
                                    {Object.entries(sponsorTypes).map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={allErrors.sponsor_type} />
                            </div>
                        )}

                        {ORGANISATIONS.includes(role) && (
                            <div className="grid gap-2">
                                <Label htmlFor="organisation_name">Organisation name</Label>
                                <Input
                                    id="organisation_name"
                                    placeholder="As registered, for example Thusong Youth Hub NPC"
                                    value={data.organisation_name}
                                    onChange={(e) => setData('organisation_name', e.target.value)}
                                    autoFocus
                                />
                                <p className="text-muted-foreground text-xs">
                                    You will add the organisation details and documents after sign-up. HQ checks every organisation.
                                </p>
                                <InputError message={allErrors.organisation_name} />
                            </div>
                        )}
                    </>
                )}

                {step === 2 && (
                    <>
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-semibold">Gender</legend>
                            <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Gender">
                                {Object.entries(genders).map(([value, text]) => (
                                    <button
                                        key={value}
                                        type="button"
                                        role="radio"
                                        aria-checked={data.gender === value}
                                        onClick={() => setData('gender', value)}
                                        className={cn(
                                            'min-h-11 rounded-full border px-4 text-sm transition-colors',
                                            data.gender === value
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'bg-background hover:bg-muted',
                                        )}
                                    >
                                        {text}
                                    </button>
                                ))}
                            </div>
                            <InputError message={allErrors.gender} />
                        </fieldset>

                        {ABROAD_OK.includes(role) && (
                            <div className="grid gap-2">
                                <Label htmlFor="country">Country you live in</Label>
                                <select
                                    id="country"
                                    className={selectClass}
                                    value={data.country}
                                    onChange={(e) => setData((d) => ({ ...d, country: e.target.value, province: '', municipality_code: '' }))}
                                >
                                    {countries.map((c) => (
                                        <option key={c.value} value={c.value}>
                                            {c.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={allErrors.country} />
                            </div>
                        )}

                        {/* S26 Part C Type the address (Enter) or use the location icon: the boxes below fill themselves. */}
                        <AddressBox
                            abroad={abroad}
                            onFound={(a) =>
                                setData((d) => {
                                    const inSa = a.country === 'ZA' || (!a.country && !abroad);
                                    const keepCountry = !ABROAD_OK.includes(role) ? 'ZA' : (a.country ?? d.country);
                                    return {
                                        ...d,
                                        country: inSa ? 'ZA' : keepCountry,
                                        province: a.province ?? (inSa ? d.province : ''),
                                        municipality_code:
                                            a.municipality_code ?? (a.province && a.province !== d.province ? '' : d.municipality_code),
                                        region: a.region ?? d.region,
                                        city: a.city ?? d.city,
                                        suburb: a.suburb ?? d.suburb,
                                        street: a.street ?? d.street,
                                        postal_code: a.postal_code ?? d.postal_code,
                                    };
                                })
                            }
                        />
                        {!abroad ? (
                            <>
                                <div className="grid items-start gap-5 sm:grid-cols-2">
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="province">Province</Label>
                                        <select
                                            id="province"
                                            className={selectClass}
                                            value={data.province}
                                            onChange={(e) => setData((d) => ({ ...d, province: e.target.value, municipality_code: '' }))}
                                        >
                                            <option value="">Choose a province</option>
                                            {provinces.map((p) => (
                                                <option key={p.value} value={p.value}>
                                                    {p.label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={allErrors.province} />
                                    </div>
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="municipality_code">Municipality</Label>
                                        <SearchSelect
                                            id="municipality_code"
                                            options={(municipalities[data.province] ?? []).map((m) => ({
                                                value: m.code,
                                                label: m.name,
                                                keywords: m.district ?? '',
                                            }))}
                                            value={data.municipality_code}
                                            disabled={!data.province}
                                            invalid={!!allErrors.municipality_code}
                                            onChange={(v) => setData('municipality_code', v)}
                                            placeholder={data.province ? 'Type to search' : 'Choose a province first'}
                                            empty="No municipality matches. Try the town or district."
                                        />
                                        <InputError message={allErrors.municipality_code} />
                                    </div>
                                </div>
                                {municipality && (
                                    <p className="text-muted-foreground flex items-center gap-2 text-xs" role="status">
                                        <MapPin className="size-3.5" aria-hidden />
                                        {municipality.district ? `${municipality.district} District` : 'Metropolitan municipality'} ·{' '}
                                        {provinces.find((p) => p.value === data.province)?.label} · South Africa
                                    </p>
                                )}
                            </>
                        ) : (
                            <div className="grid items-start gap-5 sm:grid-cols-2">
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="region">State, province or region</Label>
                                    <Input id="region" value={data.region} onChange={(e) => setData('region', e.target.value)} />
                                    <InputError message={allErrors.region} />
                                </div>
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="city">City or town</Label>
                                    <Input id="city" value={data.city} onChange={(e) => setData('city', e.target.value)} />
                                    <InputError message={allErrors.city} />
                                </div>
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="street">Street address</Label>
                            <Input
                                id="street"
                                autoComplete="address-line1"
                                placeholder="For example 12 Vilakazi Street"
                                value={data.street}
                                onChange={(e) => setData('street', e.target.value)}
                            />
                            <InputError message={allErrors.street} />
                        </div>
                        <div className="grid items-start gap-5 sm:grid-cols-[1fr_9rem]">
                            {!abroad && (
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="suburb">Suburb, township or town</Label>
                                    <Input
                                        id="suburb"
                                        autoComplete="address-level3"
                                        placeholder="For example Orlando West"
                                        value={data.suburb}
                                        onChange={(e) => setData('suburb', e.target.value)}
                                    />
                                    <InputError message={allErrors.suburb} />
                                </div>
                            )}
                            <div className="grid content-start gap-2">
                                <Label htmlFor="postal_code">Postal code</Label>
                                <Input
                                    id="postal_code"
                                    autoComplete="postal-code"
                                    inputMode={abroad ? 'text' : 'numeric'}
                                    maxLength={abroad ? 12 : 4}
                                    placeholder={abroad ? '' : '1804'}
                                    value={data.postal_code}
                                    onChange={(e) => setData('postal_code', e.target.value)}
                                />
                                <InputError message={allErrors.postal_code} />
                            </div>
                        </div>
                    </>
                )}

                {step === 3 && (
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
                        <div className="grid items-start gap-5 sm:grid-cols-2">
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
                                    {!abroad && (
                                        <span className="bg-muted text-muted-foreground flex items-center gap-1.5 border-r px-3 text-sm font-medium">
                                            <span aria-hidden>🇿🇦</span> +27
                                        </span>
                                    )}
                                    <input
                                        id="mobile"
                                        type="tel"
                                        inputMode="tel"
                                        autoComplete="tel-national"
                                        placeholder={abroad ? '+44 7700 900123' : '82 123 4567'}
                                        value={data.mobile}
                                        onChange={(e) => setData('mobile', typeMobile(e.target.value, abroad))}
                                        maxLength={abroad ? 20 : 16}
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
                                // S57 no birthdays in the future, and nobody older than 100.
                                max={new Date().toISOString().slice(0, 10)}
                                min={`${new Date().getFullYear() - 100}-01-01`}
                                value={data.date_of_birth}
                                className="sm:max-w-[14rem]"
                                onValue={(v) => setData('date_of_birth', v)}
                            />
                            <InputError message={allErrors.date_of_birth} />
                            {age !== null && age < 18 && age >= 10 && (
                                <p
                                    className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-300"
                                    role="status"
                                >
                                    Because you are under 18, we will ask a parent or guardian to agree before you can start. You can still create
                                    your account now.
                                </p>
                            )}
                        </div>
                        <div className="grid items-start gap-5 sm:grid-cols-2">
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
