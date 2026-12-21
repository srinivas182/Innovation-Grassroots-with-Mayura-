<?php

namespace App\Modules\Identity\Support;

/**
 * S25 Part B The kinds of help a student or innovator wants from a mentor, and that a mentor offers. One list for both
 * sides, so matching can compare them.
 */
class Assistance
{
    public const OPTIONS = [
        'product_testing' => 'Product testing and feedback',
        'product_building' => 'Building the product or prototype',
        'business_development' => 'Business development and partnerships',
        'research' => 'Market and customer research',
        'business_model' => 'Business model and planning',
        'funding' => 'Funding and investor readiness',
        'marketing_sales' => 'Marketing and sales',
        'legal_compliance' => 'Legal, IP and compliance',
        'finance' => 'Finance and bookkeeping',
        'technical' => 'Technical and engineering advice',
        'design' => 'Design and branding',
        'operations' => 'Operations and supply chain',
        'leadership' => 'Leadership and personal growth',
    ];

    /**
     * @param  list<string>|null  $wanted
     * @param  list<string>|null  $offered
     */
    public static function overlap(?array $wanted, ?array $offered): int
    {
        return count(array_intersect($wanted ?? [], $offered ?? []));
    }
}
