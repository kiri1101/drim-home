<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Laravel answers in French (#223): the product is French-first, and the
 * client shows Laravel's per-field messages as they are, so an English one
 * reaches the user unchanged.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('says a failed sign-in in French', function (): void {
    $this->postJson('/api/v1/auth/login', ['email' => 'nobody@mail.com', 'password' => 'Wrong12345!'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Ces identifiants ne correspondent à aucun compte.');
});

it('says a taken address in French', function (): void {
    User::factory()->create(['email' => 'taken@mail.com']);

    $this->postJson('/api/v1/auth/register', registrationFor('taken@mail.com'))
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Cette adresse e-mail est déjà utilisée.');
});

it('names the field in French in a generic message', function (): void {
    $this->postJson('/api/v1/auth/register', ['email' => 'aicha@mail.com'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.first_name.0', 'Le champ prénom est obligatoire.');
});

it('answers "forgot password" in French, whatever the address', function (): void {
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nobody@mail.com'])
        ->assertOk()
        ->assertJsonPath('message', 'Si un compte existe pour cette adresse, un lien vous a été envoyé.');
});
