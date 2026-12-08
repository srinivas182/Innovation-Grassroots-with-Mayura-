import { useForm, usePage } from '@inertiajs/react';
import { Bug } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { type SharedData } from '@/types';

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S11.1 "Report a problem" on staging: records the page, browser and an optional screenshot. */
export function ReportProblem() {
    const { uat, auth } = usePage<SharedData & { uat?: boolean }>().props;
    const [open, setOpen] = useState(false);
    const form = useForm<{ page: string; title: string; details: string; severity: string; screenshot: File | null }>({
        page: '',
        title: '',
        details: '',
        severity: 'minor',
        screenshot: null,
    });
    if (!uat || !auth?.user) {
        return null;
    }

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, page: window.location.pathname + window.location.search }));
        form.post(route('platform.uat.report'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <>
            <Button
                type="button"
                size="sm"
                variant="outline"
                className="bg-background fixed right-4 bottom-24 z-40 shadow-md md:bottom-4"
                onClick={() => setOpen(true)}
            >
                <Bug className="size-4" aria-hidden /> Report a problem
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Report a problem</DialogTitle>
                        <DialogDescription>We record this page and your browser with the report. Testing site only.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="uat-title">What went wrong?</Label>
                            <Input id="uat-title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
                            <InputError message={form.errors.title} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="uat-details">What did you do, and what did you expect?</Label>
                            <Textarea id="uat-details" value={form.data.details} onChange={(e) => form.setData('details', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="uat-severity">How serious is it?</Label>
                            <select
                                id="uat-severity"
                                className={selectClass}
                                value={form.data.severity}
                                onChange={(e) => form.setData('severity', e.target.value)}
                            >
                                <option value="blocker">I cannot continue</option>
                                <option value="major">Wrong result or hard to use</option>
                                <option value="minor">Wording, layout or polish</option>
                            </select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="uat-screenshot">Screenshot (optional)</Label>
                            <Input
                                id="uat-screenshot"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                onChange={(e) => form.setData('screenshot', e.target.files?.[0] ?? null)}
                            />
                            <InputError message={form.errors.screenshot} />
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            Send the report
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
