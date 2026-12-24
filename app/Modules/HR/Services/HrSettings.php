<?php

namespace App\Modules\HR\Services;

use App\Modules\Core\Models\Setting;
use Illuminate\Database\QueryException;

/** HR settings stored in the shared `settings` table; config/tex.php `hr.*` supplies the defaults. */
class HrSettings
{
    public const CONFIRMATION_MONTHS = 'hr_confirmation_period_months';

    public const REMINDER_DAYS = 'hr_confirmation_reminder_days';

    /** name => [label, hint, config key, min, max] */
    public const DEFINITIONS = [
        self::CONFIRMATION_MONTHS => ['label' => 'Default confirmation period (calendar months)', 'hint' => 'Expected confirmation date = joining date + this many calendar months. Default 6.', 'config' => 'tex.hr.confirmation_period_months', 'min' => 1, 'max' => 60],
        self::REMINDER_DAYS => ['label' => 'Confirmation reminder period (days)', 'hint' => 'Temporary employees whose confirmation falls due within this many days are listed as "approaching confirmation".', 'config' => 'tex.hr.confirmation_reminder_days', 'min' => 1, 'max' => 365],
    ];

    /** @var array<string, ?string>|null */
    private ?array $rows = null;

    public function get(string $name): int
    {
        $definition = self::DEFINITIONS[$name] ?? throw new \InvalidArgumentException("Unknown HR setting [{$name}].");
        $stored = $this->rows()[$name] ?? null;

        return $stored !== null && $stored !== '' ? (int) $stored : (int) config($definition['config']);
    }

    public function confirmationMonths(): int
    {
        return $this->get(self::CONFIRMATION_MONTHS);
    }

    public function reminderDays(): int
    {
        return $this->get(self::REMINDER_DAYS);
    }

    public function put(string $name, int $value): void
    {
        abort_unless(isset(self::DEFINITIONS[$name]), 500, "Unknown HR setting [{$name}].");
        Setting::query()->updateOrCreate(['name' => $name], ['value' => (string) $value]);
        $this->rows = null;
    }

    public function forget(): void
    {
        $this->rows = null;
    }

    private function rows(): array
    {
        if ($this->rows === null) {
            try {
                $this->rows = Setting::query()->where('name', 'like', 'hr\\_%')->pluck('value', 'name')->all();
            } catch (QueryException) {
                $this->rows = [];
            }
        }

        return $this->rows;
    }
}
