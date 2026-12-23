import { typeMobile } from '@/lib/phone';
import { Head, useForm, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { label } from '@/lib/labels';
import { type SharedData } from '@/types';

interface Props {
    invitation: { guardianName: string; mobile: string; status: 'invited' | 'consented' | 'withdrawn' | 'declined'; invitedAt: string } | null;
    relationships: string[];
}

const pretty = (s: string) => label(s);

export default function PendingGuardian({ invitation, relationships }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ guardian_name: '', guardian_mobile: '', relationship: relationships[0], channel: 'whatsapp' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('identity.guardian.invite'), { preserveScroll: true });
    };
    const withdrawn = invitation?.status === 'withdrawn';

    return (
        <AuthLayout
            title={withdrawn ? 'Your account is paused' : 'Ask a parent or guardian'}
            description={
                withdrawn
                    ? 'Your parent or guardian withdrew their consent. Ask them, or another guardian, to agree again.'
                    : 'Because you are under 18, a parent or guardian needs to agree before you can start.'
            }
        >
            <Head title="Guardian consent" />
            {invitation && invitation.status === 'invited' && (
                <div className="bg-muted/50 flex gap-3 rounded-xl p-4 text-sm" role="status">
                    <ShieldCheck className="text-primary size-6 shrink-0" aria-hidden />
                    <p>
                        We sent an invitation to {invitation.guardianName} ({invitation.mobile}) {invitation.invitedAt}. Your account opens as soon as
                        they agree.
                    </p>
                </div>
            )}
            {flash?.status === 'guardian-invited' && <p className="text-center text-sm text-green-700 dark:text-green-300">Invitation sent.</p>}
            <form onSubmit={submit} className="grid gap-4">
                <p className="text-sm font-medium">{invitation ? 'Send a new invitation' : 'Who should we ask?'}</p>
                <div className="grid gap-2">
                    <Label htmlFor="guardian_name">Their full name</Label>
                    <Input id="guardian_name" value={form.data.guardian_name} onChange={(e) => form.setData('guardian_name', e.target.value)} />
                    <InputError message={form.errors.guardian_name} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="guardian_mobile">Their mobile number</Label>
                    <Input
                        id="guardian_mobile"
                        type="tel"
                        inputMode="tel"
                        placeholder="082 123 4567"
                        value={form.data.guardian_mobile}
                        onChange={(e) => form.setData('guardian_mobile', typeMobile(e.target.value))}
                        maxLength={16}
                    />
                    <InputError message={form.errors.guardian_mobile} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="relationship">They are my</Label>
                    <select
                        id="relationship"
                        className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                        value={form.data.relationship}
                        onChange={(e) => form.setData('relationship', e.target.value)}
                    >
                        {relationships.map((r) => (
                            <option key={r} value={r}>
                                {pretty(r)}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Send by">
                    {(['whatsapp', 'sms'] as const).map((c) => (
                        <Button
                            key={c}
                            type="button"
                            variant={form.data.channel === c ? 'default' : 'outline'}
                            aria-pressed={form.data.channel === c}
                            onClick={() => form.setData('channel', c)}
                        >
                            {c === 'whatsapp' ? 'WhatsApp' : 'SMS'}
                        </Button>
                    ))}
                </div>
                <Button type="submit" disabled={form.processing}>
                    Send invitation
                </Button>
            </form>
            <TextLink href={route('logout')} method="post" as="button" className="mx-auto text-sm">
                Log out
            </TextLink>
        </AuthLayout>
    );
}
