<?php

namespace Tests\Feature\Api;

use App\Enums\InvitationStatus;
use App\Enums\SpaceMemberRole;
use App\Enums\SpaceType;
use App\Enums\TransactionType;
use App\Models\Space;
use App\Models\SpaceInvitation;
use App\Models\SpaceMember;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpaceAndDepositTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_personal_space(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/api/spaces', [
                'name' => 'Emergency Fund',
                'type' => 'personal',
                'target_amount' => 10000,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Emergency Fund')
            ->assertJsonPath('data.type', 'personal')
            ->assertJsonPath('data.balance', '0.00');

        $spaceId = $response->json('data.space_id');

        $this->assertDatabaseHas('tbl_spaces', [
            'space_id' => $spaceId,
            'user_id' => $user->user_id,
            'name' => 'Emergency Fund',
            'type' => 'personal',
        ]);

        $this->assertDatabaseHas('tbl_space_members', [
            'space_id' => $spaceId,
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);
    }

    public function test_user_can_create_shared_space(): void
    {
        $user = User::factory()->create();
        $account = $user->storageAccounts()->create(['name' => 'GCash']);

        $this->actingAs($user)
            ->postJson('/api/spaces', [
                'name' => 'Family Fund',
                'type' => 'shared',
                'storage_account_id' => $account->storage_account_id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'shared')
            ->assertJsonPath('data.storage_account_id', $account->storage_account_id)
            ->assertJsonPath('data.storage_account.name', 'GCash');
    }

    public function test_user_can_add_deposit(): void
    {
        $user = User::factory()->create();
        $space = Space::query()->create([
            'user_id' => $user->user_id,
            'name' => 'Vacation',
            'type' => 'personal',
            'balance' => 0,
            'status' => 'active',
        ]);

        SpaceMember::query()->create([
            'space_id' => $space->space_id,
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);

        $this->actingAs($user)
            ->postJson('/api/transactions/deposit', [
                'space_id' => $space->space_id,
                'amount' => 500,
                'note' => 'Initial deposit',
            ])
            ->assertCreated()
            ->assertJsonPath('data.transaction.type', TransactionType::Deposit->value)
            ->assertJsonPath('data.space.balance', '500.00');

        $this->assertDatabaseHas('tbl_transactions', [
            'user_id' => $user->user_id,
            'space_id' => $space->space_id,
            'type' => 'deposit',
            'amount' => 500,
        ]);

        $this->assertDatabaseHas('tbl_notifications', [
            'user_id' => $user->user_id,
            'type' => 'deposit',
        ]);
    }

    public function test_user_can_withdraw(): void
    {
        $user = User::factory()->create();
        $space = Space::query()->create([
            'user_id' => $user->user_id,
            'name' => 'Vacation',
            'type' => 'personal',
            'balance' => 500,
            'status' => 'active',
        ]);

        SpaceMember::query()->create([
            'space_id' => $space->space_id,
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);

        $this->actingAs($user)
            ->postJson('/api/transactions/withdrawal', [
                'space_id' => $space->space_id,
                'amount' => 200,
                'note' => 'Emergency cash',
            ])
            ->assertCreated()
            ->assertJsonPath('data.transaction.type', TransactionType::Withdrawal->value)
            ->assertJsonPath('data.space.balance', '300.00');
    }

    public function test_user_cannot_withdraw_more_than_balance(): void
    {
        $user = User::factory()->create();
        $space = Space::query()->create([
            'user_id' => $user->user_id,
            'name' => 'Vacation',
            'type' => 'personal',
            'balance' => 100,
            'status' => 'active',
        ]);

        SpaceMember::query()->create([
            'space_id' => $space->space_id,
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);

        $this->actingAs($user)
            ->postJson('/api/transactions/withdrawal', [
                'space_id' => $space->space_id,
                'amount' => 200,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_owner_can_soft_delete_space(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();

        $space = Space::query()->create([
            'user_id' => $owner->user_id,
            'name' => 'Family Fund',
            'type' => SpaceType::Shared,
            'balance' => 250,
            'status' => 'active',
        ]);

        SpaceMember::query()->create([
            'space_id' => $space->space_id,
            'user_id' => $owner->user_id,
            'role' => SpaceMemberRole::Owner,
        ]);

        Transaction::query()->create([
            'user_id' => $owner->user_id,
            'space_id' => $space->space_id,
            'type' => TransactionType::Deposit,
            'amount' => 250,
            'occurred_at' => now(),
        ]);

        $invitation = SpaceInvitation::query()->create([
            'space_id' => $space->space_id,
            'invited_by' => $owner->user_id,
            'invited_user_id' => $invitee->user_id,
            'status' => InvitationStatus::Pending,
        ]);

        $this->actingAs($owner)
            ->deleteJson("/api/spaces/{$space->space_id}")
            ->assertOk()
            ->assertJsonPath('message', 'Space deleted successfully.');

        $this->assertSoftDeleted('tbl_spaces', [
            'space_id' => $space->space_id,
        ]);

        $this->assertDatabaseHas('tbl_spaces', [
            'space_id' => $space->space_id,
            'name' => 'Family Fund',
            'balance' => 250,
        ]);

        $this->assertDatabaseHas('tbl_transactions', [
            'space_id' => $space->space_id,
            'amount' => 250,
        ]);

        $this->assertDatabaseHas('tbl_space_invitations', [
            'space_invitation_id' => $invitation->space_invitation_id,
            'status' => InvitationStatus::Cancelled->value,
        ]);

        $this->actingAs($owner)
            ->getJson('/api/spaces')
            ->assertOk()
            ->assertJsonPath('data.space_count', 0);

        $this->actingAs($invitee)
            ->getJson('/api/invitations')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_member_cannot_delete_shared_space(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $space = Space::query()->create([
            'user_id' => $owner->user_id,
            'name' => 'Family Fund',
            'type' => SpaceType::Shared,
            'balance' => 0,
            'status' => 'active',
        ]);

        SpaceMember::query()->create([
            'space_id' => $space->space_id,
            'user_id' => $owner->user_id,
            'role' => SpaceMemberRole::Owner,
        ]);

        SpaceMember::query()->create([
            'space_id' => $space->space_id,
            'user_id' => $member->user_id,
            'role' => SpaceMemberRole::Member,
        ]);

        $this->actingAs($member)
            ->deleteJson("/api/spaces/{$space->space_id}")
            ->assertForbidden();

        $this->assertDatabaseHas('tbl_spaces', [
            'space_id' => $space->space_id,
            'deleted_at' => null,
        ]);
    }
}
