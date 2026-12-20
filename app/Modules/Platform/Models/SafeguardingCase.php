<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A case in the staff queue. Despite the table name this holds every kind of case:
 * safeguarding (reported or flagged messages), disputes and POPIA requests.
 * Safeguarding cases are always handled first.
 *
 * @property string $kind
 * @property string|null $subject
 * @property int|null $other_party_id
 * @property int|null $assigned_to
 * @property int|null $handled_by
 * @property Carbon|null $due_at
 * @property Carbon|null $escalated_at
 * @property Carbon|null $deadline_alerted_at
 * @property string|null $export_path
 * @property-read User|null $assignee
 * @property-read User|null $otherParty
 * @property int $id
 * @property int|null $reporter_id
 * @property int|null $message_id
 * @property int|null $conversation_id
 * @property string $source
 * @property string $reason
 * @property string|null $details
 * @property bool $involves_minor
 * @property string $status
 * @property string|null $resolution
 * @property Carbon $created_at
 * @property Carbon|null $resolved_at
 * @property-read User|null $reporter
 * @property-read Message|null $message
 */
class SafeguardingCase extends Model
{
    public const TARGET_HOURS = 24;

    /** Target time per kind of case, in hours. */
    public const TARGETS = ['safeguarding' => 24, 'dispute' => 72, 'popia' => 720];

    public const KINDS = ['safeguarding' => 'Safeguarding', 'dispute' => 'Dispute', 'popia' => 'POPIA request'];

    public const REASONS = ['contact_sharing', 'harassment', 'inappropriate', 'grooming_concern', 'scam', 'spam', 'other'];

    /** QA E2E-51 Safety reports people can make themselves from Help, in plain words. */
    public const SAFEGUARDING_REASONS = [
        'harassment' => 'Someone is harassing or bullying me', 'grooming_concern' => 'Someone is making me feel unsafe or uncomfortable',
        'contact_sharing' => 'Someone asked for my private contact details', 'inappropriate' => 'Inappropriate messages or content', 'other' => 'Another safety worry',
    ];

    public const DISPUTE_REASONS = [
        'mentor_conduct' => 'Mentor conduct', 'team_disagreement' => 'Team disagreement', 'investor' => 'Investor',
        'payment' => 'Payment or fees', 'organisation' => 'Partner organisation', 'other' => 'Something else',
    ];

    public const POPIA_REASONS = ['access' => 'Copy of my data', 'correction' => 'Correct my details', 'deletion' => 'Delete my account and data'];

    /** Statuses that still need work. */
    public const ACTIVE = ['open', 'in_progress', 'escalated'];

    protected $attributes = ['kind' => 'safeguarding', 'status' => 'open'];

    protected $fillable = [
        'kind', 'reporter_id', 'other_party_id', 'message_id', 'conversation_id', 'source', 'reason', 'subject', 'details',
        'involves_minor', 'status', 'assigned_to', 'due_at', 'escalated_at', 'resolution', 'export_path', 'handled_by', 'resolved_at', 'deadline_alerted_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (SafeguardingCase $case): void {
            $case->due_at ??= now()->addHours(self::TARGETS[$case->kind] ?? 72);
        });
        // QA E2E-53 A safety case about a child tells their guardian a review is open: no details, never the guardian
        // when they are the other person in the case. Staff contact the guardian themselves.
        static::created(function (SafeguardingCase $case): void {
            foreach ($case->guardiansToTell() as [$guardian, $child]) {
                app(Notifier::class)->send($guardian, Category::Safeguarding, 'A safety review is open for '.strtok($child->name, ' '),
                    'Someone raised a concern that involves your child. Our safeguarding team is looking into it and will contact you. Your child is not in trouble.', '/my-children', 'See your children', true);
            }
        });
    }

    /** The under-18 this case is about: the person who reported it, or the other person. */
    public function child(): ?User
    {
        foreach ([$this->reporter_id, $this->other_party_id] as $id) {
            $person = $id === null ? null : User::find($id);
            if ($person !== null && $person->date_of_birth !== null && $person->date_of_birth->age < 18) {
                return $person;
            }
        }

        return null;
    }

    /** @return list<array{0: User, 1: User}> */
    public function guardiansToTell(): array
    {
        $child = $this->involves_minor && $this->kind === 'safeguarding' ? $this->child() : null;
        if ($child === null) {
            return [];
        }
        $consent = GuardianConsent::where('minor_id', $child->id)->where('status', GuardianConsent::CONSENTED)->latest('id')->first();
        $guardian = $consent === null ? null : User::where('mobile', $consent->guardian_mobile)->first();
        if ($guardian === null || in_array($guardian->id, [$this->reporter_id, $this->other_party_id], true)) {
            return [];
        }

        return [[$guardian, $child]];
    }

    protected function casts(): array
    {
        return ['involves_minor' => 'boolean', 'resolved_at' => 'datetime', 'due_at' => 'datetime', 'escalated_at' => 'datetime', 'deadline_alerted_at' => 'datetime'];
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, self::ACTIVE, true) && $this->due_at !== null && $this->due_at->isPast();
    }

    public function reasonLabel(): string
    {
        return $this->kind === 'safeguarding' ? (self::SAFEGUARDING_REASONS[$this->reason] ?? ucfirst(str_replace('_', ' ', $this->reason)))
            : (self::DISPUTE_REASONS[$this->reason] ?? self::POPIA_REASONS[$this->reason] ?? ucfirst(str_replace('_', ' ', $this->reason)));
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function otherParty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'other_party_id');
    }

    /** @return HasMany<CaseNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(CaseNote::class, 'case_id')->latest('id');
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class)->withTrashed();
    }
}
