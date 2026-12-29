<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaUnlock;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S57 Issues reported on 29 Dec 2026. */
class IssuesDec29Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FoundationTrackSeeder::class]);
    }

    public function test_a_failed_quiz_shows_its_result_without_a_saved_toast_and_a_finished_course_offers_the_way_back(): void
    {
        $learner = User::factory()->create(['active_role' => 'student']);
        $learner->assignRole('student');
        $course = Course::where('track', 'foundation')->firstOrFail();
        $quiz = $course->lessons->last();
        $wrong = $quiz->questions->mapWithKeys(fn ($q) => [$q->id => ($q->correct_option + 1) % 4])->all();

        $this->actingAs($learner)->withHeader('X-Inertia', 'true')->post(route('learning.lessons.complete', [$course, $quiz]), ['answers' => $wrong])
            ->assertSessionMissing('status')->assertSessionHas('quizResult');
        $this->flushHeaders();

        foreach ($course->lessons as $lesson) {
            /** @var Lesson $lesson */
            $answers = $lesson->type->value === 'quiz' ? $lesson->questions->mapWithKeys(fn ($q) => [$q->id => $q->correct_option])->all() : [];
            $this->actingAs($learner)->post(route('learning.lessons.complete', [$course, $lesson]), $lesson->type->value === 'quiz' ? ['answers' => $answers] : []);
        }
        $this->actingAs($learner)->get(route('learning.lessons.show', [$course, $quiz]))->assertInertia(fn (Assert $p) => $p->where('courseComplete', true)->whereNot('earnedCode', null));
    }

    public function test_a_date_of_birth_in_the_future_is_refused(): void
    {
        $this->post('/register', ['name' => 'Amish', 'email' => 'amish@example.org', 'date_of_birth' => now()->addMonth()->toDateString()])
            ->assertSessionHasErrors('date_of_birth');
    }

    public function test_a_buyer_can_offer_less_than_the_asking_price_and_accepting_opens_the_agreement_for_both(): void
    {
        $seller = User::factory()->create(['name' => 'Anil']);
        $buyer = User::factory()->create(['name' => 'Surbhi', 'verified_at' => now()]);
        $idea = Idea::create(['owner_id' => $seller->id, 'slug' => 'agri', 'title' => 'Agriculture idea', 'teaser' => str_repeat('Farming tips. ', 4), 'body' => str_repeat('How. ', 50),
            'sector' => 'agriculture', 'deal' => 'sale', 'asking_price' => 1000, 'status' => 'listed', 'registered_at' => now()]);
        IdeaUnlock::create(['idea_id' => $idea->id, 'buyer_id' => $buyer->id, 'signed_at' => now()]);

        $this->actingAs($buyer)->post(route('ventures.idea-bank.offer', $idea), ['deal' => 'sale', 'amount' => 700, 'commission_seen' => true])
            ->assertSessionHas('status', 'Offer sent. Anil was told.');
        $offer = IdeaOffer::firstOrFail();
        $this->assertSame(700, $offer->amount);
        $this->actingAs($buyer)->get('/idea-offers/'.$offer->id)->assertInertia(fn (Assert $p) => $p->where('offer.commission', 70));

        $response = $this->actingAs($seller)->post(route('ventures.idea-offers.respond', $offer), ['action' => 'accept']);
        $offer->refresh();
        $response->assertRedirect('/documents/legal/'.$offer->legal_document_id)->assertSessionHas('status', 'Offer accepted. Sign the agreement with a one-time code.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $buyer->id, 'action_url' => '/documents/legal/'.$offer->legal_document_id, 'action_label' => 'Sign the agreement']);
    }

    public function test_a_team_with_a_mentor_sees_your_mentor_instead_of_apply(): void
    {
        $lead = User::factory()->create(['active_role' => 'student']);
        $lead->assignRole('student');
        $mentorUser = User::factory()->create(['name' => 'Mohit Yadav']);
        $mentorUser->assignRole('mentor');
        $team = Team::create(['name' => "Anil's idea", 'slug' => 'anil', 'created_by' => $lead->id, 'invite_code' => 'ANIL01']);
        $team->members()->attach($lead->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentorUser->id, 'started_at' => now(), 'status' => 'active']);

        // The page hides Apply for every mentor and marks this one "Your mentor"; the server already refuses a second mentor.
        $this->actingAs($lead)->get('/mentors?team=anil')->assertInertia(fn (Assert $p) => $p->where('team.mentorUserId', $mentorUser->id)->where('team.appliedTo', []));
    }

    public function test_a_provider_quote_reaches_the_person_who_asked_and_is_in_their_menu(): void
    {
        $provider = User::factory()->create();
        $mentor = User::factory()->create(['name' => 'Mohit', 'active_role' => 'mentor']);
        $mentor->assignRole('mentor');
        $profile = ProviderProfile::create(['user_id' => $provider->id, 'business_name' => 'Naledi Legal', 'slug' => 'naledi', 'summary' => 'Company registration.',
            'services' => ['company_registration'], 'specialisms' => ['cipc'], 'price_guide' => 'From R1 500', 'verified_at' => now()]);
        $quote = QuoteRequest::create(['provider_profile_id' => $profile->id, 'user_id' => $mentor->id, 'need' => 'Register my company please.']);

        $this->actingAs($provider)->post(route('ecosystem.quotes.quote', $quote), ['amount' => 5000, 'quote_note' => 'All things including VAT.'])
            ->assertSessionHas('status', 'Quote sent to Mohit. They can accept it under My quotes.');
        $this->assertSame('quoted', $quote->fresh()?->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $mentor->id, 'action_url' => '/quotes']);
        $this->actingAs($mentor)->get('/quotes')->assertInertia(fn (Assert $p) => $p->has('quotes', 1)->where('nav.hasQuotes', true));
    }
}
