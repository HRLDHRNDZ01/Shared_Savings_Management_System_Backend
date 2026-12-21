<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Enums\SpaceType;
use App\Models\Space;
use App\Models\User;
use App\Models\UserGroup;
use Database\Seeders\SidebarAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SidebarAccessSeeder::class);
    }

    public function test_admin_can_list_users_for_maintenance_table(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create([
            'username' => 'tableuser',
            'email' => 'tableuser@example.com',
        ]);

        $this->actingAs($admin)
            ->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonFragment(['username' => 'tableuser'])
            ->assertJsonStructure([
                'data' => [
                    [
                        'user_id',
                        'username',
                        'first_name',
                        'last_name',
                        'name',
                        'email',
                        'contact_number',
                        'role',
                        'user_group_id',
                        'user_group',
                    ],
                ],
            ]);
    }

    public function test_admin_can_paginate_and_filter_users(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Aaa Admin']);
        User::factory()->count(3)->create(['role' => Role::User]);

        $this->actingAs($admin)
            ->getJson('/api/admin/users?role=user&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3);
    }

    public function test_admin_can_create_user_with_standard_payload(): void
    {
        $admin = User::factory()->admin()->create();
        $group = UserGroup::query()->where('name', 'Standard User')->firstOrFail();

        $this->actingAs($admin)
            ->postJson('/api/admin/users', [
                'username' => 'NewStaff',
                'first_name' => 'New',
                'last_name' => 'Staff',
                'email' => 'NewStaff@Example.com',
                'contact_number' => '09171234567',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'user',
                'user_group_id' => $group->user_group_id,
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'User created successfully.')
            ->assertJsonPath('data.username', 'newstaff')
            ->assertJsonPath('data.email', 'newstaff@example.com')
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.user_group_id', $group->user_group_id)
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('tbl_users', [
            'username' => 'newstaff',
            'email' => 'newstaff@example.com',
            'name' => 'New Staff',
            'role' => 'user',
        ]);
    }

    public function test_create_user_returns_validation_prompt_errors(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create([
            'username' => 'takenuser',
            'email' => 'taken@example.com',
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/users', [
                'username' => 'takenuser',
                'first_name' => '',
                'last_name' => 'Staff',
                'email' => 'taken@example.com',
                'password' => 'password',
                'password_confirmation' => 'mismatch',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'first_name', 'email', 'password'])
            ->assertJsonPath('errors.username.0', 'This username is already taken.')
            ->assertJsonPath('errors.email.0', 'This email is already registered.')
            ->assertJsonPath('errors.password.0', 'Password confirmation does not match.');
    }

    public function test_admin_can_update_user(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create([
            'username' => 'oldname',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$user->user_id}", [
                'username' => 'newname',
                'first_name' => 'Updated',
                'last_name' => 'Person',
                'email' => 'updated@example.com',
                'contact_number' => '09998887777',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'User updated successfully.')
            ->assertJsonPath('data.username', 'newname')
            ->assertJsonPath('data.name', 'Updated Person')
            ->assertJsonPath('data.email', 'updated@example.com');
    }

    public function test_update_user_keeps_own_unique_fields_valid(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create([
            'username' => 'sameuser',
            'email' => 'same@example.com',
        ]);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$user->user_id}", [
                'username' => 'sameuser',
                'email' => 'same@example.com',
                'first_name' => 'Same',
            ])
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Same');
    }

    public function test_admin_cannot_delete_own_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$admin->user_id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user'])
            ->assertJsonPath('errors.user.0', 'You cannot delete your own account.');
    }

    public function test_admin_cannot_delete_user_with_spaces(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        Space::query()->create([
            'user_id' => $user->user_id,
            'name' => 'Emergency Fund',
            'type' => SpaceType::Personal,
            'balance' => 0,
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$user->user_id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.user.0', 'This user still has spaces or transactions and cannot be deleted.');
    }

    public function test_admin_can_delete_user_without_financial_records(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['username' => 'deleteme']);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$user->user_id}")
            ->assertOk()
            ->assertJsonPath('message', 'User deleted successfully.');

        $this->assertDatabaseMissing('tbl_users', [
            'username' => 'deleteme',
        ]);
    }

    public function test_non_admin_cannot_manage_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/admin/users', [
                'username' => 'blocked',
                'first_name' => 'No',
                'last_name' => 'Access',
                'email' => 'blocked@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertForbidden();
    }

    public function test_group_create_returns_validation_prompt_errors(): void
    {
        $admin = User::factory()->admin()->create();
        UserGroup::query()->create([
            'name' => 'Existing Group',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/user-groups', [
                'name' => 'Existing Group',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'])
            ->assertJsonPath('errors.name.0', 'This group name is already taken.');
    }
}
