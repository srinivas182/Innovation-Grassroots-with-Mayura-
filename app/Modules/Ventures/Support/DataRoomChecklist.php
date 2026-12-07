<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Ventures\Enums\VentureKind;
use App\Modules\Ventures\Models\Venture;

/** Documents investors expect in a data room, with the folder each belongs in. */
final class DataRoomChecklist
{
    /** @return array<string, array{label: string, folder: string, hint: string}> */
    public static function items(): array
    {
        return [
            'cipc_certificate' => ['label' => 'CIPC registration certificate (CoR 14.3)', 'folder' => 'Company', 'hint' => 'Download from BizPortal or CIPC eServices.'],
            'moi' => ['label' => 'Memorandum of Incorporation (MOI)', 'folder' => 'Legal', 'hint' => 'The standard or custom MOI filed with CIPC.'],
            'tax_pin' => ['label' => 'SARS tax compliance status (PIN)', 'folder' => 'Financial', 'hint' => 'Request a Tax Compliance Status PIN on eFiling.'],
            'financials' => ['label' => 'Latest financial statements or management accounts', 'folder' => 'Financial', 'hint' => 'At least the last 12 months.'],
            'cap_table' => ['label' => 'Cap table (who owns what)', 'folder' => 'Financial', 'hint' => 'Must match the people listed on your venture.'],
            'shareholders_agreement' => ['label' => "Shareholders' agreement", 'folder' => 'Legal', 'hint' => 'Signed by all shareholders.'],
            'bbbee_affidavit' => ['label' => 'B-BBEE affidavit or certificate', 'folder' => 'Company', 'hint' => 'EMEs (R10 million revenue or less) use a sworn affidavit.'],
        ];
    }

    /**
     * Registered businesses need every item; team projects only need what applies before registration.
     *
     * @return array<string, array{label: string, folder: string, hint: string}> */
    public static function for(Venture $venture): array
    {
        $items = self::items();

        return $venture->kind === VentureKind::MarketReady
            ? $items
            : array_intersect_key($items, array_flip(['financials', 'cap_table']));
    }

    /** @return array{done: int, total: int, items: list<array{key: string, label: string, folder: string, hint: string, done: bool}>} */
    public static function progress(Venture $venture): array
    {
        $have = $venture->documents()->whereNotNull('checklist_item')->pluck('checklist_item')->all();
        $items = [];
        foreach (self::for($venture) as $key => $item) {
            $items[] = ['key' => $key] + $item + ['done' => in_array($key, $have, true)];
        }

        return ['done' => count(array_filter($items, fn (array $i): bool => $i['done'])), 'total' => count($items), 'items' => $items];
    }
}
