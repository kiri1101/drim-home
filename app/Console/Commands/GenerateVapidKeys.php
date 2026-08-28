<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
use Throwable;

/**
 * Mint a VAPID keypair for this environment.
 *
 * Prints rather than writes. `.env` is not tracked and differs per environment,
 * and a command that edits it silently is a command that overwrites a working
 * key on a second run — which would disconnect every existing subscriber with
 * no error and no way to tell what happened.
 */
#[Signature('webpush:vapid')]
#[Description('Generate a VAPID keypair for Web Push and print the env lines to add.')]
class GenerateVapidKeys extends Command
{
    public function handle(): int
    {
        if (config('webpush.vapid.public_key') !== '') {
            $this->warn('VAPID keys are already configured for this environment.');
            $this->line('');
            $this->line('Replacing them invalidates <options=bold>every existing subscription</> —');
            $this->line('browsers keep their old endpoints, the push service rejects the new');
            $this->line('signature, and users stop receiving notifications with nothing to');
            $this->line('indicate why. Only continue if that is what you intend.');
            $this->line('');

            if (! $this->confirm('Generate a new pair anyway?', false)) {
                return self::SUCCESS;
            }
        }

        try {
            $keys = VAPID::createVapidKeys();
        } catch (Throwable $e) {
            $this->error('Could not generate a keypair: '.$e->getMessage());
            $this->line('This needs ext-openssl. Check `php -m | grep openssl`.');

            return self::FAILURE;
        }

        $this->info('Add these to your .env:');
        $this->newLine();
        $this->line('VAPID_SUBJECT="mailto:support@drymhome.cm"');
        $this->line('VAPID_PUBLIC_KEY="'.$keys['publicKey'].'"');
        $this->line('VAPID_PRIVATE_KEY="'.$keys['privateKey'].'"');
        $this->newLine();
        $this->comment('The public key also goes to the frontend — it is what the browser');
        $this->comment('subscribes against. The private key never leaves the server.');

        return self::SUCCESS;
    }
}
