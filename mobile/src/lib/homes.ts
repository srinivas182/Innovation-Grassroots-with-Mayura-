/** S16 Which tabs a person sees: everyone learns; founder, mentor and investor homes follow their roles. */

export type Home = 'learner' | 'founder' | 'mentor' | 'investor';

export interface TabSpec {
    name: string;
    title: string;
    home: Home | null;
}

export const TABS: TabSpec[] = [
    { name: 'index', title: 'Learn', home: 'learner' },
    { name: 'founder', title: 'Ventures', home: 'founder' },
    { name: 'mentor', title: 'Mentoring', home: 'mentor' },
    { name: 'investor', title: 'Investing', home: 'investor' },
    { name: 'inbox', title: 'Inbox', home: null },
];

export function visibleTabs(homes: string[]): TabSpec[] {
    return TABS.filter((t) => t.home === null || homes.includes(t.home));
}

/** The first screen after sign-in: the most specific home the person has. */
export function startTab(homes: string[]): string {
    for (const home of ['investor', 'founder', 'mentor'] as const) {
        if (homes.includes(home)) return home;
    }
    return 'index';
}
