<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Illuminate\Console\Command;

class ResetTwoFactor extends Command
{
    protected $signature = 'two-factor:reset {email : The email address of the admin who lost their phone and codes}';

    protected $description = 'Turn off an account\'s second sign-in step and sign it out everywhere';

    public function handle(TwoFactorService $twoFactor): int
    {
        $user = User::query()->where('email', mb_strtolower(trim($this->argument('email'))))->first();

        if ($user === null) {
            $this->error("No account found for {$this->argument('email')}.");

            return self::FAILURE;
        }

        $twoFactor->reset($user, null);
        $this->info("The second sign-in step of {$user->email} is off, and every session is closed. It must be turned on again at the next sign-in.");

        return self::SUCCESS;
    }
}
