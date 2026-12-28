<?php

/*
| Platform fees shown to founders before they submit a pitch, and to investors
| before they commit. Changing these values changes what is displayed.
*/

return [
    // S54 Investors and idea buyers only see teams with the Venture Builder certificate (minutes 28 Dec 2026).
    'venture_builder_gate' => (bool) env('VENTURE_BUILDER_GATE', true),

    // Syndicates (S14) run whenever commitments, escrow and a nominee partner are active; there is no separate switch.
    // The platform never moves money itself: backers pay the escrow partner and the nominee partner holds the shares.

    'fees' => [
        'listing_fee' => (int) env('VENTURES_LISTING_FEE', 0),
        'success_fee_percent' => (float) env('VENTURES_SUCCESS_FEE_PERCENT', 5),
        'investor_fee_percent' => (float) env('VENTURES_INVESTOR_FEE_PERCENT', 0),
    ],

    /*
    | Due-diligence checklist (S4-C1). Reviewers mark each item pass, concern or fail with a note.
    */
    'review' => [
        'target_days' => 7,
        'checklist' => [
            'company' => ['label' => 'Company and legal', 'items' => [
                'cipc' => 'Registered with CIPC, or a clear plan to register before raising',
                'directors' => 'Founders and directors match the people and shareholding listed',
                'tax' => 'SARS tax number, or a plan to register',
            ]],
            'team' => ['label' => 'Team', 'items' => [
                'skills' => 'The team has the skills to deliver, or a plan to hire them',
                'commitment' => 'Founders have committed enough time',
            ]],
            'market' => ['label' => 'Market', 'items' => [
                'size' => 'The market size estimate is reasonable',
                'need' => 'There is evidence customers need this',
            ]],
            'product' => ['label' => 'Product', 'items' => [
                'works' => 'The product or prototype works as described',
                'ip' => 'Ownership of the idea, code or designs is clear',
            ]],
            'traction' => ['label' => 'Traction', 'items' => [
                'evidence' => 'Traction claims are backed by evidence in the data room',
            ]],
            'financials' => ['label' => 'Financials', 'items' => [
                'model' => 'The revenue model makes sense',
                'use_of_funds' => 'The use of funds is specific and matches the amount',
            ]],
            'deal' => ['label' => 'Deal terms', 'items' => [
                'terms' => 'Deal terms are clear and fair to both sides',
                'valuation' => 'The valuation or interest rate is reasonable for the stage',
            ]],
            'risk' => ['label' => 'Risk and compliance', 'items' => [
                'popia' => 'Personal information is handled lawfully (POPIA)',
                'licences' => 'Needs no special licence, or has it',
                'risks' => 'The main risks are named, with plans',
            ]],
        ],
    ],

    /*
    | Data-room watermarks (S5-C2). When qpdf is installed, PDFs that use PDF 1.5 object
    | streams are rewritten first so they can be stamped too. Leave empty to skip that step.
    */
    'watermark' => [
        'qpdf' => env('WATERMARK_QPDF', '/usr/bin/qpdf'),
    ],
];
