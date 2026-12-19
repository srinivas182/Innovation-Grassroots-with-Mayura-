<?php

namespace App\Modules\Platform\Operations;

/**
 * S22.5 Every management report in one list: what it shows, who sees it, where to open it and how to export it.
 * Organisation-level reports are opened from each organisation's own pages; staff can open any of them.
 */
final class ReportCatalog
{
    /** @return list<array{group: string, reports: list<array{title: string, shows: string, audience: string, url: string|null, export: string|null, formats: string, filters: string, where?: string}>}> */
    public static function all(): array
    {
        return [
            ['group' => 'People and reach', 'reports' => [
                ['title' => 'Demographics of innovators and mentors', 'shows' => 'Age band, gender, disability, population group, province and B-BBEE categories (black people, black women, black youth, black people with disabilities); totals only, groups under 5 hidden',
                    'audience' => 'Staff; organisations for their own people', 'url' => '/admin/reports/demographics', 'export' => '/admin/reports/demographics.xlsx', 'formats' => 'Excel', 'filters' => 'Organisation, cohort, date joined'],
                ['title' => 'B-BBEE profile of ventures', 'shows' => 'Ventures by B-BBEE level and by black, black women\'s and black youth ownership band; from what ventures chose to give; groups under 5 hidden',
                    'audience' => 'Staff', 'url' => '/admin/reports/bbbee', 'export' => '/admin/reports/bbbee.xlsx', 'formats' => 'Excel', 'filters' => 'Organisation, cohort'],
                ['title' => 'Funnel, engagement and revenue', 'shows' => 'Registered → verified → course → team → venture → listed → funded; weekly activity; revenue by month and plan',
                    'audience' => 'Staff', 'url' => '/admin/analytics', 'export' => '/admin/analytics/export', 'formats' => 'Excel', 'filters' => 'Date range'],
                ['title' => 'Public impact dashboard and platform goals', 'shows' => 'Mentors, teams, certificates, ventures funded, money raised, jobs, pilots and exits against targets',
                    'audience' => 'Public (totals); staff set targets', 'url' => '/impact', 'export' => null, 'formats' => 'Web page', 'filters' => 'Province, sector'],
                ['title' => 'Campus chapter participation', 'shows' => 'Monthly sign-ups, verified, courses completed, teams joined and event attendance',
                    'audience' => 'Chapter administrators and staff', 'url' => null, 'export' => '/organisations/{chapter}/participation.csv', 'where' => 'Download it from the chapter\'s page.', 'formats' => 'CSV', 'filters' => 'Per chapter'],
            ]],
            ['group' => 'Programmes and impact', 'reports' => [
                ['title' => 'Cohort impact report (SETA, ESD and B-BBEE columns)', 'shows' => 'Participants, certificates, teams, mentors, goals, ventures, jobs and pilots per cohort',
                    'audience' => 'Organisation administrators and staff', 'url' => null, 'export' => '/cohorts/{cohort}/report.csv', 'where' => 'Download it from each cohort\'s page.', 'formats' => 'CSV', 'filters' => 'Per cohort'],
                ['title' => 'ESD and B-BBEE contributions', 'shows' => 'Spend by type and category, beneficiaries, jobs and pilots at beneficiaries, mentoring hours and outcomes',
                    'audience' => 'Corporates, municipalities, ESD programmes and staff', 'url' => null, 'export' => '/organisations/{organisation}/esd.xlsx', 'where' => 'Download it from the organisation\'s ESD and B-BBEE page.', 'formats' => 'Excel', 'filters' => 'Financial year'],
                ['title' => 'Challenge results', 'shows' => 'Entries, weighted scores, judges, shortlist and winners with pathways',
                    'audience' => 'The challenge owner and staff', 'url' => null, 'export' => '/challenges/{challenge}/results.csv', 'where' => 'Download it from the challenge\'s results.', 'formats' => 'CSV', 'filters' => 'Per challenge'],
                ['title' => 'Pilot cohort health', 'shows' => 'Invited, joined, active, goals, sessions, survey score and open problems, weekly',
                    'audience' => 'Staff', 'url' => '/admin/pilot', 'export' => '/admin/pilot/export', 'formats' => 'Excel', 'filters' => 'Pilot cohorts'],
            ]],
            ['group' => 'Investment and money', 'reports' => [
                ['title' => 'SA Startup Funding Report', 'shows' => 'Rounds and money raised by province, sector and stage; no group under 5 ventures',
                    'audience' => 'Public summary; paid edition; staff build it', 'url' => '/admin/funding-report', 'export' => '/funding-report/{quarter}.csv', 'where' => 'The paid edition\'s CSV is on each quarter\'s report page.', 'formats' => 'Web, CSV', 'filters' => 'Quarter'],
                ['title' => 'Escrow payments and reconciliation', 'shows' => 'Every payment by status with partner fee, success fee and net; mismatches with the partner first',
                    'audience' => 'Staff', 'url' => '/admin/escrow', 'export' => '/admin/escrow/export', 'formats' => 'Excel', 'filters' => 'Status'],
                ['title' => 'Investor tax-year statements', 'shows' => 'Commitments, payments, refunds and holdings with base cost',
                    'audience' => 'Each investor', 'url' => '/investor/statements', 'export' => '/investor/statements/{year}', 'where' => 'Each investor downloads their own.', 'formats' => 'PDF', 'filters' => 'Tax year'],
                ['title' => 'Venture statement', 'shows' => 'Money raised per round, partner fees, success fees and net received',
                    'audience' => 'Founders and staff', 'url' => null, 'export' => '/ventures/{venture}/statement', 'where' => 'Founders download it from their venture\'s investor page.', 'formats' => 'PDF', 'filters' => 'Per venture'],
                ['title' => 'Ambassador payouts', 'shows' => 'Points, rand, cap, payout method and status per ambassador per month',
                    'audience' => 'Staff, chapter administrators and sponsors', 'url' => '/admin/ambassador-payouts', 'export' => '/admin/ambassador-payouts/{run}/statement.xlsx', 'where' => 'Download it from each monthly run.', 'formats' => 'Excel', 'filters' => 'Chapter, month'],
                ['title' => 'Sponsor impact', 'shows' => 'Chapters and ambassadors a sponsor funds, verified sign-ups, courses and events, payouts, and demographic and B-BBEE totals of the people brought in (under 5 hidden)',
                    'audience' => 'Sponsor organisations (and staff)', 'url' => '/sponsor', 'export' => null, 'where' => 'Sponsors open it in their sponsor portal; statements per run are in Excel.', 'formats' => 'Screen, Excel statements', 'filters' => 'Sponsor organisation'],
            ]],
            ['group' => 'Compliance and quality', 'reports' => [
                ['title' => 'Audit log', 'shows' => 'Who did what, when, before and after values (never secrets)',
                    'audience' => 'Administrators', 'url' => '/admin/modules', 'export' => '/admin/audit/export', 'formats' => 'CSV', 'filters' => 'Search, action'],
                ['title' => 'User acceptance testing', 'shows' => 'Steps passed or failed per role, problem reports by severity and sign-off',
                    'audience' => 'Staff', 'url' => '/admin/uat', 'export' => '/admin/uat/export', 'formats' => 'Excel', 'filters' => 'Role, severity, status'],
            ]],
        ];
    }
}
