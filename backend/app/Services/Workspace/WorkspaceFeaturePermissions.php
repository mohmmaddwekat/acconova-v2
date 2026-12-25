<?php

namespace App\Services\Workspace;

use App\Models\User;
use App\Services\Workspace\Permissions\AdministrationAndCollaborationPermissionGroups;
use App\Services\Workspace\Permissions\AssistantAndWorkPermissionGroups;
use App\Services\Workspace\Permissions\CommercialAndControlsPermissionGroups;
use App\Services\Workspace\Permissions\FinancePermissionGroups;
use App\Services\Workspace\Permissions\PartiesStockAndProductionPermissionGroups;
use App\Services\Workspace\Permissions\ReportingPermissionGroups;
use App\Services\Workspace\Permissions\RequestPermissionResolver;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;

final class WorkspaceFeaturePermissions
{
    /**
     * Central permission catalog for assignable workspace capabilities.
     *
     * Each permission may declare:
     * - legacy: broad permissions that represented the capability before the
     *   granular permission catalog existed.
     * - depends: permissions that are automatically added when this permission
     *   is selected.
     * - builtin: built-in membership roles that receive the capability without
     *   a custom role.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function groups(): array
    {
        return array_merge(
            AssistantAndWorkPermissionGroups::groups(),
            PartiesStockAndProductionPermissionGroups::groups(),
            FinancePermissionGroups::groups(),
            ReportingPermissionGroups::groups(),
            CommercialAndControlsPermissionGroups::groups(),
            AdministrationAndCollaborationPermissionGroups::groups(),
        );
    }

    /** @return list<string> */
    public static function keys(): array
    {
        $keys = [];

        foreach (self::groups() as $group) {
            foreach ($group['permissions'] as $permission) {
                $keys[] = $permission['key'];
            }
        }

        return array_values(array_unique($keys));
    }

    /** @return array<string, array<string, mixed>> */
    public static function permissions(): array
    {
        $permissions = [];

        foreach (self::groups() as $group) {
            foreach ($group['permissions'] as $permission) {
                $permission['group'] = $group['key'];
                $permissions[$permission['key']] = $permission;
            }
        }

        return $permissions;
    }

    /** @return array<string, list<string>> */
    public static function dependencies(): array
    {
        $dependencies = [];

        foreach (self::permissions() as $key => $permission) {
            $dependencies[$key] = array_values(array_unique($permission['depends'] ?? []));
        }

        return $dependencies;
    }

    /**
     * Add catalog dependencies recursively while discarding unknown keys.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function normalize(array $permissions): array
    {
        $known = array_flip(self::keys());
        $dependencies = self::dependencies();
        $normalized = array_values(array_unique(array_filter(
            $permissions,
            fn ($permission): bool => is_string($permission) && isset($known[$permission]),
        )));

        $queue = $normalized;

        while ($queue !== []) {
            $permission = array_shift($queue);

            foreach ($dependencies[$permission] ?? [] as $dependency) {
                if (! in_array($dependency, $normalized, true)) {
                    $normalized[] = $dependency;
                    $queue[] = $dependency;
                }
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Resolve the effective feature permissions represented by one built-in or
     * custom workspace role without relying on the currently authenticated
     * user's role.
     *
     * @param  list<string>|null  $customPermissions
     * @return list<string>
     */
    public static function effectiveForRole(
        string $baseRole,
        ?array $customPermissions = null,
    ): array {
        return array_values(array_filter(
            self::keys(),
            fn (string $permission): bool => self::allowsForRole(
                $baseRole,
                $customPermissions,
                $permission,
            ),
        ));
    }

    /**
     * Evaluate one permission for an arbitrary membership role.
     *
     * @param  list<string>|null  $customPermissions
     */
    public static function allowsForRole(
        string $baseRole,
        ?array $customPermissions,
        string $permission,
    ): bool {
        $meta = self::permissions()[$permission] ?? null;

        if (! $meta) {
            return false;
        }

        if (
            in_array(
                $baseRole,
                [
                    'owner',
                    'admin',
                ],
                true,
            )
        ) {
            return true;
        }

        if ($customPermissions === null) {
            $basePermissions =
                WorkspaceRoleCatalog::builtInPermissions(
                    $baseRole,
                );

            if (
                in_array(
                    $permission,
                    $basePermissions,
                    true,
                )
            ) {
                return true;
            }
        }

        if ($customPermissions !== null) {
            $granted = array_values(array_unique($customPermissions));

            if (in_array($permission, $granted, true)) {
                return true;
            }

            $legacy = $meta['legacy'] ?? [];

            /*
             * Explicit legacy umbrella grants remain valid even when the
             * granular permission lives in another UI group. This preserves
             * compatibility for focused custom roles such as approval
             * reviewers and purchase managers without granting unrelated
             * siblings.
             */
            if (
                $legacy !== []
                && array_intersect(
                    $legacy,
                    $granted,
                ) !== []
            ) {
                return true;
            }

            $group =
                $meta['group']
                ?? null;

            $hasGroupSelection = false;

            if ($group) {
                foreach (self::permissions() as $candidateKey => $candidate) {
                    if (
                        ($candidate['group'] ?? null) === $group
                        && in_array(
                            $candidateKey,
                            $granted,
                            true,
                        )
                    ) {
                        $hasGroupSelection = true;
                        break;
                    }
                }
            }

            /*
             * A custom role only overrides permission groups it explicitly
             * customizes. Untouched groups continue inheriting the base role
             * contract; otherwise adding one granular permission would
             * accidentally strip unrelated access across the workspace.
             */
            if (! $hasGroupSelection) {
                return self::allowsForRole(
                    $baseRole,
                    null,
                    $permission,
                );
            }

            if ($legacy === []) {
                return false;
            }

            $hasGranularSibling = false;

            foreach (self::permissions() as $candidateKey => $candidate) {
                if ($candidateKey === $permission) {
                    continue;
                }

                if (
                    array_intersect(
                        $legacy,
                        $candidate['legacy'] ?? [],
                    ) !== []
                    && in_array($candidateKey, $granted, true)
                ) {
                    $hasGranularSibling = true;
                    break;
                }
            }

            if ($hasGranularSibling) {
                return false;
            }

            return array_intersect($legacy, $granted) !== [];
        }

        $builtin = $meta['builtin'] ?? [];

        if ($builtin !== []) {
            return in_array($baseRole, $builtin, true);
        }

        $legacy = $meta['legacy'] ?? [];

        if ($legacy === []) {
            return false;
        }

        return array_intersect(
            $legacy,
            WorkspaceRoleCatalog::builtInPermissions($baseRole),
        ) !== [];
    }

    /**
     * Determine whether the current user has one granular feature permission.
     *
     * Existing custom roles keep their previous broad access until the role is
     * edited with granular permissions. Once any granular sibling exists for a
     * legacy umbrella, exact feature permissions become authoritative.
     */
    public static function allows(User $user, string $permission): bool
    {
        $meta = self::permissions()[$permission] ?? null;

        if (! $meta) {
            return false;
        }

        $context = app(TenantContext::class);
        $role = $context->role()->value;

        $custom = WorkspacePermissions::custom(
            $user->id,
            $context->id(),
        );

        return self::allowsForRole(
            $role,
            $custom
                ? ($custom->permissions ?? [])
                : null,
            $permission,
        );
    }

    public static function authorize(User $user, string $permission): void
    {
        abort_unless(self::allows($user, $permission), 403);
    }

    /**
     * Enforce a mapped feature permission for requests that run inside a
     * resolved workspace. Unmapped routes continue using their existing
     * policy/authorization checks.
     */
    public static function authorizeRequest(Request $request): void
    {
        $permission = self::resolveRequestPermission($request);

        if (! $permission || ! $request->user()) {
            return;
        }

        self::authorize($request->user(), $permission);
    }

    public static function resolveRequestPermission(Request $request): ?string
    {
        return app(RequestPermissionResolver::class)->resolveRequestPermission($request);
    }

    /**
     * Server-side page gate: the permissions of which at least one must be held to open an /app page.
     *
     * The navigation hides pages the user cannot use, but hiding is not protection: anyone can type the URL. The first
     * matching pattern wins, so specific paths come before their parents. Pages that are not listed stay open to any
     * workspace member (their data endpoints still enforce their own rules).
     *
     * @return array<string, list<string>>
     */
    public static function pagePermissionRules(): array
    {
        return app(RequestPermissionResolver::class)->pagePermissionRules();
    }

    /**
     * @return list<string>
     */
    public static function resolvePagePermissions(string $path): array
    {
        return app(RequestPermissionResolver::class)->resolvePagePermissions($path);
    }
}
