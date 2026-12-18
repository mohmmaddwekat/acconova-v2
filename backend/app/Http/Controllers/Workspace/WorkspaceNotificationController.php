<?php

namespace App\Http\Controllers\Workspace;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\WorkspaceNotificationResource;
use App\Models\WorkspaceNotification;
use App\Services\Notifications\ContractReminders;
use App\Services\Notifications\NotificationCenter;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class WorkspaceNotificationController extends Controller
{
    private function query(Request $request): Builder
    {
        $query = WorkspaceNotification::query()->where('user_id', $request->user()->id);
        $custom = WorkspacePermissions::custom($request->user()->id, app(TenantContext::class)->id());
        $preference = WorkspaceFeaturePermissions::allows($request->user(), 'finance.contracts.view')
            ? app(ContractReminders::class)->preference(app(TenantContext::class)->id(), $request->user()->id) : null;
        $procurement = (bool) ($preference?->enabled ?? false);
        if (! $procurement) {
            $query->where('category', '!=', ContractReminders::CATEGORY);
        } else {
            $query->where(function (Builder $query) use ($preference): void {
                $query->where('category', '!=', ContractReminders::CATEGORY)
                    ->orWhere(function (Builder $query) use ($preference): void {
                        $query->where('category', ContractReminders::CATEGORY)
                            ->where(function (Builder $query) use ($preference): void {
                                $query->where('event_key', 'like', 'proc-contract:'.$preference->membership_id.':%')
                                    ->orWhere('event_key', 'like', 'proc-obligation:'.$preference->membership_id.':%');
                            });
                    });
            });
        }
        if ($custom) {
            $categories = ['messages', 'product'];
            if ($procurement) {
                $categories[] = ContractReminders::CATEGORY;
            }
            $permissions = $custom->permissions;

            if (in_array('inventory.view', $permissions, true)) {
                $categories[] = 'stock';
            }

            if (
                in_array('payments.view', $permissions, true)
                || in_array('finance.cash.view', $permissions, true)
                || in_array('finance.sales.view', $permissions, true)
                || in_array('finance.purchases.view', $permissions, true)
            ) {
                $categories[] = 'payments';
                $categories[] = 'activity';
            }

            if (
                in_array('products.view', $permissions, true)
                || in_array('parties.view', $permissions, true)
            ) {
                $categories[] = 'activity';
            }

            $query->whereIn(
                'category',
                array_values(array_unique($categories)),
            );
        } elseif (app(TenantContext::class)->role() === OrganizationRole::Employee) {
            $categories = ['stock', 'messages', 'product'];
            if ($procurement) {
                $categories[] = ContractReminders::CATEGORY;
            }
            $query->whereIn('category', $categories);
        }

        return $query;
    }

    public function index(Request $request, NotificationCenter $center): AnonymousResourceCollection
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'unread' => ['sometimes', 'boolean'],
            'category' => ['nullable', Rule::in(['stock', 'payments', 'activity', 'messages', 'product', ContractReminders::CATEGORY])]]);
        $center->syncDue(app(TenantContext::class)->id());

        return WorkspaceNotificationResource::collection($this->query($request)
            ->when($data['unread'] ?? false, fn (Builder $query): Builder => $query->whereNull('read_at'))
            ->when($data['category'] ?? null, fn (Builder $query, string $category): Builder => $query->where('category', $category))
            ->latest('id')->paginate($data['per_page'] ?? 25));
    }

    public function digest(
        Request $request,
        NotificationCenter $center,
    ): JsonResponse {
        $center->syncDue(
            app(TenantContext::class)->id(),
        );

        $items = $this->query($request)
            ->whereNull('read_at')
            ->latest('id')
            ->limit(500)
            ->get();

        $groups = $items
            ->groupBy('category')
            ->map(
                function (
                    $rows,
                    $category,
                ): array {
                    $kinds = $rows
                        ->groupBy('kind')
                        ->map(
                            fn ($kindRows, $kind): array => [
                                'kind' => $kind,
                                'count' => $kindRows->count(),
                            ],
                        )
                        ->sortByDesc('count')
                        ->values();

                    $latest = $rows
                        ->take(3)
                        ->map(
                            fn (WorkspaceNotification $notice): array => [
                                'id' => $notice->id,
                                'kind' => $notice->kind,
                                'data' => $notice->data,
                                'url' => $notice->url,
                                'created_at' => $notice->created_at
                                    ->toIso8601String(),
                            ],
                        )
                        ->values();

                    return [
                        'category' => $category,
                        'count' => $rows->count(),
                        'kinds' => $kinds,
                        'latest' => $latest,
                    ];
                },
            )
            ->sortByDesc('count')
            ->values();

        return response()->json([
            'data' => [
                'total_unread' => $items->count(),
                'groups' => $groups,
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function count(Request $request, NotificationCenter $center): JsonResponse
    {
        $center->syncDue(app(TenantContext::class)->id());

        $query = $this->query($request)->whereNull('read_at');

        return response()->json(['count' => (clone $query)->count(), 'latest_id' => $query->max('id')]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $item = $this->query($request)->findOrFail($notification);
        if ($item->read_at === null) {
            $item->update(['read_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->query($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
