<?php

namespace App\Modules\Platform\Integrations\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * S21.4 One integration's back-office settings. Credentials are encrypted at rest and never sent to the browser.
 *
 * @property int $id
 * @property string $key
 * @property bool $enabled
 * @property array<string, string>|null $credentials
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $last_tested_at
 * @property bool|null $last_test_ok
 * @property string|null $last_test_message
 * @property int|null $updated_by
 */
class IntegrationSetting extends Model
{
    protected $fillable = ['key', 'enabled', 'credentials', 'settings', 'last_tested_at', 'last_test_ok', 'last_test_message', 'updated_by'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'credentials' => 'encrypted:array', 'settings' => 'array', 'last_tested_at' => 'datetime', 'last_test_ok' => 'boolean'];
    }

    public function value(string $field): string
    {
        return (string) ($this->credentials[$field] ?? $this->settings[$field] ?? '');
    }
}
