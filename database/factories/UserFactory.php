<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Support\DataConsent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'mobile' => '+2782'.fake()->unique()->numerify('#######'),
            'mobile_verified_at' => now(),
            'date_of_birth' => now()->subYears(25)->toDateString(),
            'status' => 'active',
            'preferred_channel' => 'whatsapp',
            'terms_accepted_at' => now(),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** A person whose mobile number is not yet verified. */
    public function mobileUnverified(): static
    {
        return $this->state(fn (array $attributes) => ['mobile_verified_at' => null]);
    }

    /** An under-18 waiting for guardian consent. */
    public function minor(): static
    {
        return $this->state(fn (array $attributes) => [
            'date_of_birth' => now()->subYears(15)->toDateString(),
            'status' => 'pending_guardian',
        ]);
    }

    /** S24 Factory people have given POPIA permission, like anyone who finished sign-up. */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            Consent::firstOrCreate(['user_id' => $user->id, 'purpose' => DataConsent::PURPOSE],
                ['version' => DataConsent::VERSION, 'granted_at' => now()]);
        });
    }

    /** A person who has not given POPIA permission yet (asked on their next visit). */
    public function withoutDataConsent(): static
    {
        return $this->afterCreating(fn (User $user) => Consent::where('user_id', $user->id)->where('purpose', DataConsent::PURPOSE)->delete());
    }
}
