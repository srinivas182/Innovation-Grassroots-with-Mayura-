<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\SupplierDocument;
use App\Modules\Ecosystem\Support\SupplierReadiness;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S5-D2 Supplier readiness: the founders' compliance pack and the organisations' supplier search. */
class SupplierController extends Controller
{
    public function show(Venture $venture, DocumentStorage $storage): Response
    {
        Gate::authorize('update', $venture);
        $readiness = SupplierReadiness::for($venture);
        $links = SupplierDocument::with('document')->where('venture_id', $venture->id)->whereNotNull('document_id')->get()
            ->mapWithKeys(fn (SupplierDocument $d): array => $d->document === null ? [] : [$d->kind => $storage->temporaryLink($d->document)]);

        return Inertia::render('ventures/supplier', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'registered' => $venture->cipc_number !== null],
            'readiness' => $readiness,
            'links' => $links,
            'limits' => ['maxMb' => DocumentStorage::MAX_KILOBYTES / 1024],
        ]);
    }

    public function store(Request $request, Venture $venture, string $kind, DocumentStorage $storage): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless(isset(SupplierDocument::KINDS[$kind]), 404);
        $meta = SupplierDocument::KINDS[$kind];
        /** @var User $user */
        $user = $request->user();
        $existing = SupplierDocument::where('venture_id', $venture->id)->where('kind', $kind)->first();

        $data = $request->validate([
            'file' => [$existing?->document_id === null ? 'required' : 'nullable', 'file', 'max:'.DocumentStorage::MAX_KILOBYTES, 'mimes:pdf,png,jpg,jpeg'],
            'reference' => [$meta['reference'] !== null ? 'required' : 'nullable', 'string', 'max:60'],
            'bbbee_level' => [$kind === 'bbbee' ? 'required' : 'prohibited', 'nullable', 'integer', 'between:1,8'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'],
            'expires_on' => [$meta['expires'] ? 'required' : 'nullable', 'date', 'after:today'],
        ], [], ['bbbee_level' => 'B-BBEE level', 'expires_on' => 'expiry date', 'issued_on' => 'issue date']);

        DB::transaction(function () use ($request, $venture, $kind, $data, $existing, $storage, $user): void {
            $documentId = $existing?->document_id;
            if ($request->hasFile('file')) {
                $old = $existing?->document;
                $documentId = $storage->store(self::uploaded($request), $venture, $user)->id;
                if ($old !== null) {
                    $storage->delete($old);
                }
            }
            $values = [
                'reference' => $data['reference'] ?? null, 'bbbee_level' => $data['bbbee_level'] ?? null, 'document_id' => $documentId,
                'issued_on' => $data['issued_on'] ?? null, 'expires_on' => $data['expires_on'] ?? null,
            ];
            // A new expiry date means fresh reminders.
            if ($existing === null || $existing->expires_on?->toDateString() !== ($data['expires_on'] ?? null)) {
                $values += ['reminded_30_at' => null, 'reminded_7_at' => null];
            }
            SupplierDocument::updateOrCreate(['venture_id' => $venture->id, 'kind' => $kind], $values);
        });
        app(RecordAuditEvent::class)->handle('supplier.document_saved', $venture, [], ['kind' => $kind, 'expires_on' => $data['expires_on'] ?? null]);

        return back()->with('status', 'supplier-saved');
    }

    /** Supplier search for organisations: sector, province, B-BBEE level and ready only. */
    public function search(Request $request, Organisation $organisation): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);
        $filters = $request->validate([
            'sector' => ['nullable', 'string', 'max:40'], 'province' => ['nullable', 'string', 'max:40'],
            'bbbee' => ['nullable', 'integer', 'between:1,8'], 'ready' => ['nullable', 'boolean'], 'q' => ['nullable', 'string', 'max:80'],
        ]);

        // QA E2E-06 Every trading platform venture can be found as a supplier, with its supplier pack progress shown;
        // "Ready to supply" narrows the list to complete, current packs.
        $query = Venture::query()->where('status', '!=', VentureStatus::Closed->value)
            ->where(fn ($q) => $q->where('kind', 'market_ready')->orWhere('status', VentureStatus::Live->value)->orWhereNotNull('listed_at')
                ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('supplier_documents')->whereColumn('supplier_documents.venture_id', 'ventures.id')));
        foreach (['sector', 'province'] as $field) {
            if (filled($filters[$field] ?? null)) {
                $query->where($field, $filters[$field]);
            }
        }
        if (filled($filters['q'] ?? null)) {
            $query->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $filters['q']).'%');
        }
        if (filled($filters['bbbee'] ?? null)) {
            // Level 1 is the best; "level 2 or better" means 1 or 2.
            $query->whereExists(fn ($q) => $q->select(DB::raw(1))->from('supplier_documents')->whereColumn('supplier_documents.venture_id', 'ventures.id')
                ->where('kind', 'bbbee')->whereNotNull('bbbee_level')->where('bbbee_level', '<=', (int) $filters['bbbee'])
                ->where(fn ($w) => $w->whereNull('expires_on')->orWhereDate('expires_on', '>=', today())));
        }
        if (! empty($filters['ready'])) {
            SupplierReadiness::ready($query);
        }
        $page = $query->orderBy('name')->paginate(20)->withQueryString();

        return Inertia::render('organisations/suppliers', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name],
            'suppliers' => $page->through(function (Venture $v): array {
                $r = SupplierReadiness::for($v);

                return [
                    'name' => $v->name, 'slug' => $v->slug, 'tagline' => $v->tagline, 'sector' => $v->sector, 'province' => $v->province,
                    'website' => $v->website, 'ready' => $r['ready'], 'done' => $r['done'], 'total' => $r['total'], 'bbbeeLevel' => $r['bbbeeLevel'],
                    'csd' => collect($r['items'])->firstWhere('kind', 'csd')['reference'] ?? null,
                ];
            }),
            'filters' => (object) array_filter($filters, fn ($v): bool => filled($v)),
            'options' => ['sectors' => ProfileWizardController::SECTORS, 'provinces' => Province::options()],
        ]);
    }

    private static function uploaded(Request $request): UploadedFile
    {
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
