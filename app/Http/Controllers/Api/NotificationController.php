<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $notifications = $user
            ->appNotifications()
            ->with([
                'actor:'.User::PUBLIC_COLUMNS,
                'space:space_id,name,type',
            ])
            ->latest()
            ->limit(20)
            ->get();

        return response()->json([
            'data' => [
                'recent_notifications' => $notifications,
                'unread_count' => $user->appNotifications()->where('is_read', false)->count(),
            ],
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->user()
            ->appNotifications()
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json([
            'message' => 'All notifications marked as read.',
            'data' => [
                'unread_count' => 0,
            ],
        ]);
    }
}
