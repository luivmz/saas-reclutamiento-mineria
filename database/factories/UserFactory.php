<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\User;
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
            'organization_id' => null,
            'role' => UserRole::Candidate,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    public function candidate(): static
    {
        return $this->state(fn () => ['role' => UserRole::Candidate, 'organization_id' => null]);
    }

    public function administrator(Organization $organization): static
    {
        return $this->staff(UserRole::Administrator, $organization);
    }

    public function requester(Organization $organization): static
    {
        return $this->staff(UserRole::Requester, $organization);
    }

    public function hr(Organization $organization): static
    {
        return $this->staff(UserRole::HumanResources, $organization);
    }

    public function approver(Organization $organization): static
    {
        return $this->staff(UserRole::Approver, $organization);
    }

    public function evaluator(Organization $organization): static
    {
        return $this->staff(UserRole::Evaluator, $organization);
    }

    private function staff(UserRole $role, Organization $organization): static
    {
        return $this->state(fn () => ['role' => $role, 'organization_id' => $organization->id]);
    }

    /**
     * Fase 2A: the account was deactivated by an administrator.
     */
    public function deactivated(): static
    {
        return $this->state(fn () => ['deactivated_at' => now()]);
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

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
