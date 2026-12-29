<?php

namespace App\Http\Controllers\Api;

use App\Enums\InvitationStatus;
use App\Enums\SpaceMemberRole;
use App\Enums\SpaceStatus;
use App\Enums\SpaceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreSpaceRequest;
use App\Http\Requests\Api\UpdateSpaceRequest;
use App\Models\Space;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SpaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->getKey();

        $spaces = Space::query()
            ->with('storageAccount:storage_account_id,name')
            ->where('status', SpaceStatus::Active)
            ->where(function ($query) use ($userId) {
                $query->where('user_id', $userId)
                    ->orWhereHas('members', fn ($q) => $q->where('user_id', $userId));
            })
            ->latest()
            ->get();

        return response()->json([
            'data' => [
                'spaces' => $spaces,
                'space_count' => $spaces->count(),
                'total_balance' => $spaces->sum(fn ($space) => (float) $space->balance),
            ],
        ]);
    }

    public function store(StoreSpaceRequest $request): JsonResponse
    {
        $user = $request->user();
        $type = $request->enum('type', SpaceType::class) ?? SpaceType::Personal;

        $space = DB::transaction(function () use ($request, $user, $type) {
            $space = $user->spaces()->create([
                'name' => $request->string('name')->toString(),
                'type' => $type,
                'target_amount' => $request->input('target_amount'),
                'balance' => 0,
                'status' => SpaceStatus::Active,
                'storage_account_id' => $request->input('storage_account_id'),
            ]);

            $space->members()->create([
                'user_id' => $user->getKey(),
                'role' => SpaceMemberRole::Owner,
            ]);

            return $space->load(['members', 'storageAccount:storage_account_id,name']);
        });

        return response()->json([
            'message' => 'Space created successfully.',
            'data' => $space,
        ], 201);
    }

    public function update(UpdateSpaceRequest $request, Space $space): JsonResponse
    {
        $userId = $request->user()->getKey();

        $isOwner = (int) $space->user_id === (int) $userId
            || $space->members()
                ->where('user_id', $userId)
                ->where('role', SpaceMemberRole::Owner)
                ->exists();

        if (! $isOwner) {
            return response()->json([
                'message' => 'Only the space owner can edit this space.',
            ], 403);
        }

        if ($request->filled('name')) {
            $space->name = $request->string('name')->toString();
        }

        if ($request->exists('target_amount')) {
            $space->target_amount = $request->input('target_amount');
        }

        if ($request->exists('storage_account_id')) {
            $space->storage_account_id = $request->input('storage_account_id');
        }

        $space->save();

        return response()->json([
            'message' => 'Space updated successfully.',
            'data' => $space->fresh()->load(['members', 'storageAccount:storage_account_id,name']),
        ]);
    }

    public function members(Request $request, Space $space): JsonResponse
    {
        $userId = $request->user()->getKey();

        $canView = $space->user_id === $userId
            || $space->members()->where('user_id', $userId)->exists();

        if (! $canView) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $members = $space->members()
            ->with('user:'.User::PUBLIC_COLUMNS)
            ->orderBy('role')
            ->get()
            ->map(fn ($member) => [
                'space_member_id' => $member->space_member_id,
                'space_id' => $member->space_id,
                'role' => $member->role,
                'user' => $member->user,
                'joined_at' => $member->created_at,
            ]);

        return response()->json([
            'data' => [
                'space' => [
                    'space_id' => $space->space_id,
                    'name' => $space->name,
                    'type' => $space->type,
                ],
                'members' => $members,
                'member_count' => $members->count(),
            ],
        ]);
    }

    public function destroy(Request $request, Space $space): JsonResponse
    {
        $userId = $request->user()->getKey();

        $isOwner = (int) $space->user_id === (int) $userId
            || $space->members()
                ->where('user_id', $userId)
                ->where('role', SpaceMemberRole::Owner)
                ->exists();

        if (! $isOwner) {
            return response()->json([
                'message' => 'Only the space owner can delete this space.',
            ], 403);
        }

        DB::transaction(function () use ($space) {
            $space->invitations()
                ->where('status', InvitationStatus::Pending)
                ->update(['status' => InvitationStatus::Cancelled]);

            $space->delete();
        });

        return response()->json([
            'message' => 'Space deleted successfully.',
        ]);
    }
}
