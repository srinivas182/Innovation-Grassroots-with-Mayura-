<?php

namespace App\Modules\Platform\Console;

use App\Modules\Ecosystem\Models\FundingProgramme;
use App\Modules\Ecosystem\Models\Page;
use App\Modules\Learning\Models\Course;
use App\Modules\Platform\Ai\AiPrompt;
use App\Modules\Platform\Ai\AiPrompts;
use App\Modules\Platform\Legal\Models\LegalTemplate;
use App\Modules\Platform\Messaging\Models\MessageTemplate;
use Illuminate\Console\Command;

/**
 * S10.3 Is the starter content loaded, and what still needs a reviewer before launch? Fails if a
 * starter area is empty; lists drafts that need a lawyer, adviser or Meta approval.
 */
class ContentStatus extends Command
{
    protected $signature = 'content:status';

    protected $description = 'Show the starter content that is loaded and what still needs review before launch';

    /** @return array<string, int> The starter areas and how much each has; also used by Admin → Launch (S18.2). */
    public static function counts(): array
    {
        return [
            'Published courses' => Course::whereNotNull('published_at')->count(),
            'Funding programmes' => FundingProgramme::count(),
            'Legal templates' => LegalTemplate::count(),
            'WhatsApp templates' => MessageTemplate::count(),
            'Published pages (privacy, terms, code of conduct)' => Page::whereNotNull('published_at')->count(),
        ];
    }

    public function handle(): int
    {
        $counts = self::counts();
        $empty = 0;
        foreach ($counts as $label => $count) {
            $this->line(($count > 0 ? '<info>LOADED</info> ' : '<error>EMPTY</error>  ').str_pad((string) $count, 4).$label);
            $empty += $count > 0 ? 0 : 1;
        }

        $this->newLine();
        $this->line('Waiting for review:');
        foreach (LegalTemplate::all() as $template) {
            if (! $template->current()->isReviewed()) {
                $this->line("  - Legal template: {$template->title} (lawyer)");
            }
        }
        foreach (MessageTemplate::where('status', '!=', 'approved')->get() as $template) {
            $this->line("  - WhatsApp template: {$template->name} ({$template->status}, Meta approval)");
        }
        $reviewed = AiPrompt::whereNotNull('reviewed_at')->pluck('key')->all();
        foreach (array_diff(array_keys(AiPrompts::registry()), $reviewed) as $key) {
            $this->line("  - AI instruction: {$key} (staff review)");
        }
        $this->line('  - Angel Investor Academy text (qualified adviser), exchange-control guidance (authorised dealer): see docs/compliance/legal-pack.md');

        return $empty === 0 ? self::SUCCESS : self::FAILURE;
    }
}
