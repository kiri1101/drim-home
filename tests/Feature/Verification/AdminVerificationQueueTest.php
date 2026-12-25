<?php

declare(strict_types=1);

use App\Models\IdentityVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->withRole('admin')->create();
});

it('puts the longest wait first and keeps pages stable when requests share a second', function (): void {
    $morning = now()->startOfDay()->addHours(8);
    $second = IdentityVerification::factory()->pending()->create(['created_at' => $morning]);
    $third = IdentityVerification::factory()->pending()->create(['created_at' => $morning]);
    $last = IdentityVerification::factory()->pending()->create(['created_at' => $morning->copy()->addHour()]);
    $first = IdentityVerification::factory()->pending()->create(['created_at' => $morning->copy()->subDay()]);
    IdentityVerification::query()->whereKey($second->id)->update(['attempt_number' => 2]);

    $page = fn (int $number): array => $this->actingAs($this->admin)
        ->getJson("/api/v1/admin/verifications?per_page=2&page={$number}")
        ->assertOk()
        ->json('data.*.id');

    expect($page(1))->toBe([$first->uuid, $second->uuid])
        ->and($page(2))->toBe([$third->uuid, $last->uuid]);
});

it('gives an admin one waiting request with the agent details to compare', function (): void {
    $agent = User::factory()->withRole('agent')->create(['first_name' => 'Jean', 'last_name' => 'Mbarga']);
    $agent->profile->update(['agency_name' => 'Agence Mbarga']);
    IdentityVerification::factory()->pending()->create();
    $verification = IdentityVerification::factory()->pending()->create(['user_id' => $agent->id]);

    $data = $this->actingAs($this->admin)
        ->getJson("/api/v1/admin/verifications/{$verification->uuid}")
        ->assertOk()
        ->assertJsonPath('data.id', $verification->uuid)
        ->assertJsonPath('data.status.value', 'pending')
        ->assertJsonPath('data.user.last_name', 'Mbarga')
        ->assertJsonPath('data.user.roles', ['agent'])
        ->assertJsonPath('data.agent_details.agency_name', 'Agence Mbarga')
        ->json('data');

    expect($data)->not->toHaveKeys(['document_number_hash'])
        ->not->toHaveKeys(['document_path'])
        ->not->toHaveKeys(['document_back_path'])
        ->not->toHaveKeys(['selfie_path']);
});

it('still gives a request that was already decided, with who decided and why', function (): void {
    $verification = IdentityVerification::factory()->rejected()->create(['reviewed_by' => $this->admin->id]);

    $this->actingAs($this->admin)
        ->getJson("/api/v1/admin/verifications/{$verification->uuid}")
        ->assertOk()
        ->assertJsonPath('data.status.value', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'Document is not legible.')
        ->assertJsonPath('data.reviewer.id', $this->admin->uuid);
});

it('refuses one request to everyone but an admin, its owner included', function (): void {
    $agent = User::factory()->withRole('agent')->create();
    $verification = IdentityVerification::factory()->pending()->create(['user_id' => $agent->id]);
    $url = "/api/v1/admin/verifications/{$verification->uuid}";

    $this->getJson($url)->assertUnauthorized();
    $this->actingAs($agent)->getJson($url)->assertForbidden();
    $this->actingAs($this->admin)->getJson($url)->assertOk();
});
