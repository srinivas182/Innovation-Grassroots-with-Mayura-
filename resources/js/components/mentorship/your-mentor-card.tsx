import { Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';

export interface YourMentor {
    name: string;
    userId: number;
    since: string;
    headline: string | null;
    team: string;
}

/** S37 On a student's or founder's home once a mentor accepts: who, since when, and the two things to do with them. */
export function YourMentorCard({ m }: { m: YourMentor }) {
    const initials = m.name
        .split(' ')
        .map((p) => p[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();

    return (
        <section aria-labelledby="your-mentor-h" className="bg-card flex flex-wrap items-center gap-3 rounded-2xl border p-4 md:flex-nowrap md:p-5">
            <span className="grid size-12 shrink-0 place-items-center rounded-full bg-[#E3E7F7] font-bold text-[#3446A0]" aria-hidden="true">
                {initials}
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-primary text-xs font-semibold">Your mentor</p>
                <h2 id="your-mentor-h" className="text-lg font-semibold">
                    {m.name}
                </h2>
                <p className="text-muted-foreground text-sm">
                    {m.headline ? `${m.headline} · ` : ''}since {m.since}
                </p>
            </div>
            <div className="flex w-full flex-wrap gap-2 md:w-auto">
                <Button asChild>
                    <Link href={`/messages?to=${m.userId}`}>Message</Link>
                </Button>
                <Button asChild variant="outline">
                    <Link href={`/teams/${m.team}`}>Plan and sessions</Link>
                </Button>
            </div>
        </section>
    );
}
