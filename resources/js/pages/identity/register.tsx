import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useMemo } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

export default function Register({ roles, innovatorTypes }: { roles: Option[]; innovatorTypes: Record<string, string> }) {
    const invitation = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('invite') ?? '') : '';
    const { data, setData, post, processing, errors, reset } = useForm<RegisterForm>({
        name: '',
        email: '',
        mobile: '',
        date_of_birth: '',
        password: '',
        password_confirmation: '',
        roles: [],
        innovator_type: '',
        institution: '',
        study_year: '',
        preferred_channel: 'whatsapp',
        invitation_code: invitation,
        accept_terms: false,
    });

    const age = useMemo(() => ageFrom(data.date_of_birth), [data.date_of_birth]);

    const toggleRole = (value: string) =>
        setData('roles', data.roles.includes(value) ? data.roles.filter((r) => r !== value) : [...data.roles, value]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('register'), { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout title="Join Grassroots Enterprise" description="Learn, build, get mentored and raise funding in one place">
            <Head title="Create account" />
            <form className="flex flex-col gap-6" onSubmit={submit} noValidate>
                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm font-medium">How will you use the platform?</legend>
                    <p className="text-muted-foreground -mt-1 mb-1 text-xs">Choose all that apply. You can switch between them later.</p>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {roles.map((role) => {
                            const checked = data.roles.includes(role.value);
                            return (
                                <label
                                    key={role.value}
                                    className={cn(
                                        'flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm transition-colors',
                                        checked ? 'border-primary bg-primary/5' : 'hover:bg-muted',
                                    )}
                                >
                                    <Checkbox checked={checked} onCheckedChange={() => toggleRole(role.value)} aria-label={role.label} />
                                    <span>
                                        {role.label}
                                        {role.hint && <span className="text-muted-foreground block text-xs">{role.hint}</span>}
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                    <InputError message={errors.roles} />
                </fieldset>

                {data.roles.includes('innovator') && (
                    <fieldset className="grid gap-3 rounded-lg border p-3">
                        <legend className="px-1 text-sm font-medium">Which describes you?</legend>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {Object.entries(innovatorTypes).map(([value, label]) => (
                                <label
                                    key={value}
                                    className={cn(
                                        'flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm',
                                        data.innovator_type === value ? 'border-primary bg-primary/5' : 'hover:bg-muted',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="innovator_type"
                                        value={value}
                                        checked={data.innovator_type === value}
                                        onChange={() => setData('innovator_type', value)}
                                        className="accent-primary size-4"
                                    />
                                    {label}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.innovator_type} />
                        {data.innovator_type === 'university' && (
                            <div className="grid gap-3 sm:grid-cols-[1fr_8rem]">
                                <div className="grid gap-2">
                                    <Label htmlFor="institution">University or college</Label>
                                    <Input id="institution" value={data.institution} onChange={(e) => setData('institution', e.target.value)} />
                                    <InputError message={errors.institution} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="study_year">Year of study</Label>
                                    <Input
                                        id="study_year"
                                        type="number"
                                        min={1}
                                        max={8}
                                        value={data.study_year}
                                        onChange={(e) => setData('study_year', e.target.value)}
                                    />
                                    <InputError message={errors.study_year} />
                                </div>
                            </div>
                        )}
                    </fieldset>
                )}

                <div className="grid gap-2">
                    <Label htmlFor="name">Full name</Label>
                    <Input
                        id="name"
                        required
                        autoComplete="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        disabled={processing}
                    />
                    <InputError message={errors.name} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            disabled={processing}
                        />
                        <InputError message={errors.email} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="mobile">Mobile number</Label>
                        <Input
                            id="mobile"
                            type="tel"
                            inputMode="tel"
                            required
                            autoComplete="tel"
                            placeholder="082 123 4567"
                            value={data.mobile}
                            onChange={(e) => setData('mobile', e.target.value)}
                            disabled={processing}
                        />
                        <InputError message={errors.mobile} />
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="date_of_birth">Date of birth</Label>
                    <Input
                        id="date_of_birth"
                        type="date"
                        required
                        autoComplete="bday"
                        value={data.date_of_birth}
                        onChange={(e) => setData('date_of_birth', e.target.value)}
                        disabled={processing}
                    />
                    <InputError message={errors.date_of_birth} />
                    {age !== null && age < 18 && age >= 10 && (
                        <p className="bg-amber/10 text-foreground rounded-md px-3 py-2 text-xs" role="status">
                            Because you are under 18, we will ask a parent or guardian to agree before you can start. You can still create your
                            account now.
                        </p>
                    )}
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="password">Password</Label>
                        <Input
                            id="password"
                            type="password"
                            required
                            autoComplete="new-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            disabled={processing}
                        />
                        <InputError message={errors.password} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">Confirm password</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            required
                            autoComplete="new-password"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            disabled={processing}
                        />
                        <InputError message={errors.password_confirmation} />
                    </div>
                </div>

                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm font-medium">Send my codes by</legend>
                    <div className="grid grid-cols-2 gap-2">
                        {(['whatsapp', 'sms'] as const).map((channel) => (
                            <label
                                key={channel}
                                className={cn(
                                    'flex min-h-11 cursor-pointer items-center justify-center rounded-lg border text-sm',
                                    data.preferred_channel === channel ? 'border-primary bg-primary/5 font-medium' : 'hover:bg-muted',
                                )}
                            >
                                <input
                                    type="radio"
                                    className="sr-only"
                                    name="preferred_channel"
                                    value={channel}
                                    checked={data.preferred_channel === channel}
                                    onChange={() => setData('preferred_channel', channel)}
                                />
                                {channel === 'whatsapp' ? 'WhatsApp' : 'SMS'}
                            </label>
                        ))}
                    </div>
                </fieldset>

                <div className="grid gap-2">
                    <Label htmlFor="invitation_code">Invitation code (optional)</Label>
                    <Input
                        id="invitation_code"
                        value={data.invitation_code}
                        onChange={(e) => setData('invitation_code', e.target.value)}
                        disabled={processing}
                    />
                    <InputError message={errors.invitation_code} />
                </div>

                <label className="flex items-start gap-3 text-sm">
                    <Checkbox
                        className="mt-0.5"
                        checked={data.accept_terms}
                        onCheckedChange={(v) => setData('accept_terms', v === true)}
                        aria-label="Accept terms"
                    />
                    <span>I agree to the terms of use and the privacy notice, and understand how my information is used under POPIA.</span>
                </label>
                <InputError message={errors.accept_terms} />

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Create account
                </Button>

                <div className="text-muted-foreground text-center text-sm">
                    Already have an account? <TextLink href={route('login')}>Log in</TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}
