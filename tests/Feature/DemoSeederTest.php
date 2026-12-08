<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_people_can_be_seeded_twice_and_never_on_production(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->assertSame(count(DemoSeeder::PEOPLE), User::count());
        $this->assertSame(1, Venture::count());
        $this->assertTrue(User::where('email', 'investor@demo.grassroots.test')->firstOrFail()->hasRole('investor'));

        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(HttpException::class);
        app(DemoSeeder::class)->run();
    }
}
