<?php

namespace App\Modules\Investing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Investing\Statements\InvestorStatement;
use App\Modules\Investing\Statements\TaxYear;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** S13.2 Investors' statements by tax year, any time. */
class StatementController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $years = InvestorStatement::years($user);

        return Inertia::render('investing/statements', [
            'years' => array_map(fn (int $y): array => ['year' => $y, 'label' => (new TaxYear($y))->label(), 'complete' => (new TaxYear($y))->isComplete()], $years),
            'current' => in_array(TaxYear::current()->year, $years, true) ? (new InvestorStatement($user, TaxYear::current()))->data()['totals'] : null,
        ]);
    }

    public function download(Request $request, int $year): HttpResponse
    {
        $user = $this->user($request);
        abort_unless(in_array($year, InvestorStatement::years($user), true), 404);
        app(RecordAuditEvent::class)->handle('statement.downloaded', null, [], ['year' => $year]);

        return response((new InvestorStatement($user, new TaxYear($year)))->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="grassroots-investment-statement-'.$year.'.pdf"',
        ]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
