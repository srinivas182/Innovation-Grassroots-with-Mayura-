<?php

namespace Database\Seeders;

use App\Modules\Learning\Enums\CourseLevel;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Enums\LessonType;
use App\Modules\Learning\Models\Course;
use Illuminate\Database\Seeder;

/**
 * South African starter tracks. Lesson text is a working draft: the client supplies
 * or approves the final content (see docs/specs/S01-first-screens.md, S1-B2).
 */
class FoundationTrackSeeder extends Seeder
{
    private const DRAFT_NOTE = "\n\n> Draft lesson. Final content to be supplied or approved by the Grassroots Enterprise team.";

    public function run(): void
    {
        $foundation = Course::updateOrCreate(['slug' => 'foundation-building-a-business-in-south-africa'], [
            'title' => 'Foundation: Building a business in South Africa',
            'summary' => 'Six short lessons on starting, registering, funding and pitching a business in South Africa. Required before you apply to a mentor.',
            'track' => CourseTrack::Foundation,
            'level' => CourseLevel::Beginner,
            'language' => 'English',
            'position' => 1,
            'published_at' => now(),
        ]);

        $lessons = [
            ['Starting a business in South Africa', 'What problem are you solving, for whom, and why now? Learn to describe your idea in one sentence and test it with ten real customers before you spend money.'],
            ['Customers and pricing', 'Find out who pays, how much they pay today for alternatives, and set a price that covers your costs. Practise a simple cost-plus and value-based price.'],
            ['Registering with CIPC and SARS', 'Companies are registered with the Companies and Intellectual Property Commission (CIPC). Once registered, your business needs a SARS tax number. Learn the steps, costs and documents you need.'],
            ['CSD and B-BBEE basics', 'To sell to government you register on the Central Supplier Database (CSD). Learn what B-BBEE levels mean, and how an exempted micro-enterprise affidavit works for small businesses.'],
            ['Grants and funding', 'Compare grants, loans and investment. Learn where youth and small-business funding comes from in South Africa and what funders look for before they say yes.'],
            ['Pitching', 'Structure a three-minute pitch: problem, solution, customers, traction, team and the ask. Practise answering the five questions investors ask most.'],
        ];

        $position = 1;
        foreach ($lessons as [$title, $body]) {
            $foundation->lessons()->updateOrCreate(['title' => $title], [
                'position' => $position++,
                'type' => LessonType::Text,
                'body' => $body.self::DRAFT_NOTE,
                'minutes' => 10,
            ]);
        }

        $quiz = $foundation->lessons()->updateOrCreate(['title' => 'Foundation check'], [
            'position' => $position,
            'type' => LessonType::Quiz,
            'body' => 'Answer five questions. You need 70% to pass and earn your Foundation certificate.',
            'minutes' => 5,
        ]);

        $questions = [
            ['Where do you register a company in South Africa?', ['SARS', 'CIPC', 'CSD', 'NYDA'], 1, 'The Companies and Intellectual Property Commission (CIPC) registers companies.'],
            ['What must a supplier do before selling to government?', ['Register on the Central Supplier Database (CSD)', 'Open a bank account in Pretoria', 'Get a liquor licence', 'Nothing'], 0, 'Government buyers use the Central Supplier Database (CSD) to find and pay suppliers.'],
            ['What should you do before spending money on your idea?', ['Build the full product', 'Test it with real customers', 'Print business cards', 'Rent an office'], 1, 'Talking to real customers first shows whether people will pay.'],
            ['A good price should at least…', ['Be the lowest in the market', 'Cover your costs', 'Match what friends say', 'Change every week'], 1, 'If the price does not cover your costs, every sale loses money.'],
            ['What comes last in a short pitch?', ['The problem', 'The team', 'The ask', 'Your hobbies'], 2, 'End with a clear ask: what you need and what it will achieve.'],
        ];

        foreach ($questions as $i => [$prompt, $options, $correct, $explanation]) {
            $quiz->questions()->updateOrCreate(['prompt' => $prompt], [
                'position' => $i + 1, 'options' => $options, 'correct_option' => $correct, 'explanation' => $explanation,
            ]);
        }

        $foundation->update(['minutes' => (int) $foundation->lessons()->sum('minutes')]);

        $bookkeeping = Course::updateOrCreate(['slug' => 'bookkeeping-basics'], [
            'title' => 'Bookkeeping basics',
            'summary' => 'Keep simple records of money in and money out, and understand your cash flow.',
            'track' => CourseTrack::Elective,
            'level' => CourseLevel::Beginner,
            'language' => 'English',
            'position' => 10,
            'published_at' => now(),
        ]);

        foreach ([
            ['Money in, money out', 'Record every sale and every expense the same day. A notebook or a free spreadsheet is enough to start.'],
            ['Understanding cash flow', 'Profit is not the same as cash. Learn to see a month ahead so you can pay suppliers and yourself on time.'],
        ] as $i => [$title, $body]) {
            $bookkeeping->lessons()->updateOrCreate(['title' => $title], [
                'position' => $i + 1, 'type' => LessonType::Text, 'body' => $body.self::DRAFT_NOTE, 'minutes' => 8,
            ]);
        }

        $bookkeeping->update(['minutes' => (int) $bookkeeping->lessons()->sum('minutes')]);
    }
}
