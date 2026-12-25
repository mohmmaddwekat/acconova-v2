<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\SavePlatformPromotionRequest;
use App\Models\PlatformPromotion;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformPromotionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Promotions', [
            'adminEmail' => (string) $request->user()->email,
            'promotions' => PlatformPromotion::query()->withCount(['liveRedemptions as used_count'])->latest('id')->get()
                ->map(fn (PlatformPromotion $promotion): array => $this->row($promotion))->all(),
            'plans' => collect((array) config('billing.plans', []))
                ->map(fn ($plan, $key): array => ['key' => (string) $key, 'name' => (string) data_get($plan, 'name', $key)])->values()->all(),
        ]);
    }

    public function store(SavePlatformPromotionRequest $request): JsonResponse
    {
        $promotion = PlatformPromotion::query()->create($request->promotion());

        PlatformAudit::record('promotion.created', $promotion->code);

        return response()->json(['ok' => true, 'promotion' => $this->row($promotion->loadCount(['liveRedemptions as used_count']))], 201);
    }

    public function update(SavePlatformPromotionRequest $request, PlatformPromotion $promotion): JsonResponse
    {
        $promotion->update($request->promotion());

        PlatformAudit::record('promotion.updated', $promotion->code);

        return response()->json(['ok' => true, 'promotion' => $this->row($promotion->loadCount(['liveRedemptions as used_count']))]);
    }

    /**
     * A promotion that was already used is only switched off; an unused one is deleted.
     */
    public function destroy(PlatformPromotion $promotion): JsonResponse
    {
        if ($promotion->redemptions()->exists()) {
            $promotion->update(['active' => false]);
            PlatformAudit::record('promotion.disabled', $promotion->code);

            return response()->json(['ok' => true, 'deleted' => false]);
        }

        $promotion->delete();
        PlatformAudit::record('promotion.deleted', $promotion->code);

        return response()->json(['ok' => true, 'deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PlatformPromotion $promotion): array
    {
        return [
            'id' => $promotion->id,
            'code' => $promotion->code,
            'name' => $promotion->name,
            'type' => $promotion->type,
            'value' => (int) $promotion->value,
            'currency' => $promotion->currency,
            'plan_keys' => $promotion->plan_keys ?? [],
            'billing_interval' => $promotion->billing_interval,
            'starts_at' => $promotion->starts_at?->toIso8601String(),
            'ends_at' => $promotion->ends_at?->toIso8601String(),
            'max_redemptions' => $promotion->max_redemptions,
            'active' => (bool) $promotion->active,
            'notes' => $promotion->notes,
            'used_count' => (int) ($promotion->used_count ?? 0),
        ];
    }
}
