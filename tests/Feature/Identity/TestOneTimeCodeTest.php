<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\CodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestOneTimeCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_test_server_uses_the_fixed_code_and_it_verifies(): void
    {
        config(['app.test_one_time_code' => '123456']);
        $user = User::factory()->mobileUnverified()->create();

        app(SendOneTimeCode::class)->handle($user, OneTimeCode::VERIFY_MOBILE);

        $this->actingAs($user)->post(route('identity.mobile.verify'), ['code' => '123456'])->assertRedirect(route('dashboard'));
        $this->assertNotNull($user->fresh()->mobile_verified_at);
    }

    public function test_production_ignores_the_fixed_code(): void
    {
        config(['app.test_one_time_code' => '123456']);
        $this->app->detectEnvironment(fn () => 'production');

        $this->assertNull(CodeGenerator::fixedTestCode());
        $this->assertMatchesRegularExpression('/^\d{6}$/', CodeGenerator::sixDigits());
    }

    public function test_no_setting_or_a_bad_value_means_random_codes(): void
    {
        config(['app.test_one_time_code' => null]);
        $this->assertNull(CodeGenerator::fixedTestCode());

        config(['app.test_one_time_code' => '12ab']);
        $this->assertNull(CodeGenerator::fixedTestCode());
    }

    public function test_signed_in_pages_share_the_code_for_the_banner(): void
    {
        config(['app.test_one_time_code' => '123456']);

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('testCode', '123456'));
    }
}
