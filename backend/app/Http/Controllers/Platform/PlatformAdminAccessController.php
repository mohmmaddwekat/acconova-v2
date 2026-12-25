<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AddPlatformAdminRequest;
use App\Http\Requests\Platform\ManagePlatformAdminsRequest;
use App\Http\Requests\Platform\UpdatePlatformAdminAccessRequest;
use App\Models\User;
use App\Services\Platform\PlatformAccess;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformAdminAccessController extends Controller
{
    public function index(ManagePlatformAdminsRequest $request): Response
    {
        return Inertia::render('Admin/Admins', [
            'admins' => User::query()
                ->whereIn('platform_role', [User::PLATFORM_ROLE_ADMIN, User::PLATFORM_ROLE_SUPER_ADMIN])
                ->orderByRaw("CASE WHEN platform_role = 'super_admin' THEN 0 ELSE 1 END")
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'platform_role', 'last_login_at', 'created_at'])
                ->map(fn (User $user): array => $this->adminRow($user))->values()->all(),
            'candidates' => User::query()->where('platform_role', User::PLATFORM_ROLE_USER)->orderBy('name')->limit(250)->get(['id', 'name', 'email'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])->values()->all(),
            'currentUserId' => (int) $request->user()->id,
            'canManageAccess' => ManagePlatformAdminsRequest::canManage($request->user()),
            'sections' => PlatformAccess::sections(),
            'presets' => PlatformAccess::presets(),
        ]);
    }

    public function store(AddPlatformAdminRequest $request): JsonResponse
    {
        $user = User::query()->findOrFail((int) $request->validated('user_id'));

        abort_if($user->platform_role === User::PLATFORM_ROLE_SUPER_ADMIN, 422, 'Super Admin accounts cannot be changed from this screen.');

        $user->platform_role = User::PLATFORM_ROLE_ADMIN;
        $user->save();
        $user->refresh();

        PlatformAudit::record('admin.added', $user->email);

        return response()->json(['ok' => true, 'admin' => $this->adminRow($user)]);
    }

    public function destroy(ManagePlatformAdminsRequest $request, User $user): JsonResponse
    {
        abort_if($user->platform_role === User::PLATFORM_ROLE_SUPER_ADMIN, 422, 'Super Admin accounts cannot be removed from this screen.');
        abort_if($user->id === $request->user()->id, 422, 'You cannot remove your own platform access.');

        $user->platform_role = User::PLATFORM_ROLE_USER;
        $user->save();

        PlatformAudit::record('admin.removed', $user->email);

        return response()->json(['ok' => true, 'user_id' => $user->id]);
    }

    /**
     * Give a regular admin a full, preset or custom set of admin sections.
     */
    public function updateAccess(UpdatePlatformAdminAccessRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        abort_unless($user->isPlatformAdmin() && $user->platform_role === User::PLATFORM_ROLE_ADMIN, 422, 'Only regular admins can be restricted.');

        $user->forceFill([
            'platform_permissions' => match ($data['preset']) {
                'full' => null,
                'custom' => array_values(array_unique($data['permissions'] ?? [])),
                default => PlatformAccess::presets()[$data['preset']],
            },
        ])->save();

        PlatformAudit::record('admin.access_changed', $user->email, ['preset' => $data['preset']]);

        return response()->json(['ok' => true, 'admin' => $this->adminRow($user->refresh())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminRow(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'platform_role' => $user->platform_role,
            'preset' => $user->platform_role === User::PLATFORM_ROLE_SUPER_ADMIN ? 'full' : PlatformAccess::presetFor($user),
            'permissions' => PlatformAccess::keysFor($user),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
