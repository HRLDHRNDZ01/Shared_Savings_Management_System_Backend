<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreStorageAccountRequest;
use App\Models\StorageAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StorageAccountController extends Controller
{
    public const DEFAULT_BANKS = [
        'BDO',
        'BPI',
        'Landbank',
        'Metrobank',
        'PNB',
        'UnionBank',
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        foreach (self::DEFAULT_BANKS as $name) {
            $user->storageAccounts()->firstOrCreate(['name' => $name]);
        }

        $accounts = $user->storageAccounts()
            ->orderBy('name')
            ->get(['storage_account_id', 'user_id', 'name', 'created_at'])
            ->map(fn (StorageAccount $account) => [
                'storage_account_id' => $account->storage_account_id,
                'user_id' => $account->user_id,
                'name' => $account->name,
                'is_bank' => in_array($account->name, self::DEFAULT_BANKS, true),
                'created_at' => $account->created_at,
            ])
            ->values();

        return response()->json([
            'data' => $accounts,
        ]);
    }

    public function store(StoreStorageAccountRequest $request): JsonResponse
    {
        $account = $request->user()->storageAccounts()->create([
            'name' => $request->string('name')->toString(),
        ]);

        return response()->json([
            'message' => 'Storage account created successfully.',
            'data' => [
                'storage_account_id' => $account->storage_account_id,
                'user_id' => $account->user_id,
                'name' => $account->name,
                'is_bank' => in_array($account->name, self::DEFAULT_BANKS, true),
                'created_at' => $account->created_at,
            ],
        ], 201);
    }

    public function destroy(Request $request, StorageAccount $storageAccount): JsonResponse
    {
        if ((int) $storageAccount->user_id !== (int) $request->user()->getKey()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if (in_array($storageAccount->name, self::DEFAULT_BANKS, true)) {
            throw ValidationException::withMessages([
                'storage_account' => ['Default banks cannot be deleted.'],
            ]);
        }

        if ($storageAccount->spaces()->exists()) {
            throw ValidationException::withMessages([
                'storage_account' => ['This storage account is still used by a savings space.'],
            ]);
        }

        $storageAccount->delete();

        return response()->json([
            'message' => 'Storage account deleted successfully.',
        ]);
    }
}
