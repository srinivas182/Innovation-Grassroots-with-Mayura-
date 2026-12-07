<?php

namespace App\Modules\Platform\Integrations\Drivers;

use App\Modules\Platform\Integrations\Contracts\AiDriver;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Claude through the Anthropic Messages API. Choose it with INTEGRATION_AI_DRIVER=anthropic
 * and set ANTHROPIC_API_KEY. Always used through AiAssistant, so output stays a draft.
 */
class AnthropicAiDriver implements AiDriver
{
    public function complete(string $system, string $input): string
    {
        $key = (string) config('services.anthropic.key');
        if ($key === '') {
            throw new RuntimeException('ANTHROPIC_API_KEY is not set.');
        }

        $response = Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
            ->acceptJson()->timeout((int) config('services.anthropic.timeout', 60))->retry(2, 500, throw: false)
            ->post(rtrim((string) config('services.anthropic.url', 'https://api.anthropic.com'), '/').'/v1/messages', [
                'model' => $this->model(),
                'max_tokens' => (int) config('services.anthropic.max_tokens', 1500),
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $input]],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('The AI service did not answer ('.$response->status().'). Please try again.');
        }

        $text = collect((array) $response->json('content', []))
            ->filter(fn ($block): bool => is_array($block) && ($block['type'] ?? null) === 'text')
            ->map(fn ($block): string => is_array($block) ? (string) ($block['text'] ?? '') : '')
            ->implode("\n");

        return trim($text);
    }

    public function model(): string
    {
        return (string) config('services.anthropic.model', 'claude-sonnet-5-5');
    }
}
