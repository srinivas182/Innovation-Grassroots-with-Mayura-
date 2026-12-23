import { usePage } from '@inertiajs/react';
import { PartyPopper, X } from 'lucide-react';
import { useState } from 'react';

import { type SharedData } from '@/types';

/**
 * S29 The thank-you after sign-up, shown once on the first page after the phone and email are confirmed. It says what
 * happens next for this person's role: students choose up to three mentors; roles HQ checks finish their Verified
 * member steps; everyone else can start.
 */
export function WelcomeBanner() {
    const { flash, auth, trustBlocked } = usePage<SharedData & { flash?: { status?: string | null }; trustBlocked?: boolean }>().props;
    const [open, setOpen] = useState(true);
    if (flash?.status !== 'welcome' || !open) return null;

    const first = (auth?.user?.name ?? '').split(' ')[0];
    const roles = (auth as { roles?: string[] } | undefined)?.roles ?? [];
    const learner = roles.includes('student') || roles.includes('founder');
    const next = learner
        ? 'Next: choose up to 3 mentors who match your idea and press Apply. Mentors reply within 7 days, and you get an email either way.'
        : trustBlocked
          ? 'Next: finish your Verified member steps below. HQ checks them, usually within 2 working days, and then everything opens for you.'
          : 'Your account is ready. Start from the menu, or complete your profile so the right people find you.';

    return (
        <div
            role="status"
            className="mx-4 mt-4 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-900 md:mx-6 dark:bg-emerald-950/40 dark:text-emerald-300"
        >
            <PartyPopper className="mt-0.5 size-5 shrink-0" aria-hidden />
            <div className="min-w-0 flex-1">
                <p className="font-semibold">Thank you for joining Grassroots Enterprise{first ? `, ${first}` : ''}!</p>
                <p className="mt-0.5 text-sm">{next}</p>
            </div>
            <button
                type="button"
                onClick={() => setOpen(false)}
                aria-label="Close"
                className="rounded-md p-1 text-emerald-950 hover:bg-emerald-100 dark:text-emerald-300"
            >
                <X className="size-4" aria-hidden />
            </button>
        </div>
    );
}
