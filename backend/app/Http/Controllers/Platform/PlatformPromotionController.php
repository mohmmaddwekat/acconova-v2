<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformPromotion;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformPromotionController extends Controller
{
    public function index(Request $request): Response
    {
        $promotions = PlatformPromotion::query()
            ->withCount(['liveRedemptions as used_count'])
            ->latest('id')
            ->get()
            ->map(fn (PlatformPromotion $promotion): array => $this->row($promotion))
            ->all();

        $plans = collect((array) config('billing.plans', []))
            ->map(fn ($plan, $key): array => ['key' => (string) $key, 'name' => (string) data_get($plan, 'name', $key)])
            ->values()
            ->all();

        return Inertia::render('Admin/Promotions', [
            'adminEmail' => (string) $request->user()->email,
            'promotions' => $promotions,
            'plans' => $plans,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $promotion = PlatformPromotion::query()->create($this->validated($request));

        PlatformAudit::record('promotion.created', $promotion->code);

        return response()->json(['ok' => true, 'promotion' => $this->row($promotion->loadCount(['liveRedemptions as used_count']))], 201);
    }

    public function update(Request $request, PlatformPromotion $promotion): JsonResponse
    {
        $promotion->update($this->validated($request, $promotion));

        PlatformAudit::record('promotion.updated', $promotion->code);

        return response()->json(['ok' => true, 'promotion' => $this->row($promotion->loadCount(['liveRedemptions as used_count']))]);
    }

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

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PlatformPromotion $current = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{3,40}$/', Rule::unique('platform_promotions', 'code')->ignore($current?->id)],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(PlatformPromotion::TYPES)],
            'value' => ['required', 'integer', 'min:1', 'max:999999999'],
            'currency' => ['nullable', 'required_if:type,fixed', 'string', 'size:3'],
            'plan_keys' => ['nullable', 'array'],
            'plan_keys.*' => ['string', Rule::in(array_keys((array) config('billing.plans', [])))],
            'billing_interval' => ['nullable', Rule::in(['month', 'year'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($data['type'] === 'percent' && $data['value'] > 100) {
            abort(422, 'A percentage cannot exceed 100.');
        }

        $data['currency'] = $data['type'] === 'fixed' ? strtoupper((string) $data['currency']) : null;
        $data['plan_keys'] = ($data['plan_keys'] ?? []) === [] ? null : array_values($data['plan_keys']);

        return $data;
    }

    /** @return array<string, mixed> */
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
