<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use Database\Seeders\AngelAcademySeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AngelAcademyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_academy_is_open_to_everyone_and_its_certificate_shows_on_investor_profiles(): void
    {
        $this->seed(RolesSeeder::class);
        $this->seed(AngelAcademySeeder::class);
        $course = Course::where('slug', 'angel-investor-academy')->firstOrFail();
        $this->assertSame('investor', $course->track->value);
        $this->assertSame(7, $course->lessons()->count());
        $this->assertSame(6, $course->lessons()->where('type', 'quiz')->firstOrFail()->questions()->count());
        // Running the seeder again does not duplicate lessons.
        $this->seed(AngelAcademySeeder::class);
        $this->assertSame(7, $course->lessons()->count());

        $student = User::factory()->create(['mobile_verified_at' => now()]);
        $student->assignRole('student');
        $this->actingAs($student)->get('/learn/courses/angel-investor-academy')->assertOk();

        $investor = User::factory()->create(['name' => 'Thandi Mokoena', 'verified_at' => now(), 'mobile_verified_at' => now()]);
        $investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $investor->id, 'plan' => 'member', 'onboarded_at' => now(), 'portfolio_public' => true]);
        $this->actingAs($investor)->get('/investor')->assertInertia(fn ($p) => $p->where('academy.certificate', null)->where('academy.courseUrl', '/learn/courses/angel-investor-academy'));

        $certificate = app(IssueCertificate::class)->handle($investor, $course);
        $this->actingAs($investor)->get('/investor')->assertInertia(fn ($p) => $p->where('academy.certificate.code', $certificate->code));
        $this->actingAs($investor)->get('/investor/portfolio')->assertInertia(fn ($p) => $p->where('academy.certificate.code', $certificate->code));
        auth()->logout();
        $this->get('/investors/'.$investor->id)->assertInertia(fn ($p) => $p->where('certificate.code', $certificate->code)
            ->where('certificate.url', route('learning.certificates.verify', $certificate->code)));
        $this->get(route('learning.certificates.verify', $certificate->code))->assertOk()->assertSee('Angel Investor Academy');
    }
}
