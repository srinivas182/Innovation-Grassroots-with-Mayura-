import { Head, Link, router, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

/** S11.2 The day-7 or day-30 check-in: three quick questions. */
export default function Checkin({ survey }: { survey: { id: number; day: number } | null }) {
    const form = useForm<{ score: number | null; hard: string; wish: string }>({ score: null, hard: '', wish: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'Check-in', href: '/check-in' }]}>
            <Head title="Check-in" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={survey ? `Day ${survey.day}` : 'Check-in'}
                    title={survey?.day === 30 ? 'One month in: how is it going?' : 'How is your first week going?'}
                    description="Your answers go to the Grassroots Enterprise team and help us decide what to fix first."
                />
                {!survey && (
                    <p className="text-sm">
                        Nothing to answer right now. Thank you. <Link href="/dashboard">Back to your dashboard</Link>
                    </p>
                )}
                {survey && (
                    <form
                        className="space-y-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(route('ecosystem.checkin.answer', survey.id));
                        }}
                    >
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">
                                How likely are you to recommend Grassroots Enterprise to a friend? (0 = not at all, 10 = certainly)
                            </legend>
                            <div className="flex flex-wrap gap-1">
                                {Array.from({ length: 11 }, (_, n) => (
                                    <button
                                        key={n}
                                        type="button"
                                        aria-pressed={form.data.score === n}
                                        onClick={() => form.setData('score', n)}
                                        className={cn(
                                            'size-11 rounded-md border text-sm font-medium',
                                            form.data.score === n ? 'bg-primary text-primary-foreground' : 'bg-background',
                                        )}
                                    >
                                        {n}
                                    </button>
                                ))}
                            </div>
                            <InputError message={form.errors.score} />
                        </fieldset>
                        <div className="grid gap-2">
                            <Label htmlFor="hard">What has been hard or confusing?</Label>
                            <Textarea id="hard" value={form.data.hard} onChange={(e) => form.setData('hard', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="wish">What would you add or change?</Label>
                            <Textarea id="wish" value={form.data.wish} onChange={(e) => form.setData('wish', e.target.value)} />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" disabled={form.processing}>
                                Send
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => router.post(route('ecosystem.checkin.answer', survey.id), { dismiss: true })}
                            >
                                Not now
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
