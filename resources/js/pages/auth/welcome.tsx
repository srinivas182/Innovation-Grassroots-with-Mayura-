import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

/** S7-B2 After an assisted sign-up at a hub, the person chooses their own password from the link on their phone. */
export default function Welcome({ name, action }: { name: string; action: string }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [terms, setTerms] = useState(false);

    return (
        <AuthLayout title={`Welcome, ${name}`} description="Choose your own password. Nobody at the hub will see it.">
            <Head title="Choose your password" />
            <form
                className="grid gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.post(action, { password, password_confirmation: confirmation, accept_terms: terms });
                }}
            >
                <div className="grid gap-2">
                    <Label htmlFor="password">Password</Label>
                    <Input
                        id="password"
                        type="password"
                        autoComplete="new-password"
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                        autoFocus
                    />
                    <InputError message={errors.password} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="password_confirmation">Type it again</Label>
                    <Input
                        id="password_confirmation"
                        type="password"
                        autoComplete="new-password"
                        value={confirmation}
                        onChange={(e) => setConfirmation(e.target.value)}
                    />
                </div>
                <label className="flex items-start gap-2 text-sm">
                    <Checkbox className="mt-0.5" checked={terms} onCheckedChange={(v) => setTerms(v === true)} aria-label="I accept" />
                    <span>
                        I accept the <a href="/p/terms">terms</a> and the <a href="/p/privacy">privacy notice</a>.
                    </span>
                </label>
                <InputError message={errors.accept_terms} />
                <Button type="submit">Save and continue</Button>
            </form>
        </AuthLayout>
    );
}
