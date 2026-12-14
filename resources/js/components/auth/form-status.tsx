import { CheckCircle2, Info } from 'lucide-react';

import { cn } from '@/lib/utils';

/** A friendly notice at the top of a sign-in form (sent link, connected account and so on). */
export function FormStatus({ message, tone = 'success' }: { message?: string | null; tone?: 'success' | 'info' }) {
    if (!message) return null;
    const Icon = tone === 'success' ? CheckCircle2 : Info;

    return (
        <div
            role="status"
            className={cn(
                'mb-6 flex items-start gap-3 rounded-xl border px-4 py-3 text-sm',
                tone === 'success'
                    ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100'
                    : 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-100',
            )}
        >
            <Icon className="mt-0.5 size-4 shrink-0" aria-hidden />
            <span>{message}</span>
        </div>
    );
}
