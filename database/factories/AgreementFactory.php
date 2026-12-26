<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AgreementAction;
use App\Enums\AgreementDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AgreementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'document' => AgreementDocument::TERMS,
            'version' => AgreementDocument::TERMS->version(),
            'action' => AgreementAction::GIVEN,
        ];
    }
}
