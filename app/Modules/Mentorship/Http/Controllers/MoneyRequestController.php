<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\Funds;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S30 Money from a mentor, step by step. The team asks (amount, what for, the invoice or quote, who is paid); the mentor
 * approves or declines; the mentor pays outside the platform and uploads proof of payment; the team confirms it arrived,
 * or says it did not (HQ sees that). A confirmed payment becomes an entry in the mentor investment ledger, which HQ checks.
 * The platform never holds or moves money.
 */
class MoneyRequestController extends Controller
{
    private const FILE = ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'];

    public function store(Request $request, Team $team): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($team->isMember($user), 403);
        $mentorship = $team->activeMentorship();
        if ($mentorship === null) {
            throw ValidationException::withMessages(['amount' => 'Your team needs a mentor before asking for money.']);
        }
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(MentorInvestment::CATEGORIES))],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'purpose' => ['required', 'string', 'min:10', 'max:300'],
            'payee' => ['required', Rule::in(array_keys(MoneyRequest::PAYEES))],
            'supplier_name' => ['required_if:payee,supplier', 'nullable', 'string', 'max:160'],
            'invoice' => ['required', ...self::FILE],
            'bank' => ['required_if:payee,student', 'nullable', 'string', 'max:80'],
            'holder' => ['required_if:payee,student', 'nullable', 'string', 'max:120'],
            'account' => ['required_if:payee,student', 'nullable', 'string', 'regex:/^\d{6,16}$/'],
            'branch' => ['required_if:payee,student', 'nullable', 'string', 'regex:/^\d{6}$/'],
        ], [
            'invoice.required' => 'Upload the invoice or quote, so your mentor sees what the money is for.',
            'supplier_name.required_if' => 'Name the supplier on the invoice.',
            'account.regex' => 'Enter the account number: 6 to 16 digits.', 'branch.regex' => 'Enter the 6-digit branch code.',
        ]);
        $money = MoneyRequest::create([
            'team_id' => $team->id, 'mentor_id' => $mentorship->mentor_id, 'requested_by' => $user->id,
            'category' => $data['category'], 'amount' => $data['amount'], 'purpose' => $data['purpose'], 'payee' => $data['payee'],
            // Bank details are only kept when the student is paid; the supplier's are on the invoice.
            'supplier_name' => $data['payee'] === 'supplier' ? $data['supplier_name'] : null,
            'bank_details' => $data['payee'] === 'student' ? ['bank' => $data['bank'], 'holder' => $data['holder'], 'account' => $data['account'], 'branch' => $data['branch']] : null,
            'invoice_path' => $request->file('invoice')?->store('mentor-money/invoices', ['disk' => DocumentStorage::disk()]),
        ]);
        app(RecordAuditEvent::class)->handle('mentor_money.requested', $money, [], ['amount' => $money->amount]);
        app(Notifier::class)->send($mentorship->mentor, Category::Mentoring, $team->name.' asked you for R'.number_format($money->amount, 0, '.', ' '),
            $money->purpose, route('mentorship.ledger', $team->slug, false), 'Review the request', alwaysEmail: true);

        return back()->with('status', 'money-requested');
    }

    public function decide(Request $request, Team $team, MoneyRequest $money): RedirectResponse
    {
        $this->forTeam($team, $money);
        $mentor = $this->mentorOf($request, $money);
        abort_unless($money->status === 'requested', 409);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'decline'])], 'note' => ['required_if:decision,decline', 'nullable', 'string', 'max:500']],
            ['note.required_if' => 'Tell the team why, so they know what to do next.']);
        $money->update(['status' => $data['decision'] === 'approve' ? 'approved' : 'declined', 'decision_note' => $data['note'] ?? null, 'decided_at' => now()]);
        app(RecordAuditEvent::class)->handle('mentor_money.'.$money->status, $money);
        $this->tellTeam($team, $data['decision'] === 'approve'
            ? [$mentor->name.' approved your request for R'.number_format($money->amount, 0, '.', ' '), 'They will pay '.($money->payee === 'supplier' ? $money->supplier_name : 'you').' and upload the proof of payment.']
            : [$mentor->name.' declined your request for R'.number_format($money->amount, 0, '.', ' '), $money->decision_note]);

        return back()->with('status', $data['decision'] === 'approve' ? 'Approved. Pay from your bank, then record it here.' : 'Declined. The team sees your note.');
    }

    /** The mentor paid, outside the platform, and uploads the proof of payment. */
    public function paid(Request $request, Team $team, MoneyRequest $money): RedirectResponse
    {
        $this->forTeam($team, $money);
        $mentor = $this->mentorOf($request, $money);
        abort_unless(in_array($money->status, ['approved', 'problem'], true), 409);
        $data = $request->validate([
            'paid_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$money->created_at?->toDateString()],
            'payment_reference' => ['required', 'string', 'max:80'],
            'proof' => ['required', ...self::FILE],
        ], ['proof.required' => 'Upload the proof of payment from your bank.', 'payment_reference.required' => 'Enter the payment reference.',
            // Retest 27 Dec: plain words, not "The paid on field is required".
            'paid_on.required' => 'Enter the date you paid.', 'paid_on.date' => 'Enter the date as dd/mm/yyyy.',
            'paid_on.before_or_equal' => 'The date paid cannot be in the future.', 'paid_on.after_or_equal' => 'The date paid cannot be before the team asked.']);
        if ($money->proof_path !== null) {
            Storage::disk(DocumentStorage::disk())->delete($money->proof_path);
        }
        $money->update(['status' => 'paid', 'paid_on' => $data['paid_on'], 'payment_reference' => $data['payment_reference'], 'paid_at' => now(), 'problem_note' => null,
            'mentor_fund_id' => $request->boolean('own_money') ? null : Funds::activeFor($mentor->id)?->id,
            'proof_path' => $request->file('proof')?->store('mentor-money/proofs', ['disk' => DocumentStorage::disk()])]);
        app(RecordAuditEvent::class)->handle('mentor_money.paid', $money, [], ['reference' => $money->payment_reference]);
        $this->tellTeam($team, [$mentor->name.' paid R'.number_format($money->amount, 0, '.', ' '), 'Check that it arrived, then confirm it on the Mentor money page.']);

        return back()->with('status', 'Payment recorded. The team is asked to confirm it arrived.');
    }

    /** The team confirms the money arrived (it goes into the ledger for HQ), or says it did not (HQ is told). */
    public function confirm(Request $request, Team $team, MoneyRequest $money): RedirectResponse
    {
        $this->forTeam($team, $money);
        $user = $this->user($request);
        abort_unless($team->isMember($user), 403);
        abort_unless($money->status === 'paid', 409);
        $data = $request->validate(['received' => ['required', 'boolean'], 'note' => ['required_if:received,false', 'nullable', 'string', 'max:500']],
            ['note.required_if' => 'Say what is wrong, for example the supplier has not seen the money.']);

        if ($data['received']) {
            DB::transaction(function () use ($money): void {
                $entry = MentorInvestment::create([
                    'mentor_id' => $money->mentor_id, 'team_id' => $money->team_id, 'category' => $money->category, 'amount' => $money->amount,
                    'spent_on' => $money->paid_on, 'description' => mb_substr($money->purpose.' (paid to '.($money->payee === 'supplier' ? $money->supplier_name : 'the team lead').', ref '.$money->payment_reference.')', 0, 300),
                    'receipt_path' => $money->proof_path, 'mentor_fund_id' => $money->mentor_fund_id,
                ]);
                $money->update(['status' => 'received', 'received_at' => now(), 'mentor_investment_id' => $entry->id]);
            });
            app(Notifier::class)->send($money->mentor, Category::Mentoring, $team->name.' confirmed your payment of R'.number_format($money->amount, 0, '.', ' '),
                'It is in your mentor investment record; HQ checks it next.', route('mentorship.ledger', $team->slug, false), 'Open');
        } else {
            $money->update(['status' => 'problem', 'problem_note' => $data['note']]);
            app(Notifier::class)->send($money->mentor, Category::Mentoring, $team->name.' has not received your payment', $data['note'],
                route('mentorship.ledger', $team->slug, false), 'Open', alwaysEmail: true);
        }
        app(RecordAuditEvent::class)->handle('mentor_money.'.$money->status, $money);

        return back()->with('status', $data['received'] ? 'Thank you. The money is recorded on your venture and in the funder’s report.' : 'Sent to your mentor and HQ. They will sort it out.');
    }

    public function cancel(Request $request, Team $team, MoneyRequest $money): RedirectResponse
    {
        $this->forTeam($team, $money);
        abort_unless($team->isMember($this->user($request)) && $money->status === 'requested', 409);
        $money->update(['status' => 'cancelled']);

        return back();
    }

    /** The invoice or the proof of payment: for the team, its mentor and staff only. */
    public function file(Request $request, Team $team, MoneyRequest $money, string $kind): StreamedResponse
    {
        $this->forTeam($team, $money);
        $user = $this->user($request);
        abort_unless($team->isMember($user) || $money->mentor_id === $user->id || Gate::allows('staff'), 403);
        $path = $kind === 'proof' ? $money->proof_path : $money->invoice_path;
        abort_if($path === null, 404);

        return Storage::disk(DocumentStorage::disk())->download($path, ($kind === 'proof' ? 'proof-of-payment-' : 'invoice-').$money->id.'.'.pathinfo($path, PATHINFO_EXTENSION));
    }

    /** @return array<string, mixed> One request as a row, with bank details in full only for the mentor who pays. */
    public static function row(MoneyRequest $m, User $viewer): array
    {
        $payer = $m->mentor_id === $viewer->id && in_array($m->status, ['approved', 'problem'], true);

        return [
            'id' => $m->id, 'amount' => $m->amount, 'category' => MentorInvestment::CATEGORIES[$m->category] ?? $m->category, 'purpose' => $m->purpose,
            'payee' => $m->payee, 'payeeLabel' => $m->payee === 'supplier' ? ($m->supplier_name ?? 'Supplier') : 'The team lead',
            'bank' => $m->bank_details === null ? null : ($payer ? $m->bank_details : ['bank' => $m->bank_details['bank'], 'holder' => $m->bank_details['holder'], 'account' => $m->maskedAccount(), 'branch' => $m->bank_details['branch']]),
            'status' => $m->status, 'statusLabel' => MoneyRequest::STATUSES[$m->status] ?? $m->status,
            'requestedBy' => $m->requester->name, 'requestedAt' => $m->created_at?->format('j M Y'),
            'note' => $m->decision_note, 'problem' => $m->problem_note,
            'paidOn' => $m->paid_on?->format('j M Y'), 'reference' => $m->payment_reference,
            'invoiceUrl' => $m->invoice_path ? route('mentorship.money.file', [$m->team->slug, $m->id, 'invoice'], false) : null,
            'proofUrl' => $m->proof_path ? route('mentorship.money.file', [$m->team->slug, $m->id, 'proof'], false) : null,
        ];
    }

    /** @param  array{0: string, 1: string|null}  $message */
    private function tellTeam(Team $team, array $message): void
    {
        foreach ($team->members as $member) {
            app(Notifier::class)->send($member, Category::Mentoring, $message[0], $message[1], route('mentorship.ledger', $team->slug, false), 'Open mentor money', alwaysEmail: true);
        }
    }

    private function forTeam(Team $team, MoneyRequest $money): void
    {
        abort_unless($money->team_id === $team->id, 404);
    }

    private function mentorOf(Request $request, MoneyRequest $money): User
    {
        $user = $this->user($request);
        abort_unless($money->mentor_id === $user->id, 403);

        return $user;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
