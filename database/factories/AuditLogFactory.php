<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

class AuditLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'actor_id' => User::factory(),
            'action' => 'user.suspended',
            'target_type' => null,
            'target_id' => null,
            'metadata' => null,
        ];
    }

    public function forTarget(Model $target): static
    {
        return $this->state(fn (): array => [
            'target_type' => $target::class,
            'target_id' => $target->getKey(),
        ]);
    }
}
