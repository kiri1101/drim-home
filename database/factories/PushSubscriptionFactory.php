<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PushSubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.bin2hex(random_bytes(16)),
            'public_key' => 'BLc4xRzKlKORKWlbdgFaBrrPK3ydWAHo4M0gs0i1oEKgPpWG5tzHrjybQmVMPPo4hLHTiKHqhLLPYvUiwzuXQnI',
            'auth_token' => 'PUgw0hLnJC7VHVrOsLzqPQ',
            'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/126',
            'last_used_at' => null,
        ];
    }
}
