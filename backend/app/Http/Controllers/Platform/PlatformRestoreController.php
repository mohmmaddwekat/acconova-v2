<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Organizations\RestoreOrganization;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform-level restore center: bring back workspaces their owners deleted.
 */
final class PlatformRestoreController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Restore', [
            'adminEmail' => (string) $request->user()->email,
            'organizations' => Organization::onlyTrashed()
                ->withCount('memberships')
                ->latest('deleted_at')
                ->limit(200)
                ->get()
                ->map(fn (Organization $organization): array => [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'members' => (int) $organization->memberships_count,
                    'deleted_at' => $organization->deleted_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ]);
    }

    public function restoreOrganization(Request $request, int $organization, RestoreOrganization $restore): JsonResponse
    {
        $trashed = Organization::onlyTrashed()->findOrFail($organization);

        $restore->execute($request->user(), $trashed);

        PlatformAudit::record('organization.restored', $trashed->name);

        return response()->json(['ok' => true]);
    }
}
