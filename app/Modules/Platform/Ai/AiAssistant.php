<?php

namespace App\Modules\Platform\Ai;

use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\AiDriver;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use RuntimeException;

/**
 * The only way modules use AI. Every call is logged, and the output stays a
 * draft until a person approves (and may edit) it. Nothing AI-written is shown
 * to others or acted on without that approval.
 */
class AiAssistant
{
    public function __construct(private readonly AiDriver $driver) {}

    public function draft(string $purpose, string $systemPrompt, string $input, ?User $user = null, ?Model $subject = null): AiInteraction
    {
        // S21.4 The monthly limit an administrator set under Integrations, for the live AI service only.
        $cap = (int) config('services.anthropic.monthly_cap', 0);
        if ($cap > 0 && config('integrations.ai.driver') === 'anthropic'
            && AiInteraction::where('driver', 'anthropic')->where('created_at', '>=', now()->startOfMonth())->count() >= $cap) {
            throw new RuntimeException('This month’s AI limit has been reached. An administrator can raise it under Integrations.');
        }
        $output = $this->driver->complete($systemPrompt, $input);

        return AiInteraction::create([
            'user_id' => $user?->id,
            'purpose' => $purpose,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'system_prompt' => $systemPrompt,
            'input' => $input,
            'output' => $output,
            'driver' => (string) config('integrations.ai.driver'),
            'model' => $this->driver->model(),
            'status' => AiInteraction::DRAFT,
        ]);
    }

    /** A person approves the draft, optionally with their own edits. */
    public function approve(AiInteraction $interaction, User $reviewer, ?string $editedOutput = null): AiInteraction
    {
        $this->ensureDraft($interaction);

        $interaction->update([
            'status' => AiInteraction::APPROVED,
            'final_output' => $editedOutput ?? $interaction->output,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        app(RecordAuditEvent::class)->handle('ai_interaction.approved', $interaction, [], [
            'purpose' => $interaction->purpose,
            'edited' => $editedOutput !== null,
        ]);

        return $interaction;
    }

    public function discard(AiInteraction $interaction, User $reviewer): AiInteraction
    {
        $this->ensureDraft($interaction);

        $interaction->update([
            'status' => AiInteraction::DISCARDED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        return $interaction;
    }

    private function ensureDraft(AiInteraction $interaction): void
    {
        if ($interaction->status !== AiInteraction::DRAFT) {
            throw new LogicException('Only a draft can be approved or discarded.');
        }
    }
}
