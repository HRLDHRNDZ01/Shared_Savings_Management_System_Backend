<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorageAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_seeds_default_storage_accounts(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/storage-accounts')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonFragment(['name' => 'BDO', 'is_bank' => true])
            ->assertJsonFragment(['name' => 'BPI', 'is_bank' => true])
            ->assertJsonFragment(['name' => 'Metrobank', 'is_bank' => true])
            ->assertJsonFragment(['name' => 'Landbank', 'is_bank' => true])
            ->assertJsonFragment(['name' => 'UnionBank', 'is_bank' => true])
            ->assertJsonFragment(['name' => 'PNB', 'is_bank' => true]);
    }

    public function test_user_can_create_storage_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/storage-accounts', ['name' => 'GCash'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'GCash')
            ->assertJsonPath('data.is_bank', false);

        $this->assertDatabaseHas('tbl_storage_accounts', [
            'user_id' => $user->user_id,
            'name' => 'GCash',
        ]);
    }

    public function test_shared_space_requires_storage_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/spaces', [
                'name' => 'Family Fund',
                'type' => 'shared',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['storage_account_id'])
            ->assertJsonPath('errors.storage_account_id.0', 'Select where this shared space is stored.');
    }

    public function test_user_cannot_use_another_users_storage_account(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = $other->storageAccounts()->create(['name' => 'GCash']);

        $this->actingAs($owner)
            ->postJson('/api/spaces', [
                'name' => 'Family Fund',
                'type' => 'shared',
                'storage_account_id' => $account->storage_account_id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['storage_account_id']);
    }
}
