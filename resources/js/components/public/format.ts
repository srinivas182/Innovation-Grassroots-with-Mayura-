/** South African number formats for public figures. */
export const formatCount = (n: number) => new Intl.NumberFormat('en-ZA').format(n);

export const formatRand = (n: number) => {
    if (n >= 1_000_000_000) return `R${(n / 1_000_000_000).toFixed(1)}bn`;
    if (n >= 1_000_000) return `R${(n / 1_000_000).toFixed(1)}m`;
    if (n >= 1_000) return `R${Math.round(n / 1_000)}k`;
    return `R${n}`;
};

export interface Impact {
    learners: number;
    certificates: number;
    vettedMentors: number;
    teamsGuided: number;
    venturesRegistered: number;
    projectsFunded: number;
    investmentRaised: number;
    jobsCreated: number;
    exits: number;
    mentorsJoined: number;
}
