<?php

namespace App\Modules\Ventures\IdeaBank;

use App\Modules\Mentorship\Support\MentorshipRecordPdf;
use App\Modules\Platform\Billing\BillingSettings;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\SellerBankAccount;
use FPDF;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * S59 Minutes of 30 Dec: the paperwork of an idea sale. The seller's payout account is copied when the deal is signed;
 * when HQ marks the transaction completed an invoice number and a completion certificate code are issued; both PDFs are
 * made from the deal itself, so buyer, seller and HQ always see the same document.
 */
final class IdeaDealPaperwork
{
    /** Copy where the seller is paid onto the deal, so a later change does not move money already on its way. */
    public static function snapshotBank(IdeaOffer $offer): void
    {
        $account = SellerBankAccount::where('user_id', $offer->idea->owner_id)->first();
        if ($account !== null) {
            $offer->forceFill(['seller_bank' => $account->bank])->save();

            return;
        }
        app(Notifier::class)->send($offer->idea->owner, Category::Ventures, 'Add your bank details to be paid for "'.$offer->idea->title.'"',
            'HQ pays you from escrow into your account. Add it on the deal page.', '/idea-offers/'.$offer->id, 'Add bank details', urgent: true);
    }

    /** Issued once, when the transaction is completed. */
    public static function issue(IdeaOffer $offer): void
    {
        if ($offer->invoice_number !== null) {
            return;
        }
        $prefix = (string) (BillingSettings::all()['invoice_prefix'] ?: 'GE');
        do {
            $code = 'TC-'.Str::upper(Str::random(8));
        } while (IdeaOffer::where('certificate_code', $code)->exists());
        $offer->forceFill(['invoice_number' => $prefix.'-IDEA-'.str_pad((string) $offer->id, 6, '0', STR_PAD_LEFT), 'invoice_issued_at' => now(), 'certificate_code' => $code])->save();
    }

    public static function verifyUrl(IdeaOffer $offer): string
    {
        return rtrim((string) config('app.url'), '/').'/idea-deals/verify/'.$offer->certificate_code;
    }

    /** The transaction invoice: the price paid to the seller, and Grassroots Enterprise's commission (with VAT if registered). */
    public static function invoicePdf(IdeaOffer $offer): string
    {
        $offer->loadMissing('idea.owner', 'buyer');
        $s = BillingSettings::all();
        $pdf = self::start('Invoice '.$offer->invoice_number);
        self::kicker($pdf, 'TAX INVOICE · IDEA BANK');
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->Cell(0, 10, self::t('Invoice '.$offer->invoice_number), 0, 1);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->MultiCell(0, 5, self::t('Issued '.self::date($offer->invoice_issued_at).' · Escrow reference '.$offer->escrow_reference), 0, 'L');
        $pdf->Ln(4);

        $y = $pdf->GetY();
        self::block($pdf, 18, $y, 'From', implode("\n", array_filter([(string) $s['legal_name'], $s['registration_number'] ? 'Reg. '.$s['registration_number'] : null,
            $s['vat_number'] ? 'VAT '.$s['vat_number'] : null, (string) $s['address'], (string) $s['email']])));
        self::block($pdf, 110, $y, 'Bill to (buyer)', $offer->buyer->name.($offer->organisation ? "\n".$offer->organisation : '')."\n".$offer->buyer->email);
        $pdf->SetY($y + 34);
        $pdf->MultiCell(0, 5, self::t('Seller: '.$offer->idea->owner->name.'. The price is paid to the seller through the escrow partner; Grassroots Enterprise never holds the money.'), 0, 'L');
        $pdf->Ln(3);

        $commission = (int) $offer->commission_amount;
        $split = BillingSettings::split($commission * 100);
        $rows = [
            [(Idea::DEALS[$offer->deal] ?? $offer->deal).' of the idea "'.$offer->idea->title.'" (paid to the seller)', $offer->amount * 100],
            ['Grassroots Enterprise commission ('.rtrim(rtrim((string) $offer->commission_percent, '0'), '.').'%)'.($split['vat'] > 0 ? ', excl. VAT' : ''), $split['subtotal']],
        ];
        if ($split['vat'] > 0) {
            $rows[] = ['VAT on commission ('.rtrim(rtrim((string) $s['vat_rate'], '0'), '.').'%)', $split['vat']];
        }
        $pdf->SetFillColor(16, 35, 58);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(134, 8, 'Description', 0, 0, 'L', true);
        $pdf->Cell(40, 8, 'Amount', 0, 1, 'R', true);
        $pdf->SetTextColor(16, 35, 58);
        $pdf->SetFont('Helvetica', '', 10);
        foreach ($rows as [$label, $cents]) {
            $x = $pdf->GetX();
            $top = $pdf->GetY();
            $pdf->MultiCell(134, 7, self::t($label), 'B', 'L');
            $h = $pdf->GetY() - $top;
            $pdf->SetXY($x + 134, $top);
            $pdf->Cell(40, $h, self::rand($cents), 'B', 1, 'R');
        }
        $pdf->SetFont('Helvetica', 'B', 12);
        $pdf->Cell(134, 10, 'Total paid by the buyer', 0, 0, 'R');
        $pdf->Cell(40, 10, self::rand($offer->amount * 100 + $commission * 100), 0, 1, 'R');
        $pdf->Ln(4);
        $pdf->SetFont('Helvetica', '', 9.5);
        $pdf->MultiCell(0, 5, self::t('Status: PAID. Money received in escrow on '.self::date($offer->funds_received_at).'.'
            .($offer->released_at ? ' Paid to the seller on '.self::date($offer->released_at).'.' : ' The seller is paid from escrow next.')), 0, 'L');
        $pdf->Ln(2);
        $pdf->SetTextColor(91, 107, 125);
        $pdf->MultiCell(0, 4.5, self::t('Grassroots Enterprise charges VAT only on its own commission, and only if it is VAT registered. The seller is responsible for any tax on the price they receive. '
            .'Signed agreement: on the deal page. This invoice was made automatically when HQ marked the transaction completed.'), 0, 'L');

        return (string) $pdf->Output('S');
    }

    /** The transaction completion certificate, with a QR code anyone can scan to check it. */
    public static function certificatePdf(IdeaOffer $offer): string
    {
        $offer->loadMissing('idea.owner', 'buyer');
        $pdf = self::start('Transaction completion certificate');
        MentorshipRecordPdf::qr($pdf, self::verifyUrl($offer), 152, 18, 38);
        self::kicker($pdf, 'GRASSROOTS ENTERPRISE · IDEA BANK');
        $pdf->SetFont('Helvetica', 'B', 22);
        $pdf->MultiCell(128, 10, 'Transaction completion certificate', 0, 'L');
        $pdf->Ln(2);
        $pdf->SetFont('Helvetica', '', 11);
        $deal = $offer->deal === 'sale' ? 'sale' : 'licence';
        $pdf->MultiCell(128, 6, self::t('This certifies that the '.$deal.' of the idea "'.$offer->idea->title.'" was completed through Grassroots Enterprise on '
            .self::date($offer->funds_received_at).'.'), 0, 'L');
        $pdf->SetY(max($pdf->GetY(), 66));
        $pdf->Ln(4);
        $rows = [
            ['Seller', $offer->idea->owner->name], ['Buyer', $offer->buyer->name.($offer->organisation ? ' for '.$offer->organisation : '')],
            ['Deal', Idea::DEALS[$offer->deal] ?? $offer->deal], ['Price', self::rand($offer->amount * 100)],
            ['Agreement signed', self::date($offer->concluded_at)], ['Money received in escrow', self::date($offer->funds_received_at)],
            ['Paid to the seller', $offer->released_at ? self::date($offer->released_at) : 'Next, from escrow'],
            ['Escrow reference', (string) $offer->escrow_reference], ['Invoice', (string) $offer->invoice_number], ['Certificate code', (string) $offer->certificate_code],
        ];
        foreach ($rows as $i => [$k, $v]) {
            $pdf->SetFillColor(...($i % 2 === 0 ? [233, 247, 240] : [255, 255, 255]));
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->Cell(60, 8, self::t($k), 0, 0, 'L', true);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->Cell(0, 8, self::t($v), 0, 1, 'L', true);
        }
        $pdf->Ln(6);
        $pdf->SetTextColor(91, 107, 125);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->MultiCell(0, 4.5, self::t('Scan the code or open '.self::verifyUrl($offer).' to check this certificate. It confirms the transaction, not the legal '
            .'protection of the idea. The signed agreement sets out what was sold or licensed.'), 0, 'L');

        return (string) $pdf->Output('S');
    }

    private static function start(string $title): FPDF
    {
        $pdf = new FPDF;
        $pdf->SetMargins(18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $pdf->SetTitle(self::t($title));
        // The four brand colours as a thin band at the top.
        foreach ([[247, 179, 43], [214, 51, 108], [47, 128, 237], [31, 169, 113]] as $i => $c) {
            $pdf->SetFillColor(...$c);
            $pdf->Rect(52.5 * $i, 0, 52.5, 4, 'F');
        }

        return $pdf;
    }

    private static function kicker(FPDF $pdf, string $text): void
    {
        $pdf->SetTextColor(11, 95, 70);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(0, 5, self::t($text), 0, 1);
        $pdf->SetTextColor(16, 35, 58);
    }

    private static function block(FPDF $pdf, float $x, float $y, string $title, string $body): void
    {
        $pdf->SetXY($x, $y);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(91, 107, 125);
        $pdf->Cell(86, 5, strtoupper($title), 0, 2);
        $pdf->SetTextColor(16, 35, 58);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->MultiCell(86, 5, self::t($body), 0, 'L');
    }

    private static function t(string $text): string
    {
        return (string) (@iconv('UTF-8', 'windows-1252//TRANSLIT', $text) ?: preg_replace('/[^\x20-\x7E\n]/', '?', $text));
    }

    private static function rand(int $cents): string
    {
        return 'R '.number_format($cents / 100, 2, '.', ' ');
    }

    private static function date(?Carbon $at): string
    {
        return $at === null ? '-' : $at->copy()->setTimezone('Africa/Johannesburg')->format('j F Y');
    }
}
