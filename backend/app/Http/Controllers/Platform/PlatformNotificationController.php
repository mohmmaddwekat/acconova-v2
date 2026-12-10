<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Services\Platform\PlatformAdminFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformNotificationController extends Controller
{
    public function index(Request $request, PlatformAdminFeed $feed): Response
    {
        return Inertia::render('Admin/Notifications', [
            'adminEmail' => (string) $request->user()->email,
            'events' => $feed->events(100, $request->user()),
            'seenAt' => $feed->seenAt($request->user())?->toIso8601String(),
            'audit' => PlatformAuditLog::query()
                ->with('user:id,name')
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (PlatformAuditLog $log): array => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'subject' => $log->subject,
                    'user' => $log->user?->name,
                    'ip' => $log->ip,
                    'at' => $log->created_at->toIso8601String(),
                ])
                ->values()
                ->all(),
        ]);
    }

    public function recent(Request $request, PlatformAdminFeed $feed): JsonResponse
    {
        return response()->json([
            'events' => $feed->events(6, $request->user()),
            'seen_at' => $feed->seenAt($request->user())?->toIso8601String(),
        ]);
    }

    public function read(Request $request, PlatformAdminFeed $feed): JsonResponse
    {
        $feed->markAllRead($request->user());

        return response()->json(['ok' => true]);
    }
}
