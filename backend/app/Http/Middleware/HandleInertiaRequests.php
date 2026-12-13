<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Services\Marketplace\MarketplaceInstallService;
use App\Services\Platform\PlatformAccess;
use App\Services\Platform\PlatformAdminCounts;
use App\Services\Platform\PlatformAnnouncement;
use App\Services\Platform\PlatformReleaseService;
use App\Services\Tasks\TaskAccess;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\OrganizationAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root Blade template used to boot the Inertia application.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Share authentication and workspace context with every Inertia page.
     *
     * @return array<string, mixed>
     */
    public function share(
        Request $request,
    ): array {
        $user =
            $request->user();

        return [
            ...parent::share(
                $request,
            ),

            'auth' => [
                'user' => $user
                    ? [
                        'id' => $user->id,

                        'name' => $user->name,

                        'email' => $user->email,

                        'emailVerified' => $user->hasVerifiedEmail(),
                    ]
                    : null,
            ],

            'workspace' => fn (): array => $this->workspaceData(
                $request,
            ),

            'platformAccess' => fn (): ?array => $request->is('admin', 'admin/*') && $user?->isPlatformAdmin()
                ? PlatformAccess::keysFor($user)
                : null,

            'marketplaceBadge' => fn (): int => $this->marketplaceBadge($request),

            'platformReleases' => fn (): array => $this->releaseData($request),

            'platformAnnouncement' => fn (): ?array => $user ? PlatformAnnouncement::active() : null,

            'platformCounts' => fn (): ?array => $request->is('admin', 'admin/*')
                && $user?->isPlatformAdmin()
                    ? app(PlatformAdminCounts::class)->snapshot()
                    : null,
        ];
    }

    /**
     * Build safe workspace-selection data for the authenticated user.
     *
     * One authorized workspace is automatically selected when the session has
     * lost its tenant selection. Multiple workspaces always require explicit
     * user choice.
     *
     * @return array{
     *     organizations: list<array{id: int, name: string, role: string}>,
     *     activeOrganization: array{id: int, name: string, role: string}|null
     * }
     */
    /** @return array{banners: list<array<string, mixed>>, newPaths: list<string>} */
    private function releaseData(Request $request): array
    {
        $user = $request->user();
        $organizationId = (int) $request->session()->get(OrganizationAccess::SESSION_KEY);

        if (! $user || $request->is('admin', 'admin/*')) {
            return ['banners' => [], 'newPaths' => []];
        }

        $service = app(PlatformReleaseService::class);
        $organizationId = $organizationId > 0 && $user->organizations()->whereKey($organizationId)->exists() ? $organizationId : null;

        return ['banners' => $service->bannersFor($organizationId), 'newPaths' => $service->newPathsFor($organizationId)];
    }

    private function marketplaceBadge(Request $request): int
    {
        $user = $request->user();
        $organizationId = (int) $request->session()->get(OrganizationAccess::SESSION_KEY);

        if (! $user || $organizationId < 1 || ! $user->organizations()->whereKey($organizationId)->exists()) {
            return 0;
        }

        return app(MarketplaceInstallService::class)->updatesCount($organizationId);
    }

    private function workspaceData(
        Request $request,
    ): array {
        $user =
            $request->user();

        if (! $user) {
            return [
                'organizations' => [],

                'activeOrganization' => null,
            ];
        }

        $organizations =
            $user
                ->organizations()
                ->orderBy(
                    'organizations.name',
                )
                ->get()
                ->map(
                    /**
                     * Convert one authorized Organization into the lightweight
                     * browser workspace contract.
                     */
                    function (
                        Organization $organization,
                    ): array {
                        return [
                            'id' => $organization->id,

                            'name' => $organization->name,
                            'currency' => $organization->preferences['currency'] ?? 'ILS',
                            'permissions' => WorkspaceFeaturePermissions::effectiveForRole(
                                (string) $organization
                                    ->pivot
                                    ->getAttribute('role'),
                                ($customRole = WorkspacePermissions::custom(
                                    (int) auth()->id(),
                                    $organization->id,
                                ))
                                    ? ($customRole->permissions ?? [])
                                    : null,
                            ),
                            'task_permissions' => TaskAccess::permissions((int) auth()->id(), $organization->id, (string) $organization->pivot->getAttribute('role')),

                            'role' => (string) $organization
                                ->pivot
                                ->getAttribute(
                                    'role',
                                ),
                        ];
                    },
                )
                ->values();

        $activeOrganizationId =
            (int) $request
                ->session()
                ->get(
                    OrganizationAccess::SESSION_KEY,
                    0,
                );

        $activeOrganization =
            $organizations->first(
                /**
                 * Never trust a session organization unless it is still one
                 * of the authenticated user's current memberships.
                 */
                fn (
                    array $organization,
                ): bool => $organization['id'] ===
                    $activeOrganizationId,
            );

        if (
            $activeOrganizationId > 0 &&
            $activeOrganization === null
        ) {
            $request
                ->session()
                ->forget(
                    OrganizationAccess::SESSION_KEY,
                );
        }

        /*
         * A single-workspace account has no ambiguity. Restoring that
         * selection automatically prevents harmless session loss from making
         * the entire application appear empty.
         */
        if (
            $activeOrganization === null &&
            $organizations->count() === 1
        ) {
            $activeOrganization =
                $organizations->first();

            $request
                ->session()
                ->put(
                    OrganizationAccess::SESSION_KEY,
                    $activeOrganization['id'],
                );
        }

        return [
            'organizations' => $organizations->all(),

            'activeOrganization' => $activeOrganization,
        ];
    }
}
