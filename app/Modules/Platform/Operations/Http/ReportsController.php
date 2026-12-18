<?php

namespace App\Modules\Platform\Operations\Http;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Platform\Achievements\Achievement;
use App\Modules\Platform\Operations\ReportCatalog;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** S22.5 Admin → Reports: every management report in one place, and the certificates issued so far. */
class ReportsController extends Controller
{
    public function __invoke(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/reports', [
            'groups' => ReportCatalog::all(),
            'certificates' => collect(Achievement::TYPES)->map(fn (string $label, string $type): array => [
                'label' => $label, 'count' => Achievement::where('type', $type)->whereNull('revoked_at')->count(),
            ])->values()->prepend(['label' => 'Course certificates', 'count' => Certificate::count()]),
        ]);
    }
}
