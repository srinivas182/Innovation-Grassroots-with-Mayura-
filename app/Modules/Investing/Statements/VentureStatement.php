<?php

namespace App\Modules\Investing\Statements;

use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Ventures\Models\Venture;
use FPDF;

/**
 * S13.3 A venture's statement for its founders: each round, the money released through escrow, the
 * escrow partner's fees, the platform's success fees (deducted or invoiced) and what the venture received.
 */
class VentureStatement
{
    public function __construct(private readonly Venture $venture) {}

    /**
     * @return array{
     *   rounds: list<array{closed: string, status: string, raised: int}>,
     *   payments: list<array{date: string, reference: string, investor: string, amount: int, partnerFee: int, successFee: int, how: string, net: int}>,
     *   totals: array{released: int, partnerFees: int, successFees: int, invoiced: int, net: int}
     * }
     */
    public function data(): array
    {
        $rounds = FundingRound::where('venture_id', $this->venture->id)->orderBy('closed_at')->get()
            ->map(fn (FundingRound $r): array => ['closed' => $r->closed_at->format('j M Y'), 'status' => ucfirst($r->status), 'raised' => $r->total_raised])->values()->all();
        $payments = EscrowPayment::with('commitment.user:id,name', 'partner:id,driver')->where('status', 'released')
            ->whereHas('commitment', fn ($q) => $q->where('venture_id', $this->venture->id))->orderBy('released_at')->get();
        $invoices = Invoice::whereIn('id', $payments->pluck('success_fee_invoice_id')->filter())->get()->keyBy('id');
        $rows = $payments->map(function (EscrowPayment $p) use ($invoices): array {
            $invoice = $p->success_fee_invoice_id === null ? null : $invoices->get($p->success_fee_invoice_id);
            $invoiced = $invoice !== null;

            return [
                'date' => $p->released_at?->format('j M Y') ?? '', 'reference' => $p->reference, 'investor' => $p->commitment->user->name,
                'amount' => $p->amount, 'partnerFee' => $p->fee, 'successFee' => $p->success_fee,
                'how' => $p->success_fee === 0 ? 'None' : ($invoiced ? 'Invoice '.$invoice->number : 'Deducted at payout'),
                // An invoiced success fee is paid separately, so the payout itself is only less the partner's fee.
                'net' => $invoiced ? $p->amount - $p->fee : $p->net(),
            ];
        })->values()->all();

        return [
            'rounds' => $rounds,
            'payments' => $rows,
            'totals' => [
                'released' => array_sum(array_column($rows, 'amount')), 'partnerFees' => array_sum(array_column($rows, 'partnerFee')),
                'successFees' => array_sum(array_column($rows, 'successFee')),
                'invoiced' => (int) $payments->filter(fn (EscrowPayment $p): bool => $p->success_fee_invoice_id !== null)->sum('success_fee'),
                'net' => array_sum(array_column($rows, 'net')),
            ],
        ];
    }

    public function pdf(): string
    {
        $d = $this->data();
        $latin = fn (string $t): string => (string) (@iconv('UTF-8', 'windows-1252//TRANSLIT', $t) ?: preg_replace('/[^\x20-\x7E]/', '?', $t));
        $r = fn (int $n): string => 'R'.number_format($n, 0, '.', ' ');
        $pdf = new FPDF('L');
        $pdf->SetMargins(15, 15);
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->Cell(0, 9, $latin('Funding statement: '.$this->venture->name), 0, 1);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Cell(0, 6, $latin(trim(($this->venture->legal_name ?? '').' '.($this->venture->cipc_number ?? '')).' · issued '.now('Africa/Johannesburg')->format('j F Y')), 0, 1);
        $table = function (string $title, array $header, array $widths, array $rows) use ($pdf, $latin): void {
            $pdf->Ln(3);
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->Cell(0, 7, $latin($title), 0, 1);
            $pdf->SetFont('Helvetica', 'B', 9);
            foreach ($header as $i => $h) {
                $pdf->Cell($widths[$i], 6, $latin($h), 'B');
            }
            $pdf->Ln();
            $pdf->SetFont('Helvetica', '', 9);
            if ($rows === []) {
                $pdf->Cell(0, 6, 'None yet.', 0, 1);
            }
            foreach ($rows as $row) {
                foreach (array_values($row) as $i => $cell) {
                    $pdf->Cell($widths[$i], 6, $latin(mb_strimwidth((string) $cell, 0, (int) ($widths[$i] / 1.9), '…')));
                }
                $pdf->Ln();
            }
        };
        $table('Rounds', ['Closed', 'Status', 'Raised'], [40, 40, 50], array_map(fn (array $x): array => [$x['closed'], $x['status'], $r($x['raised'])], $d['rounds']));
        $table('Money released through escrow', ['Released', 'Reference', 'Investor', 'Amount', 'Escrow fee', 'Success fee', 'How the success fee is paid', 'Paid to you'], [24, 26, 46, 30, 26, 28, 56, 30],
            array_map(fn (array $p): array => [$p['date'], $p['reference'], $p['investor'], $r($p['amount']), $r($p['partnerFee']), $r($p['successFee']), $p['how'], $r($p['net'])], $d['payments']));
        $t = $d['totals'];
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->MultiCell(0, 5, $latin('Totals: released '.$r($t['released']).'; escrow fees '.$r($t['partnerFees']).'; success fees '.$r($t['successFees']).' (of which invoiced separately '.$r($t['invoiced']).'); paid to the venture '.$r($t['net']).'.'));
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->MultiCell(0, 4, 'Grassroots Enterprise never holds investors\' money: the licensed escrow partner pays the venture. Rounds count on investor portfolios once our team verifies them.');

        return $pdf->Output('S');
    }
}
