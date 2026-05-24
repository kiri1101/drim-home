<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<AdminAuditLog>
 */
class AdminAuditLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'admin_id' => User::factory(),
            'action' => 'user.suspended',
            'target_type' => null,
            'target_id' => null,
            'metadata' => null,
        ];
    }

    /**
     * Attach a polymorphic target to the logged action.
     */
    public function forTarget(Model $target): static
    {
        return $this->state(fn (): array => [
            'target_type' => $target::class,
            'target_id' => $target->getKey(),
        ]);
    }
}
