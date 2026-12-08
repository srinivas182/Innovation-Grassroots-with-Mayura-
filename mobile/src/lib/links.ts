/**
 * S17.3 Where a notification's link goes in the app: the matching screen when the app has one,
 * otherwise the website (signed in through the hand-off). Pure, so it can be tested.
 */

export type Target = { screen: string } | { web: string };

const RULES: [RegExp, (m: RegExpMatchArray) => string][] = [
    [/^\/escrow\/(GE-[A-Z0-9]{8})$/, (m) => `/payment/${m[1]}`],
    [/^\/investor\/pitches\/([a-z0-9-]+)$/, (m) => `/pitch/${m[1]}`],
    [/^\/learning\/courses\/([a-z0-9-]+)(\/lessons\/\d+)?$/, (m) => `/course/${m[1]}`],
    [/^\/ventures\/[a-z0-9-]+\/(milestones|updates)$/, () => '/founder'],
    [/^\/investor\/portfolio(\/[a-z0-9-]+)?$/, () => '/investor'],
    [/^\/investor\/check$/, () => '/investor-check'],
    [/^\/notifications$/, () => '/inbox'],
];

/** @param mentorMilestones milestone ids waiting for this person's recommendation (a mentor's review opens in the app) */
export function targetFor(path: string | null | undefined, mentorMilestones: number[] = []): Target {
    if (!path || !path.startsWith('/') || path.startsWith('//')) return { screen: '/inbox' };
    const clean = path.split('?')[0].replace(/\/$/, '') || '/';
    const review = clean.match(/^\/milestones\/(\d+)$/);
    if (review && mentorMilestones.includes(Number(review[1]))) return { screen: `/review/${review[1]}` };
    for (const [pattern, to] of RULES) {
        const m = clean.match(pattern);
        if (m) return { screen: to(m) };
    }
    return { web: path };
}
