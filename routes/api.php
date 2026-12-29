<?php

use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Admin\UserGroupController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SidebarController;
use App\Http\Controllers\Api\SpaceController;
use App\Http\Controllers\Api\SpaceInvitationController;
use App\Http\Controllers\Api\StorageAccountController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => config('app.name'),
    ]);
});

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/profile', [AuthController::class, 'me']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/users/search', [UserController::class, 'search']);

    Route::get('/storage-accounts', [StorageAccountController::class, 'index']);
    Route::post('/storage-accounts', [StorageAccountController::class, 'store']);
    Route::delete('/storage-accounts/{storageAccount}', [StorageAccountController::class, 'destroy']);

    Route::get('/spaces', [SpaceController::class, 'index']);
    Route::post('/spaces', [SpaceController::class, 'store']);
    Route::put('/spaces/{space}', [SpaceController::class, 'update']);
    Route::delete('/spaces/{space}', [SpaceController::class, 'destroy']);
    Route::get('/spaces/{space}/members', [SpaceController::class, 'members']);
    Route::post('/spaces/{space}/invitations', [SpaceInvitationController::class, 'store']);

    Route::get('/invitations', [SpaceInvitationController::class, 'index']);
    Route::post('/invitations/{invitation}/accept', [SpaceInvitationController::class, 'accept']);
    Route::post('/invitations/{invitation}/decline', [SpaceInvitationController::class, 'decline']);

    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::post('/transactions/deposit', [TransactionController::class, 'storeDeposit']);
    Route::post('/transactions/withdrawal', [TransactionController::class, 'storeWithdrawal']);
    Route::post('/transactions/withdraw', [TransactionController::class, 'storeWithdrawal']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::get('/me/sidebar', [SidebarController::class, 'me']);
});

Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
    Route::get('/ping', function () {
        return response()->json(['message' => 'admin ok']);
    });

    Route::get('/sidebar-menus', [UserGroupController::class, 'menus']);
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::post('/users', [AdminUserController::class, 'store']);
    Route::get('/users/{user}', [AdminUserController::class, 'show']);
    Route::put('/users/{user}', [AdminUserController::class, 'update']);
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy']);
    Route::put('/users/{user}/group', [AdminUserController::class, 'assignGroup']);

    Route::get('/user-groups', [UserGroupController::class, 'index']);
    Route::post('/user-groups', [UserGroupController::class, 'store']);
    Route::get('/user-groups/{userGroup}', [UserGroupController::class, 'show']);
    Route::put('/user-groups/{userGroup}', [UserGroupController::class, 'update']);
    Route::delete('/user-groups/{userGroup}', [UserGroupController::class, 'destroy']);
    Route::put('/user-groups/{userGroup}/menus', [UserGroupController::class, 'syncMenus']);
});
