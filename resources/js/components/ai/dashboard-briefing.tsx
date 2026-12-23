import { router, usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';

import { Button } from '@/components/ui/button';

import { AiDraft } from './ai-draft';

export interface Briefing {
    draft: { id: number; text: string; at: string } | null;
    kept: { text: string; at: string } | null;
}

/** S9.2 The copilot briefing on a dashboard. Built only from what is already on the page; always labelled and editable. */
export function DashboardBriefing({
    context,
    briefing,
    title,
}: {
    context: 'mentor' | 'investor' | 'organisation' | 'staff';
    briefing: Briefing;
    title: string;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm" aria-labelledby={`briefing-${context}`}>
            <div className="flex flex-wrap items-center gap-2">
                <h2 id={`briefing-${context}`} className="flex flex-1 items-center gap-2 font-semibold">
                    <Sparkles className="size-4" aria-hidden /> {title}
                </h2>
                <Button size="sm" variant="outline" onClick={() => router.post(route('platform.ai.briefing', context), {}, { preserveScroll: true })}>
                    {briefing.draft || briefing.kept ? 'Draft a new one' : 'Draft my briefing'}
                </Button>
            </div>
            {errors.briefing && <p className="text-red-700 dark:text-red-300">{errors.briefing}</p>}
            {briefing.draft ? (
                <AiDraft
                    key={briefing.draft.id}
                    id={briefing.draft.id}
                    text={briefing.draft.text}
                    note={`Drafted ${briefing.draft.at} from the figures on this page.`}
                />
            ) : briefing.kept ? (
                <AiDraft id={0} text={briefing.kept.text} kept />
            ) : (
                <p className="text-muted-foreground">
                    The copilot reads only what is on this page and drafts a short briefing for you to check and edit.
                </p>
            )}
        </section>
    );
}
