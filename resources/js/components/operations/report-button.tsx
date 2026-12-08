import { useForm } from '@inertiajs/react';
import { Flag } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';

const REASONS: Record<string, string> = {
    spam: 'Spam or advertising',
    misleading: 'Misleading or false',
    offensive: 'Offensive or abusive',
    personal_data: 'Shares personal information',
    scam: 'Looks like a scam',
    other: 'Something else',
};

/** S7-A1 Report a piece of content to the moderators. */
export function ReportButton({ type, id, label = 'Report' }: { type: string; id: number; label?: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ type, id, reason: 'spam', details: '' });

    if (form.wasSuccessful) {
        return <span className="text-muted-foreground text-xs">Reported. Thank you.</span>;
    }

    return open ? (
        <span className="inline-flex flex-wrap items-center gap-2 text-xs">
            <select
                className="border-input bg-background h-9 rounded-md border px-2"
                value={form.data.reason}
                onChange={(e) => form.setData('reason', e.target.value)}
                aria-label="Reason"
            >
                {Object.entries(REASONS).map(([k, v]) => (
                    <option key={k} value={k}>
                        {v}
                    </option>
                ))}
            </select>
            <Button size="sm" variant="outline" onClick={() => form.post(route('platform.reports.store'), { preserveScroll: true })}>
                Send report
            </Button>
        </span>
    ) : (
        <button
            type="button"
            className="text-muted-foreground inline-flex min-h-9 items-center gap-1 text-xs hover:underline"
            onClick={() => setOpen(true)}
        >
            <Flag className="size-3" /> {label}
        </button>
    );
}
