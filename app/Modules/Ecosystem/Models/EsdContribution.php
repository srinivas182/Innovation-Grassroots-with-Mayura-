<?php

namespace App\Modules\Ecosystem\Models;

use App\Modules\Platform\Concerns\Auditable;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S8-D2 One Enterprise or Supplier Development contribution by a corporate or ESD programme.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $venture_id
 * @property string $beneficiary
 * @property string|null $cipc_number
 * @property string|null $bbbee_level
 * @property string|null $black_ownership
 * @property string|null $black_women_ownership
 * @property string $element
 * @property string $category
 * @property int $amount
 * @property Carbon $contributed_on
 * @property string|null $description
 * @property int|null $recorded_by
 * @property-read Venture|null $venture
 */
class EsdContribution extends Model
{
    use Auditable;

    public const ELEMENTS = ['enterprise_development' => 'Enterprise development', 'supplier_development' => 'Supplier development'];

    public const CATEGORIES = [
        'grant' => 'Grant', 'loan' => 'Loan', 'interest_free_loan' => 'Interest-free or low-interest loan', 'equity' => 'Equity investment',
        'guarantee' => 'Guarantee or security', 'professional_services' => 'Professional services or mentoring', 'shorter_payment_terms' => 'Shorter payment terms',
        'discount' => 'Discount or preferential pricing', 'overheads' => 'Overhead costs (staff, facilities)', 'other' => 'Other',
    ];

    public const LEVELS = ['1', '2', '3', '4', '5', '6', '7', '8', 'Non-compliant', 'Unknown'];

    protected $fillable = ['organisation_id', 'venture_id', 'beneficiary', 'cipc_number', 'bbbee_level', 'black_ownership', 'black_women_ownership',
        'element', 'category', 'amount', 'contributed_on', 'description', 'recorded_by'];

    protected function casts(): array
    {
        return ['contributed_on' => 'date', 'amount' => 'integer'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }
}
