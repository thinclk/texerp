<?php

namespace App\Modules\Core\Enums;

/**
 * Controlled account statuses. Only Active accounts may authenticate.
 */
enum UserStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Suspended => 'Suspended',
        };
    }

    public function canAuthenticate(): bool
    {
        return $this === self::Active;
    }

    /** Status badge variant understood by <x-ui.badge>. */
    public function variant(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Inactive => 'neutral',
            self::Suspended => 'danger',
        };
    }

    /** Policy ability used to move an account INTO this status. */
    public function ability(): string
    {
        return match ($this) {
            self::Active => 'activate',
            self::Inactive => 'deactivate',
            self::Suspended => 'suspend',
        };
    }

    /** Permission needed to move an account INTO this status. */
    public function permission(): string
    {
        return match ($this) {
            self::Active => 'core.users.activate',
            self::Inactive => 'core.users.deactivate',
            self::Suspended => 'core.users.suspend',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
