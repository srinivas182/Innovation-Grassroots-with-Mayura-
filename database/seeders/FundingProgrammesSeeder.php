<?php

namespace Database\Seeders;

use App\Modules\Ecosystem\Enums\FundingType;
use App\Modules\Ecosystem\Models\FundingProgramme;
use Illuminate\Database\Seeder;

/**
 * National funding programmes to start the Funding Hub. Only details checked against
 * official or reputable sources (December 2026) are filled in; amounts and dates
 * that vary are left for staff to complete from the official site.
 */
class FundingProgrammesSeeder extends Seeder
{
    public function run(): void
    {
        $common = ['Certified copy of ID', 'Business plan', 'CIPC registration documents (if registered)', 'Proof of address', 'Bank statements (last 3 months)'];

        $programmes = [
            [
                'slug' => 'nyda-grant-programme', 'name' => 'NYDA Grant Programme', 'provider' => 'National Youth Development Agency (NYDA)', 'type' => FundingType::Grant,
                'summary' => 'Non-repayable grants with business support for young entrepreneurs aged 18 to 35.',
                'description' => 'Grants for youth-owned start-ups, small businesses and co-operatives, together with business training and mentorship. Funds are usually paid to suppliers or in tranches against milestones. A business may receive at most R200 000 in its lifetime (R250 000 for agriculture and technology co-operatives). Apply through the NYDA online portal.',
                'amount_min' => 1000, 'amount_max' => 200000, 'min_age' => 18, 'max_age' => 35, 'ownership' => 'youth_owned',
                'url' => 'https://www.nyda.gov.za', 'checklist' => [...$common, 'Quotations for what you want to buy'],
            ],
            [
                'slug' => 'sefa-direct-lending', 'name' => 'sefa business finance', 'provider' => 'Small Enterprise Finance Agency (sefa)', 'type' => FundingType::Loan,
                'summary' => 'Loans and credit facilities for small, micro and medium enterprises and co-operatives.',
                'description' => 'Development finance for SMMEs that cannot get finance from commercial banks, directly or through partner intermediaries. Check the sefa website for current products, amounts and requirements.',
                'url' => 'https://www.sefa.org.za', 'checklist' => [...$common, 'Financial statements or management accounts', 'Tax compliance status PIN'],
            ],
            [
                'slug' => 'nef-funding', 'name' => 'NEF funding for black-owned businesses', 'provider' => 'National Empowerment Fund (NEF)', 'type' => FundingType::Blended,
                'summary' => 'Loans and equity for black-owned and black-managed businesses.',
                'description' => 'Funding products for start-ups and expanding black-owned businesses. Check the NEF website for current funds and criteria.',
                'ownership' => 'black_owned', 'url' => 'https://www.nefcorp.co.za', 'checklist' => [...$common, 'Financial statements or projections', 'B-BBEE affidavit or certificate'],
            ],
            [
                'slug' => 'idc-funding', 'name' => 'IDC industrial funding', 'provider' => 'Industrial Development Corporation (IDC)', 'type' => FundingType::Blended,
                'summary' => 'Development finance for businesses in manufacturing, agro-processing, mining and other productive sectors.',
                'description' => 'Loans, equity and guarantees for industrial projects. Usually suited to registered businesses with larger funding needs. Check the IDC website for current requirements.',
                'sectors' => ['manufacturing', 'agriculture', 'mining', 'energy', 'tourism'], 'stages' => ['pilot', 'raise'],
                'url' => 'https://www.idc.co.za', 'checklist' => [...$common, 'Financial statements', 'Feasibility study or detailed project plan'],
            ],
            [
                'slug' => 'tia-technology-funding', 'name' => 'TIA technology innovation funding', 'provider' => 'Technology Innovation Agency (TIA)', 'type' => FundingType::Grant,
                'summary' => 'Funding to develop and commercialise technology-based innovations.',
                'description' => 'Support for innovators taking new technology from prototype towards market. Check the TIA website for open calls and criteria.',
                'sectors' => ['technology', 'health', 'energy', 'agriculture', 'manufacturing', 'water_sanitation'], 'stages' => ['prototype', 'pilot'],
                'url' => 'https://www.tia.org.za', 'checklist' => [...$common, 'Technical description of the innovation', 'Intellectual property details'],
            ],
            [
                'slug' => 'seta-discretionary-grants', 'name' => 'SETA discretionary grants', 'provider' => 'Sector Education and Training Authorities (SETAs)', 'type' => FundingType::Training,
                'summary' => 'Grants for skills development, learnerships and work placements in your sector.',
                'description' => 'Each SETA opens discretionary grant windows for employers and training providers in its sector. Check your sector SETA for current windows.',
                'url' => 'https://www.dhet.gov.za', 'checklist' => ['Company registration documents', 'Tax compliance status PIN', 'Skills development levy details', 'Training plan'],
            ],
        ];

        foreach ($programmes as $programme) {
            FundingProgramme::updateOrCreate(['slug' => $programme['slug']], $programme + ['published' => true, 'last_checked_on' => '2026-12-07']);
        }
    }
}
