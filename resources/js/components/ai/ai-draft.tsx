import { router } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';

/**
 * S9.2 Every AI output is labelled and editable: the person edits the draft, then keeps their version or discards it.
 * Kept versions show with a label saying they started as an AI draft.
 */
export function AiDraft({
    id,
    text,
    kept = false,
    canDecide = true,
    label = 'AI draft: check and edit it before you use it',
    note,
}: {
    id: number;
    text: string;
    kept?: boolean;
    canDecide?: boolean;
    label?: string;
    note?: string;
}) {
    const [value, setValue] = useState(text);
    const decide = (action: 'keep' | 'discard') => router.post(route('platform.ai.decide', id), { action, text: value }, { preserveScroll: true });

    if (kept || !canDecide) {
        return (
            <div className="space-y-1">
                <p className="flex items-center gap-1 rounded bg-violet-50 px-2 py-1 text-xs text-violet-900 dark:bg-violet-950/40 dark:text-violet-300">
                    <Sparkles className="size-3.5" aria-hidden /> {kept ? 'Started as an AI draft; edited and kept by a person' : label}
                </p>
                <div className="whitespace-pre-line">{text}</div>
            </div>
        );
    }

    return (
        <div className="space-y-2">
            <p className="flex items-center gap-1 rounded bg-violet-50 px-2 py-1 text-xs text-violet-900 dark:bg-violet-950/40 dark:text-violet-300">
                <Sparkles className="size-3.5" aria-hidden /> {label}
            </p>
            {note && <p className="text-muted-foreground text-xs">{note}</p>}
            <Textarea aria-label="AI draft" rows={8} value={value} onChange={(e) => setValue(e.target.value)} />
            <div className="flex gap-2">
                <Button size="sm" onClick={() => decide('keep')}>
                    Keep my version
                </Button>
                <Button size="sm" variant="ghost" onClick={() => decide('discard')}>
                    Discard
                </Button>
            </div>
        </div>
    );
}
