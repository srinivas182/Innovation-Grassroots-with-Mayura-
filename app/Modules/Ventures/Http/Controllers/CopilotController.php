<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\Forecast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * FO-05 AI copilot. Drafts pitch sections, a one-page business plan and a simple forecast.
 * Every draft waits in a list: the founder edits, then accepts or discards it.
 */
class CopilotController extends Controller
{
    public const BASE_PROMPT = 'You help young South African founders write about their business. Use plain English, short sentences and a warm, honest tone. '
        .'Use only the facts given. Where something important is missing, write [add: what is needed] instead of inventing it. Never invent numbers, customers, awards or people.';

    public const PROMPTS = [
        'section' => 'Write the "%s" section of a pitch for investors, 80 to 200 words.',
        'plan' => 'Write a one-page business plan with these headings: The problem; Our solution; Customers; How we make money; Competition; Team; Milestones for the next 12 months; What we need.',
        'forecast' => 'Explain this 12-month forecast to an investor in under 200 words: the main assumptions, when the business breaks even (if it does), and the biggest risk to the numbers. Do not change or add numbers.',
    ];

    public function index(Venture $venture): Response
    {
        Gate::authorize('update', $venture);

        return Inertia::render('ventures/copilot', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name],
            'sections' => collect(Pitch::SECTIONS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values(),
            'drafts' => AiInteraction::where('subject_type', $venture->getMorphClass())->where('subject_id', $venture->id)->where('purpose', 'like', 'copilot.%')
                ->latest('id')->limit(20)->get()->map(fn (AiInteraction $i): array => [
                    'id' => $i->id, 'kind' => $this->kindLabel($i->purpose), 'purpose' => $i->purpose, 'status' => $i->status,
                    'text' => $i->final_output ?? $i->output, 'numbers' => $i->purpose === 'copilot.forecast' ? Str::after($i->input, "NUMBERS\n") : null,
                    'at' => $i->created_at?->diffForHumans(),
                ]),
        ]);
    }

    public function draft(Request $request, Venture $venture, AiAssistant $ai): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $data = $request->validate([
            'kind' => ['required', Rule::in([...array_map(fn (string $k): string => 'section.'.$k, array_keys(Pitch::SECTIONS)), 'plan', 'forecast'])],
            'notes' => ['nullable', 'string', 'max:3000'],
            'price' => ['required_if:kind,forecast', 'nullable', 'numeric', 'min:0', 'max:10000000'],
            'customers' => ['required_if:kind,forecast', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'growth' => ['required_if:kind,forecast', 'nullable', 'numeric', 'min:-50', 'max:200'],
            'fixed_costs' => ['required_if:kind,forecast', 'nullable', 'numeric', 'min:0', 'max:100000000'],
            'cost_per_customer' => ['required_if:kind,forecast', 'nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $kind = (string) $data['kind'];

        $instruction = str_starts_with($kind, 'section.')
            ? sprintf(self::PROMPTS['section'], Pitch::SECTIONS[Str::after($kind, 'section.')] ?? 'pitch')
            : (self::PROMPTS[$kind] ?? self::PROMPTS['plan']);
        $input = $this->context($venture)."\n\nFOUNDER NOTES\n".($data['notes'] ?? '(none)');
        if ($kind === 'forecast') {
            $rows = Forecast::calculate([
                'price' => (float) $data['price'], 'customers' => (int) $data['customers'], 'growth' => (float) $data['growth'],
                'fixed_costs' => (float) $data['fixed_costs'], 'cost_per_customer' => (float) $data['cost_per_customer'],
            ]);
            $input .= "\n\nASSUMPTIONS\nPrice R{$data['price']} a month per customer; {$data['customers']} customers in month 1; {$data['growth']}% growth a month; "
                ."fixed costs R{$data['fixed_costs']} a month; R{$data['cost_per_customer']} cost per customer.\n\nNUMBERS\n".Forecast::asText($rows);
        }

        try {
            $ai->draft('copilot.'.$kind, AiPrompts::get('copilot').' '.$instruction, Str::limit($input, 20000), $user, $venture);
        } catch (RuntimeException $e) {
            return back()->withErrors(['kind' => $e->getMessage()]);
        }

        return back()->with('status', 'draft-ready');
    }

    public function decide(Request $request, Venture $venture, AiInteraction $interaction, AiAssistant $ai): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless($interaction->subject_type === $venture->getMorphClass() && $interaction->subject_id === $venture->id && str_starts_with($interaction->purpose, 'copilot.'), 404);
        abort_unless($interaction->status === AiInteraction::DRAFT, 422);
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'discard'])], 'text' => ['required_if:decision,accept', 'nullable', 'string', 'max:6000']]);
        /** @var User $user */
        $user = $request->user();

        if ($data['decision'] === 'discard') {
            $ai->discard($interaction, $user);

            return back();
        }
        $approved = $ai->approve($interaction, $user, $data['text'] !== $interaction->output ? $data['text'] : null);
        if (str_starts_with($interaction->purpose, 'copilot.section.')) {
            $key = Str::after($interaction->purpose, 'copilot.section.');
            Pitch::firstOrCreate(['venture_id' => $venture->id])->update([$key => Str::limit((string) $approved->final_output, 4000, '')]);

            return back()->with('status', 'section-updated');
        }

        return back()->with('status', 'draft-accepted');
    }

    private function context(Venture $venture): string
    {
        $pitch = Pitch::firstOrCreate(['venture_id' => $venture->id]);
        $lines = ['VENTURE', 'Name: '.$venture->name, 'Tagline: '.($venture->tagline ?? ''), 'Stage: '.$venture->stage->value, 'Sector: '.($venture->sector ?? ''),
            'Province: '.($venture->province ?? ''), 'Description: '.($venture->description ?? '')];
        foreach (Pitch::SECTIONS as $key => $label) {
            if (filled($pitch->{$key})) {
                $lines[] = "\n".strtoupper($label)."\n".$pitch->{$key};
            }
        }

        return implode("\n", $lines);
    }

    private function kindLabel(string $purpose): string
    {
        return match (true) {
            str_starts_with($purpose, 'copilot.section.') => 'Pitch: '.(Pitch::SECTIONS[Str::after($purpose, 'copilot.section.')] ?? 'section'),
            $purpose === 'copilot.plan' => 'One-page business plan',
            default => '12-month forecast',
        };
    }
}
