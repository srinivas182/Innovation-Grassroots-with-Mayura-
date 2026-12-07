<?php

namespace App\Modules\Ecosystem\Support;

use App\Modules\Ecosystem\Models\SupplierDocument;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;

/**
 * Is a venture ready to sell to corporates and government? (S5-D2)
 * Ready means every item of the pack is uploaded and none has expired. The badge is
 * worked out each time, so it disappears the day a document expires.
 */
final class SupplierReadiness
{
    /**
     * @return array{ready: bool, done: int, total: int, bbbeeLevel: int|null, expiringSoon: list<array{label: string, expiresOn: string}>,
     *     items: list<array{kind: string, label: string, hint: string, referenceLabel: string|null, expires: bool, reference: string|null,
     *     bbbeeLevel: int|null, issuedOn: string|null, expiresOn: string|null, documentId: int|null, fileName: string|null, state: string}>}
     */
    public static function for(Venture $venture): array
    {
        $have = SupplierDocument::with('document:id,original_name')->where('venture_id', $venture->id)->get()->keyBy('kind');
        $items = [];
        $soon = [];
        foreach (SupplierDocument::KINDS as $kind => $meta) {
            /** @var SupplierDocument|null $doc */
            $doc = $have->get($kind);
            $state = match (true) {
                $doc === null || $doc->document_id === null => 'missing',
                ! $doc->isCurrent() => 'expired',
                $doc->expires_on !== null && $doc->expires_on->lte(today()->addDays(30)) => 'expiring',
                default => 'current',
            };
            if ($state === 'expiring' && $doc?->expires_on !== null) {
                $soon[] = ['label' => $meta['label'], 'expiresOn' => $doc->expires_on->toFormattedDateString()];
            }
            $items[] = [
                'kind' => $kind, 'label' => $meta['label'], 'hint' => $meta['hint'], 'referenceLabel' => $meta['reference'], 'expires' => $meta['expires'],
                'reference' => $doc?->reference, 'bbbeeLevel' => $doc?->bbbee_level, 'issuedOn' => $doc?->issued_on?->toDateString(),
                'expiresOn' => $doc?->expires_on?->toDateString(), 'documentId' => $doc?->document_id, 'fileName' => $doc?->document?->original_name,
                'state' => $state,
            ];
        }
        $done = count(array_filter($items, fn (array $i): bool => in_array($i['state'], ['current', 'expiring'], true)));

        return [
            'ready' => $done === count($items), 'done' => $done, 'total' => count($items),
            'bbbeeLevel' => $have->get('bbbee')?->bbbee_level, 'expiringSoon' => $soon, 'items' => $items,
        ];
    }

    public static function isReady(Venture $venture): bool
    {
        return self::ready(Venture::query())->whereKey($venture->id)->exists();
    }

    /**
     * Narrows a venture query to supplier-ready ventures.
     *
     * @param  Builder<Venture>  $query
     * @return Builder<Venture>
     */
    public static function ready(Builder $query): Builder
    {
        return $query->whereIn('ventures.id', SupplierDocument::query()->select('venture_id')
            ->whereIn('kind', array_keys(SupplierDocument::KINDS))->whereNotNull('document_id')
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
            ->groupBy('venture_id')->havingRaw('count(*) = ?', [count(SupplierDocument::KINDS)]));
    }
}
