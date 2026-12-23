import { Head, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type SharedData } from '@/types';

interface Props {
    categories: { value: string; label: string; channels: string[] }[];
    quietHours: boolean;
    dailyDigest: boolean;
    quiet: { from: string; until: string };
    mobileVerified: boolean;
    allowed: { whatsapp: boolean; sms: boolean; email: boolean };
}

/** ★ S6-A2 Stop a channel completely. Replying STOP on WhatsApp or SMS does the same. */
function OptOuts({ allowed }: { allowed: Props['allowed'] }) {
    const form = useForm(allowed);
    const save = (key: keyof Props['allowed'], value: boolean) => {
        form.setData(key, value);
        form.transform((d) => ({ ...d, [key]: value }));
        form.put(route('platform.notifications.opt-outs'), { preserveScroll: true });
    };

    return (
        <section className="space-y-3">
            <HeadingSmall
                title="Stop a channel"
                description="Turn a channel off to stop every message on it, whatever you chose above. Codes you ask for still arrive, and safeguarding alerts still reach you in the app and by email."
            />
            {OPT_OUTS.map(([ch, l]) => (
                <label key={ch} className="flex min-h-11 items-center gap-3 text-sm">
                    <Checkbox checked={form.data[ch]} onCheckedChange={(v) => save(ch, v === true)} aria-label={`Allow ${l} messages`} />
                    Allow {l} messages
                </label>
            ))}
            <p className="text-muted-foreground text-xs">You can also reply STOP to any WhatsApp or SMS from us, and START to opt back in.</p>
        </section>
    );
}

const OPT_OUTS = [
    ['email', 'Email'],
    ['sms', 'SMS'],
    ['whatsapp', 'WhatsApp'],
] as const;

// S17.2 Push to the Grassroots Enterprise app is a channel like the others.
const CHANNELS = [...OPT_OUTS, ['push', 'App']] as const;

export default function NotificationSettings({ categories, quietHours, dailyDigest, quiet, mobileVerified, allowed }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ channels: Record<string, string[]>; quiet_hours: boolean; daily_digest: boolean }>({
        channels: Object.fromEntries(categories.map((c) => [c.value, c.channels])),
        quiet_hours: quietHours,
        daily_digest: dailyDigest,
    });
    const toggle = (cat: string, ch: string) => {
        const current = form.data.channels[cat] ?? [];
        form.setData('channels', { ...form.data.channels, [cat]: current.includes(ch) ? current.filter((x) => x !== ch) : [...current, ch] });
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('platform.notifications.settings.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Notifications', href: '/settings/notifications' }]}>
            <Head title="Notification settings" />
            <SettingsLayout>
                <form onSubmit={submit} className="space-y-8">
                    <section className="space-y-3">
                        <HeadingSmall
                            title="How we reach you"
                            description="In-app alerts are always on. App means a notification on phones signed in to the Grassroots Enterprise app. Urgent alerts always go to the app, and to WhatsApp when no phone received them."
                        />
                        {!mobileVerified && (
                            <p className="text-sm text-amber-700 dark:text-amber-300">
                                Verify your mobile number to receive SMS and WhatsApp alerts.
                            </p>
                        )}
                        <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50">
                                    <tr>
                                        <th className="p-3 text-left font-medium">Alerts about</th>
                                        {CHANNELS.map(([, l]) => (
                                            <th key={l} className="p-3 font-medium">
                                                {l}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {categories.map((c) => (
                                        <tr key={c.value}>
                                            <th className="p-3 text-left font-normal">{c.label}</th>
                                            {CHANNELS.map(([ch, l]) => {
                                                const locked = c.value === 'safeguarding' && ch === 'email';
                                                return (
                                                    <td key={ch} className="p-3 text-center">
                                                        <Checkbox
                                                            checked={locked || (form.data.channels[c.value] ?? []).includes(ch)}
                                                            disabled={locked}
                                                            onCheckedChange={() => toggle(c.value, ch)}
                                                            aria-label={`${c.label} by ${l}`}
                                                        />
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <section className="space-y-3">
                        <HeadingSmall title="Quiet time and summaries" />
                        <label className="flex min-h-11 items-start gap-3 text-sm">
                            <Checkbox
                                className="mt-0.5"
                                checked={form.data.quiet_hours}
                                onCheckedChange={(v) => form.setData('quiet_hours', v === true)}
                                aria-label="Quiet hours"
                            />
                            Quiet hours: hold email, SMS, WhatsApp and app notifications between {quiet.from} and {quiet.until} (safeguarding alerts,
                            and urgent alerts about your money in the app, still come through)
                        </label>
                        <label className="flex min-h-11 items-start gap-3 text-sm">
                            <Checkbox
                                className="mt-0.5"
                                checked={form.data.daily_digest}
                                onCheckedChange={(v) => form.setData('daily_digest', v === true)}
                                aria-label="Daily summary"
                            />
                            Send one daily summary email at 07:00 instead of separate emails
                        </label>
                    </section>
                    <Button type="submit" disabled={form.processing}>
                        Save
                    </Button>
                    {flash?.status === 'notifications-saved' && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}
                </form>
                <div className="mt-10">
                    <OptOuts allowed={allowed} />
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
