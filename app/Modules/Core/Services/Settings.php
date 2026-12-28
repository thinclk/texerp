<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Setting;
use Illuminate\Database\QueryException;

/**
 * Application settings stored in the `settings` table (id, name, value).
 *
 * Only the names declared in DEFINITIONS exist. A name that has no row (or whose table is not
 * migrated yet) falls back to its config/tex.php default, so a fresh install behaves exactly as
 * before until an administrator saves a value. Company details are NOT here: they live in the
 * Organisation module's company record.
 */
class Settings
{
    /**
     * name => label, hint, config default key, integer bounds.
     *
     * @var array<string, array{label: string, hint: string, config: string, min: int, max: int}>
     */
    public const DEFINITIONS = [
        'auth_max_login_attempts' => ['label' => 'Failed sign-ins per account and address', 'hint' => 'Attempts allowed before that account is locked out from that address.', 'config' => 'tex.auth.max_login_attempts', 'min' => 3, 'max' => 50],
        'auth_max_attempts_per_account' => ['label' => 'Failed sign-ins per account (any address)', 'hint' => 'Stops one account being guessed from many places. Keep higher than the figure above.', 'config' => 'tex.auth.max_attempts_per_account', 'min' => 3, 'max' => 200],
        'auth_max_attempts_per_ip' => ['label' => 'Failed sign-ins per address (any account)', 'hint' => 'Stops one place trying many accounts.', 'config' => 'tex.auth.max_attempts_per_ip', 'min' => 5, 'max' => 500],
        'auth_lockout_seconds' => ['label' => 'Lockout window (seconds)', 'hint' => 'How long counting and lockout last.', 'config' => 'tex.auth.lockout_seconds', 'min' => 30, 'max' => 3600],
    ];

    /** @var array<string, ?string>|null */
    private ?array $rows = null;

    public function get(string $name): int
    {
        $definition = self::DEFINITIONS[$name] ?? throw new \InvalidArgumentException("Unknown setting [{$name}].");
        $stored = $this->rows()[$name] ?? null;

        return $stored !== null && $stored !== '' ? (int) $stored : (int) config($definition['config']);
    }

    /** True when an administrator has saved a value (as opposed to the default). */
    public function isCustomised(string $name): bool
    {
        return ($this->rows()[$name] ?? null) !== null;
    }

    public function put(string $name, int $value): void
    {
        abort_unless(isset(self::DEFINITIONS[$name]), 500, "Unknown setting [{$name}].");
        Setting::query()->updateOrCreate(['name' => $name], ['value' => (string) $value]);
        $this->rows = null;
    }

    public function forget(): void
    {
        $this->rows = null;
    }

    /** @return array<string, ?string> */
    private function rows(): array
    {
        if ($this->rows === null) {
            try {
                $this->rows = Setting::query()->pluck('value', 'name')->all();
            } catch (QueryException) {
                $this->rows = []; // table not migrated yet
            }
        }

        return $this->rows;
    }
}
