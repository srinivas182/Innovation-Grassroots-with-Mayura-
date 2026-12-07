<?php

namespace App\Modules\Ventures\Actions;

use App\Models\User;
use App\Modules\Ventures\Enums\PersonRole;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates a draft venture with its founder and default data-room folders. */
class CreateVenture
{
    /** @param  array<string, mixed>  $details */
    public function handle(User $founder, array $details): Venture
    {
        return DB::transaction(function () use ($founder, $details): Venture {
            $venture = Venture::create($details + [
                'slug' => $this->uniqueSlug((string) $details['name']),
                'created_by' => $founder->id,
                'status' => VentureStatus::Draft,
            ]);

            $venture->people()->create([
                'user_id' => $founder->id,
                'name' => $founder->name,
                'role' => PersonRole::Director,
                'is_founder' => true,
            ]);

            foreach (Venture::DEFAULT_FOLDERS as $i => $name) {
                $venture->folders()->create(['name' => $name, 'position' => $i + 1, 'is_default' => true]);
            }

            return $venture;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'venture';
        $slug = $base;
        $i = 2;
        while (Venture::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
