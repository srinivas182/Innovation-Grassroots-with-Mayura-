import { keepAmounts } from '@/lib/labels';
import { Link } from '@inertiajs/react';
import { ShieldAlert, Trophy } from 'lucide-react';

export interface OpenChallenge {
    slug: string;
    title: string;
    organisation: string | null;
    prize: string | null;
    closes: string;
}

/** S19.4 The Idea Bank opens with organisations' live challenges: real problems someone will pay to solve. */
export function OpenChallenges({ challenges }: { challenges: OpenChallenge[] }) {
    if (challenges.length === 0) {
        return null;
    }
    return (
        <section className="space-y-2" aria-labelledby="challenges-h">
            <h2 id="challenges-h" className="flex items-center gap-2 font-semibold">
                <Trophy className="size-4 text-amber-600 dark:text-amber-300" /> Open challenges
            </h2>
            <ul className="grid gap-3 md:grid-cols-3">
                {challenges.map((c) => (
                    <li key={c.slug} className="bg-card rounded-xl border p-3 text-sm">
                        <Link href={`/challenges/${c.slug}`} className="font-medium hover:underline">
                            {c.title}
                        </Link>
                        <p className="text-muted-foreground text-xs">
                            {c.organisation ?? 'An organisation'} · closes {c.closes}
                        </p>
                        {c.prize && <p className="mt-1 text-xs">{keepAmounts(c.prize)}</p>}
                    </li>
                ))}
            </ul>
        </section>
    );
}

/** S19.4 Honest about what registering and an NDA do, and do not, protect. */
export function ProtectionNotice({ text }: { text: string }) {
    return (
        <p className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
            <ShieldAlert className="mt-0.5 size-4 shrink-0" />
            {text}
        </p>
    );
}
