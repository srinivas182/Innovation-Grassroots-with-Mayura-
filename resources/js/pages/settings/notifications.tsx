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
    mobileVerified: boolean;
}

const CHANNELS = [
    ['email', 'Email'],
    ['sms', 'SMS'],
    ['whatsapp', 'WhatsApp'],
] as const;

export default function NotificationSettings({ categories, quietHours, dailyDigest, mobileVerified }: Props) {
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
                        <HeadingSmall title="How we reach you" description="In-app alerts are always on. Urgent alerts also go to WhatsApp." />
                        {!mobileVerified && <p className="text-sm text-amber-700">Verify your mobile number to receive SMS and WhatsApp alerts.</p>}
                        <div className="overflow-x-auto rounded-lg border">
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
                            Quiet hours: hold email, SMS and WhatsApp between 22:00 and 06:00 (safeguarding alerts still come through)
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
                    {flash?.status === 'notifications-saved' && <p className="text-sm text-green-700">Saved.</p>}
                </form>
            </SettingsLayout>
        </AppLayout>
    );
}
