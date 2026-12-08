<?php

namespace App\Modules\Investing\Statements;

use App\Models\User;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Portfolio\Valuation;
use App\Modules\Investing\Support\Fx;
use App\Modules\Investing\Support\Syndicates;
use FPDF;

/**
 * S13.2 An investor's statement for one tax year: commitments made, money paid into and out of
 * escrow, and holdings at the year end from verified rounds with shares, price and base cost (what
 * the investor paid, used for capital gains tax). No tax certificate: section 12J closed to new
 * investments on 30 June 2021 (decision 4).
 */
class InvestorStatement
{
    public function __construct(private readonly User $investor, private readonly TaxYear $year) {}

    /**
     * Tax years in which this investor has any activity, newest first.
     *
     * @return list<int>
     */
    public static function years(User $investor): array
    {
        $dates = Commitment::where('user_id', $investor->id)->pluck('created_at')
            ->merge(EscrowPayment::whereHas('commitment', fn ($q) => $q->where('user_id', $investor->id))->get(['paid_at', 'released_at', 'refunded_at'])
                ->flatMap(fn (EscrowPayment $p): array => array_filter([$p->paid_at, $p->released_at, $p->refunded_at])))
            ->filter();
        $years = $dates->map(fn ($d): int => TaxYear::containing($d)->year)->unique()->sortDesc()->values()->all();

        return array_values(array_map('intval', $years));
    }

    /**
     * @return array{
     *   investor: string, email: string, year: string, currency: string|null,
     *   commitments: list<array{date: string, venture: string, amount: int, status: string}>,
     *   escrow: list<array{date: string, venture: string, reference: string, what: string, amount: int}>,
     *   holdings: list<array{venture: string, round: string, shares: int, price: string, baseCost: int, percent: float, estimate: int|null}>,
     *   totals: array{committed: int, paidIn: int, refunded: int, baseCost: int, estimate: int}
     * }
     */
    public function data(): array
    {
        [$from, $to] = [$this->year->start(), $this->year->end()];
        $commitments = Commitment::with('venture:id,name')->where('user_id', $this->investor->id)->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get()
            ->map(fn (Commitment $c): array => ['date' => $c->created_at?->format('j M Y') ?? '', 'venture' => $c->venture->name, 'amount' => $c->amount, 'status' => Commitment::STATUSES[$c->status]])->values()->all();

        $escrow = [];
        $payments = EscrowPayment::with('commitment.venture:id,name', 'partner:id,name')->whereHas('commitment', fn ($q) => $q->where('user_id', $this->investor->id))->get();
        foreach ($payments as $p) {
            foreach (['paid_at' => 'Paid into escrow ('.$p->partner->name.')', 'released_at' => 'Released to the venture', 'refunded_at' => 'Refunded to you'] as $column => $what) {
                $at = $p->{$column};
                if ($at !== null && $at->between($from, $to)) {
                    $escrow[] = ['at' => $at, 'date' => $at->format('j M Y'), 'venture' => $p->commitment->venture->name, 'reference' => $p->reference, 'what' => $what, 'amount' => $p->amount];
                }
            }
        }
        usort($escrow, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        $escrow = array_map(fn (array $e): array => array_diff_key($e, ['at' => true]), $escrow);

        // Holdings at the year end: every verified round this investor was in, closed on or before it.
        $holdings = [];
        $rounds = FundingRound::verified()->with('venture:id,name')->where('closed_at', '<=', $to)
            ->whereIn('id', Commitment::where('user_id', $this->investor->id)->where('status', 'closed')->select('round_id'))->orderBy('closed_at')->get();
        foreach ($rounds as $round) {
            $price = 'R'.rtrim(rtrim(number_format((float) $round->price_per_share, 4, '.', ' '), '0'), '.');
            foreach ($round->cap_table as $row) {
                if (($row['investor_id'] ?? null) === $this->investor->id) {
                    $holdings[] = ['venture' => $round->venture->name, 'round' => $round->closed_at->format('j M Y'), 'shares' => (int) $row['new'],
                        'price' => $price, 'baseCost' => (int) $row['amount'], 'percent' => round((float) $row['percent'], 2),
                        'estimate' => Valuation::estimate($round->venture_id, (int) $row['new'], $to)['value'] ?? null];
                }
            }
            // S14.3 Holdings through a syndicate: the backer's share of the nominee-held line.
            foreach (Commitment::where('user_id', $this->investor->id)->where('round_id', $round->id)->whereNotNull('syndicate_id')->get() as $backing) {
                $through = Syndicates::lookThrough($backing, $round);
                if ($through !== null) {
                    $holdings[] = ['venture' => $round->venture->name.' (via '.$through['via'].($through['nomineeReference'] !== null ? ', ref '.$through['nomineeReference'] : '').')',
                        'round' => $round->closed_at->format('j M Y'), 'shares' => $through['shares'], 'price' => $price, 'baseCost' => $backing->amount, 'percent' => $through['percent'],
                        'estimate' => Valuation::estimate($round->venture_id, $through['shares'], $to)['value'] ?? null];
                }
            }
        }

        return [
            'investor' => $this->investor->name, 'email' => $this->investor->email, 'year' => $this->year->label(),
            'currency' => Fx::for($this->investor)['currency'] ?? null,
            'commitments' => $commitments, 'escrow' => $escrow, 'holdings' => $holdings,
            'totals' => [
                'committed' => array_sum(array_column($commitments, 'amount')),
                'paidIn' => array_sum(array_map(fn (array $e): int => str_starts_with($e['what'], 'Paid into') ? $e['amount'] : 0, $escrow)),
                'refunded' => array_sum(array_map(fn (array $e): int => $e['what'] === 'Refunded to you' ? $e['amount'] : 0, $escrow)),
                'baseCost' => array_sum(array_column($holdings, 'baseCost')),
                'estimate' => array_sum(array_map(fn (array $h): int => $h['estimate'] ?? 0, $holdings)),
            ],
        ];
    }

    public function pdf(): string
    {
        $d = $this->data();
        $latin = fn (string $t): string => (string) (@iconv('UTF-8', 'windows-1252//TRANSLIT', $t) ?: preg_replace('/[^\x20-\x7E]/', '?', $t));
        $money = function (int $rand) use ($d): string {
            $text = 'R'.number_format($rand, 0, '.', ' ');
            if ($d['currency'] !== null && ($converted = Fx::convert($rand, $d['currency'])) !== null) {
                $text .= ' ('.$d['currency'].' '.number_format($converted, 2, '.', ' ').')';
            }

            return $text;
        };
        $pdf = new FPDF;
        $pdf->SetMargins(18, 18);
        $pdf->SetTitle($latin('Investment statement '.$this->year->year));
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->Cell(0, 9, 'Grassroots Enterprise investment statement', 0, 1);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->MultiCell(0, 5, $latin($d['investor'].' ('.$d['email'].")\n".$d['year']."\nIssued ".now('Africa/Johannesburg')->format('j F Y')));
        $section = function (string $title, array $header, array $widths, array $rows, string $empty) use ($pdf, $latin): void {
            $pdf->Ln(4);
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->Cell(0, 7, $latin($title), 0, 1);
            $pdf->SetFont('Helvetica', 'B', 9);
            foreach ($header as $i => $h) {
                $pdf->Cell($widths[$i], 6, $latin($h), 'B');
            }
            $pdf->Ln();
            $pdf->SetFont('Helvetica', '', 9);
            if ($rows === []) {
                $pdf->Cell(0, 6, $latin($empty), 0, 1);
            }
            foreach ($rows as $row) {
                foreach (array_values($row) as $i => $cell) {
                    $pdf->Cell($widths[$i], 6, $latin(mb_strimwidth((string) $cell, 0, (int) ($widths[$i] / 1.9), '…')));
                }
                $pdf->Ln();
            }
        };
        $section('Commitments made', ['Date', 'Venture', 'Amount', 'Status'], [28, 62, 50, 34],
            array_map(fn (array $c): array => [$c['date'], $c['venture'], $money($c['amount']), $c['status']], $d['commitments']), 'None this year.');
        $section('Escrow', ['Date', 'Venture', 'Reference', 'What happened', 'Amount'], [24, 40, 26, 44, 40],
            array_map(fn (array $e): array => [$e['date'], $e['venture'], $e['reference'], $e['what'], $money($e['amount'])], $d['escrow']), 'No escrow payments this year.');
        $section('Holdings at '.$this->year->end()->format('j F Y'), ['Venture', 'Round closed', 'Shares', 'Price', 'Base cost', 'Stake', 'Estimate*'], [40, 22, 20, 18, 30, 14, 30],
            array_map(fn (array $h): array => [$h['venture'], $h['round'], number_format($h['shares'], 0, '.', ' '), $h['price'], $money($h['baseCost']), $h['percent'].'%',
                $h['estimate'] === null ? 'no recent price' : $money($h['estimate'])], $d['holdings']), 'No holdings from verified rounds yet.');
        $pdf->Ln(4);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->MultiCell(0, 5, $latin('Totals: committed '.$money($d['totals']['committed']).'; paid into escrow '.$money($d['totals']['paidIn']).'; refunded '.$money($d['totals']['refunded']).'; base cost of holdings '.$money($d['totals']['baseCost']).'; estimated value* '.$money($d['totals']['estimate']).'.'));
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->MultiCell(0, 4, $latin('* Estimate: your shares at the price of the venture\'s latest verified round in the three years before the statement date. It is not a market value: unlisted shares cannot easily be sold and may be worth much less, or nothing. '.'Base cost is what you paid for your shares, which you need for capital gains tax when you sell them. Investments in unlisted companies do not qualify for a tax deduction: the section 12J venture capital incentive closed to new investments on 30 June 2021, so no tax certificate is issued. Amounts in another currency use the exchange rate on the date of this statement and are for information only. This statement is not tax advice; speak to a registered tax practitioner. Grassroots Enterprise never holds investors\' money: escrow is held by the licensed partner named above.'));

        return $pdf->Output('S');
    }
}
