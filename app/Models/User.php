<?php

namespace App\Models;

use App\Modules\Core\Enums\ThemePreference;
use App\Modules\Core\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

/**
 * Only profile identity fields are mass-assignable. Status, password,
 * must_change_password, roles and preferences are always set explicitly by
 * Actions so a request payload can never escalate them.
 */
#[Fillable(['name', 'username', 'email'])]
#[Hidden(['password', 'remember_token', 'avatar_path'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'sessions_revoked_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'preferred_theme' => ThemePreference::class,
            'must_change_password' => 'boolean',
        ];
    }

    /** Usernames are stored trimmed and lower-case. */
    protected function username(): Attribute
    {
        return Attribute::set(fn ($v) => is_string($v) ? Str::lower(trim($v)) : $v);
    }

    /** Emails are stored trimmed and lower-case; blank means "no email". */
    protected function email(): Attribute
    {
        return Attribute::set(function ($v) {
            $v = is_string($v) ? Str::lower(trim($v)) : $v;

            return $v === '' ? null : $v;
        });
    }

    protected static function booted(): void
    {
        // A changed address is unverified until verification is performed. Anything that trusts
        // an email (password recovery, notifications) must check email_verified_at.
        static::updating(function (User $user) {
            if ($user->isDirty('email') && ! $user->isDirty('email_verified_at')) {
                $user->email_verified_at = null;
            }
        });
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(config('tex.super_admin_role'));
    }

    public function initials(): string
    {
        return Str::of($this->name)->trim()->explode(' ')->filter()
            ->map(fn ($p) => Str::upper(Str::substr($p, 0, 1)))->take(2)->implode('') ?: '?';
    }

    public function hasAvatar(): bool
    {
        return filled($this->avatar_path);
    }
}
