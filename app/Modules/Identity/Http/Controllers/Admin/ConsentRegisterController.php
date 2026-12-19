<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Platform\Models\AuditEvent;
use App\Modules\Platform\Models\SafeguardingCase;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S24 POPIA consent register: proof of who gave permission to hold their information, when, which version and how,
 * plus withdrawals and open deletion requests. Names only; no contact details.
 */
class ConsentRegisterController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');
        $active = Consent::where('purpose', DataConsent::PURPOSE)->whereNotNull('granted_at')->whereNull('withdrawn_at');

        return Inertia::render('admin/consents', [
            'version' => DataConsent::VERSION,
            'totals' => [
                'people' => User::count(),
                'current' => (clone $active)->where('version', DataConsent::VERSION)->count(),
                'older' => (clone $active)->where('version', '!=', DataConsent::VERSION)->count(),
                'withdrawn' => Consent::where('purpose', DataConsent::PURPOSE)->whereNotNull('withdrawn_at')->count(),
                'openRequests' => SafeguardingCase::where('kind', 'popia')->where('reason', 'deletion')->whereIn('status', SafeguardingCase::ACTIVE)->count(),
            ],
            'notYet' => User::whereNotIn('id', (clone $active)->where('version', DataConsent::VERSION)->select('user_id'))
                ->orderBy('name')->limit(50)->get(['id', 'name', 'created_at'])
                ->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name, 'joined' => $u->created_at?->format('j M Y')]),
            'events' => $this->events(100),
        ]);
    }

    /** The register as a CSV file, for the Information Officer. */
    public function export(): StreamedResponse
    {
        Gate::authorize('staff');

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Person', 'User ID', 'What', 'Version', 'How', 'When (SAST)', 'Device IP']);
            foreach ($this->events(5000) as $e) {
                fputcsv($out, [$e['name'], $e['userId'], $e['what'], $e['version'], $e['how'], $e['at'], $e['ip']]);
            }
            fclose($out);
        }, 'consent-register-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return list<array{name: string, userId: int|null, what: string, version: string, how: string, at: string, ip: string}> */
    private function events(int $limit): array
    {
        $events = AuditEvent::whereIn('action', ['consent.granted', 'consent.withdrawn'])->where('subject_type', (new Consent)->getMorphClass())
            ->latest('id')->limit($limit * 3)->get();
        $consents = Consent::whereIn('id', $events->pluck('subject_id'))->where('purpose', DataConsent::PURPOSE)->with('user:id,name')->get()->keyBy('id');
        $rows = [];
        foreach ($events as $e) {
            $c = $consents->get($e->subject_id);
            if ($c === null || count($rows) >= $limit) {
                continue;
            }
            $after = is_array($e->after) ? $e->after : [];
            $rows[] = [
                'name' => $c->user->name ?? 'Deleted account', 'userId' => $c->user_id,
                'what' => $e->action === 'consent.granted' ? 'Gave permission' : 'Withdrew permission',
                'version' => (string) ($after['version'] ?? $c->version), 'how' => self::HOW[$after['how'] ?? ''] ?? 'Not recorded',
                'at' => $e->created_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'), 'ip' => (string) ($e->ip_address ?? ''),
            ];
        }

        return $rows;
    }

    private const HOW = ['registration' => 'At sign-up', 'sign_in' => 'On sign-in', 'settings' => 'In settings', 'guardian' => 'By parent or guardian', 'demo' => 'Demo data'];
}
