<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\IndexUsersRequest;
use App\Http\Requests\Api\Admin\StoreUserRequest;
use App\Http\Requests\Api\Admin\UpdateUserGroupAssignmentRequest;
use App\Http\Requests\Api\Admin\UpdateUserRequest;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    private const LIST_COLUMNS = [
        'user_id',
        'username',
        'first_name',
        'last_name',
        'name',
        'email',
        'contact_number',
        'role',
        'user_group_id',
        'created_at',
    ];

    public function index(IndexUsersRequest $request): JsonResponse
    {
        $query = User::query()
            ->with('userGroup:user_group_id,name')
            ->when($request->filled('q'), function ($builder) use ($request) {
                $q = '%'.$request->string('q')->toString().'%';
                $builder->where(function ($inner) use ($q) {
                    $inner->where('username', 'like', $q)
                        ->orWhere('first_name', 'like', $q)
                        ->orWhere('last_name', 'like', $q)
                        ->orWhere('name', 'like', $q)
                        ->orWhere('email', 'like', $q);
                });
            })
            ->when($request->filled('role'), fn ($builder) => $builder->where('role', $request->string('role')->toString()))
            ->when($request->filled('user_group_id'), fn ($builder) => $builder->where('user_group_id', $request->integer('user_group_id')))
            ->orderBy('name');

        if ($request->filled('per_page')) {
            $paginator = $query->paginate(
                perPage: $request->integer('per_page'),
                columns: self::LIST_COLUMNS,
            );

            return response()->json([
                'data' => $paginator->items(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        }

        return response()->json([
            'data' => $query->get(self::LIST_COLUMNS),
        ]);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $role = Role::tryFrom((string) $request->input('role', Role::User->value)) ?? Role::User;

        $user = User::query()->create([
            'username' => $request->string('username')->toString(),
            'first_name' => $request->string('first_name')->toString(),
            'last_name' => $request->string('last_name')->toString(),
            'email' => $request->string('email')->toString(),
            'contact_number' => $request->input('contact_number'),
            'password' => $request->string('password')->toString(),
            'role' => $role,
            'user_group_id' => $this->resolvedGroupId($role, $request->input('user_group_id')),
        ]);

        return response()->json([
            'message' => 'User created successfully.',
            'data' => $this->present($user),
        ], 201);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json([
            'data' => $this->present($user),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $nextRole = $request->filled('role')
            ? (Role::tryFrom($request->string('role')->toString()) ?? $user->role)
            : $user->role;

        $this->guardRoleChange($request, $user, $nextRole);

        if ($request->filled('username')) {
            $user->username = $request->string('username')->toString();
        }

        if ($request->filled('first_name')) {
            $user->first_name = $request->string('first_name')->toString();
        }

        if ($request->filled('last_name')) {
            $user->last_name = $request->string('last_name')->toString();
        }

        if ($request->filled('email')) {
            $user->email = $request->string('email')->toString();
        }

        if ($request->exists('contact_number')) {
            $user->contact_number = $request->input('contact_number');
        }

        if ($request->filled('password')) {
            $user->password = $request->string('password')->toString();
        }

        $user->role = $nextRole;

        if ($request->exists('user_group_id') || $request->filled('role') || $nextRole === Role::Admin) {
            $user->user_group_id = $this->resolvedGroupId(
                $nextRole,
                $request->exists('user_group_id') ? $request->input('user_group_id') : $user->user_group_id,
            );
        }

        $user->save();

        if ($request->filled('password')) {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => 'User updated successfully.',
            'data' => $this->present($user->fresh()),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages([
                'user' => ['You cannot delete your own account.'],
            ]);
        }

        if ($user->isAdmin() && $this->adminCount() <= 1) {
            throw ValidationException::withMessages([
                'user' => ['The last remaining admin cannot be deleted.'],
            ]);
        }

        if ($user->spaces()->exists() || $user->transactions()->exists()) {
            throw ValidationException::withMessages([
                'user' => ['This user still has spaces or transactions and cannot be deleted.'],
            ]);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'message' => 'User deleted successfully.',
        ]);
    }

    public function assignGroup(UpdateUserGroupAssignmentRequest $request, User $user): JsonResponse
    {
        if ($user->isAdmin()) {
            throw ValidationException::withMessages([
                'user_group_id' => ['Admin users do not use sidebar groups.'],
            ]);
        }

        $user->update([
            'user_group_id' => $request->input('user_group_id'),
        ]);

        return response()->json([
            'message' => 'User group assignment updated.',
            'data' => $this->present($user->fresh()),
        ]);
    }

    private function resolvedGroupId(Role $role, mixed $groupId): ?int
    {
        if ($role === Role::Admin) {
            return null;
        }

        if (filled($groupId)) {
            return (int) $groupId;
        }

        $defaultGroupId = UserGroup::query()
            ->where('name', 'Standard User')
            ->where('is_active', true)
            ->value('user_group_id');

        return $defaultGroupId ? (int) $defaultGroupId : null;
    }

    private function guardRoleChange(Request $request, User $user, Role $nextRole): void
    {
        if ($user->role === $nextRole) {
            return;
        }

        if ($user->is($request->user()) && $nextRole !== Role::Admin) {
            throw ValidationException::withMessages([
                'role' => ['You cannot remove your own admin access.'],
            ]);
        }

        if ($user->isAdmin() && $nextRole !== Role::Admin && $this->adminCount() <= 1) {
            throw ValidationException::withMessages([
                'role' => ['The last remaining admin cannot be demoted.'],
            ]);
        }
    }

    private function adminCount(): int
    {
        return User::query()->where('role', Role::Admin)->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        $user->loadMissing('userGroup:user_group_id,name');

        return [
            'user_id' => $user->user_id,
            'username' => $user->username,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'name' => $user->name,
            'email' => $user->email,
            'contact_number' => $user->contact_number,
            'role' => $user->role instanceof Role ? $user->role->value : $user->role,
            'user_group_id' => $user->user_group_id,
            'user_group' => $user->userGroup
                ? [
                    'user_group_id' => $user->userGroup->user_group_id,
                    'name' => $user->userGroup->name,
                ]
                : null,
            'created_at' => $user->created_at,
        ];
    }
}
