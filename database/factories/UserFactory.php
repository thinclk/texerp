<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Core\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Known password for tests (hashed once per run). */
    public const PASSWORD = 'Password-123x';

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName().fake()->unique()->numberBetween(10, 99999),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make(self::PASSWORD),
            'status' => UserStatus::Active,
            'preferred_theme' => 'system',
            'must_change_password' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function withoutEmail(): static
    {
        return $this->state(fn () => ['email' => null, 'email_verified_at' => null]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Inactive]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Suspended]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn () => ['must_change_password' => true]);
    }
}
