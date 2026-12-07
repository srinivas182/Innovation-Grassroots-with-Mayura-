<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Models\AuditEvent;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes one audit event. Sensitive attributes are never stored.
 */
class RecordAuditEvent
{
    /** Attributes that must never be written to the audit log. */
    public const REDACTED = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function handle(string $action, ?Model $subject = null, array $before = [], array $after = []): AuditEvent
    {
        $request = app()->runningInConsole() ? null : request();

        return AuditEvent::create([
            'actor_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before' => $this->redact($before),
            'after' => $this->redact($after),
            'ip_address' => $request?->ip(),
            'user_agent' => $request !== null ? substr((string) $request->userAgent(), 0, 500) : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>|null
     */
    private function redact(array $values): ?array
    {
        $kept = array_diff_key($values, array_flip(self::REDACTED));

        return $kept === [] ? null : $kept;
    }
}
