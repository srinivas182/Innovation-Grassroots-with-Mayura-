<?php

namespace App\Modules\Platform\Achievements;

use App\Models\User;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** S22.5 Issues process certificates once per person and subject, with a code in the same format as course certificates. */
class Achievements
{
    public static function issue(User $user, string $type, string $title, string $issuer, ?Model $subject = null, ?string $subjectName = null): Achievement
    {
        abort_unless(array_key_exists($type, Achievement::TYPES), 422);
        $key = ['user_id' => $user->id, 'type' => $type, 'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey()];
        $existing = Achievement::where($key)->first();
        if ($existing !== null) {
            return $existing;
        }
        do {
            $code = 'GE-'.Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        } while (Achievement::where('code', $code)->exists() || Certificate::where('code', $code)->exists());

        $achievement = Achievement::create($key + ['code' => $code, 'title' => $title, 'issuer' => $issuer, 'subject_name' => $subjectName, 'issued_at' => now()]);
        app(RecordAuditEvent::class)->handle('achievement.issued', $achievement, [], ['type' => $type]);
        app(Notifier::class)->send($user, Category::Account, 'New certificate: '.$title,
            'Anyone can check it with the code '.$code.'.', '/certificates/'.$code, 'See your certificate');

        return $achievement;
    }

    /** @return list<array{code: string, title: string, issuer: string, subject: string|null, issuedAt: string, type: string}> */
    public static function for(User $user): array
    {
        return Achievement::where('user_id', $user->id)->whereNull('revoked_at')->latest('issued_at')->get()->map(fn (Achievement $a): array => [
            'code' => $a->code, 'title' => $a->title, 'issuer' => $a->issuer, 'subject' => $a->subject_name,
            'issuedAt' => $a->issued_at->toDateString(), 'type' => Achievement::TYPES[$a->type] ?? $a->type,
        ])->values()->all();
    }
}
