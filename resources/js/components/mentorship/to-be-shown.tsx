import { Link } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';

export interface ToBeShownItem {
    key: string;
    label: string;
    hint: string;
    href: string | null;
}

/**
 * QA 23 Dec: what a mentor still has to do before students can see them. Shows a green note once nothing is left.
 * `staff` words it for HQ, who read it about someone else.
 */
export function ToBeShown({ items, staff = false }: { items: ToBeShownItem[]; staff?: boolean }) {
    if (items.length === 0) {
        return (
            <p className="flex items-start gap-2 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden />
                {staff ? 'Shown to students: they can find and apply to this mentor.' : 'Students can now find you and apply.'}
            </p>
        );
    }

    return (
        <section
            aria-labelledby="to-be-shown-h"
            className="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-300"
        >
            <h2 id="to-be-shown-h" className="font-semibold">
                {staff ? 'Not shown to students yet' : 'Students cannot see you yet'}
            </h2>
            <p className="mt-1">{staff ? 'The mentor still has to:' : 'To appear for students, finish these:'}</p>
            <ul className="mt-3 space-y-3">
                {items.map((i) => (
                    <li key={i.key} className="flex gap-2">
                        <Circle className="mt-0.5 size-4 shrink-0" aria-hidden />
                        <div className="min-w-0">
                            {i.href && !staff ? (
                                <Link href={i.href} className="font-medium underline">
                                    {i.label}
                                </Link>
                            ) : (
                                <span className="font-medium">{i.label}</span>
                            )}
                            <p className="text-amber-900/80">{i.hint}</p>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
