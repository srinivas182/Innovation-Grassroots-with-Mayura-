/**
 * QA GE-029, GE-045, GE-046 One way to show stored slugs (sectors, provinces, kinds) as words people read,
 * so no screen shows raw values such as "water_sanitation" or "kwazulu_natal".
 */
const KNOWN: Record<string, string> = {
    // Sectors
    water_sanitation: 'Water and sanitation',
    agriculture: 'Agriculture',
    education: 'Education',
    energy: 'Energy',
    finance: 'Finance',
    health: 'Health',
    manufacturing: 'Manufacturing',
    mining: 'Mining',
    retail: 'Retail',
    technology: 'Technology',
    tourism: 'Tourism',
    transport: 'Transport',
    creative: 'Creative industries',
    other: 'Other',
    // Provinces
    eastern_cape: 'Eastern Cape',
    free_state: 'Free State',
    gauteng: 'Gauteng',
    kwazulu_natal: 'KwaZulu-Natal',
    limpopo: 'Limpopo',
    mpumalanga: 'Mpumalanga',
    north_west: 'North West',
    northern_cape: 'Northern Cape',
    western_cape: 'Western Cape',
};

/** S25 Part A The industry names HQ runs, shared with every page; they win over the built-in names. */
let industries: Record<string, string> = {};

export function setIndustryLabels(map: Record<string, string> | null | undefined): void {
    if (map) industries = map;
}

/** A stored slug as readable words: known names first, otherwise underscores to spaces and a capital first letter. */
export function label(slug: string | null | undefined): string {
    if (!slug) return '';
    const key = slug
        .trim()
        .toLowerCase()
        .replace(/[\s-]+/g, '_');

    return industries[key] ?? KNOWN[key] ?? slug.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
}

/** QA GE-039 Keep rand amounts in a sentence on one line ("R50 000" never breaks between R50 and 000). */
export function keepAmounts(text: string): string {
    return text.replace(/R\s?\d{1,3}(?:[ \u00a0]\d{3})+/g, (m) => m.replace(/ /g, '\u00a0'));
}

/** QA GE-041, GE-044 "1 member", "2 members". Pass the plural when it is not just an added "s". */
export function plural(n: number, one: string, many = `${one}s`): string {
    return `${n} ${n === 1 ? one : many}`;
}
