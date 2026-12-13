<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformRelease;
use App\Services\Platform\PlatformAudit;
use App\Services\Platform\PlatformReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformReleaseController extends Controller
{
    public function __construct(private readonly PlatformReleaseService $releases) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Releases', [
            'adminEmail' => (string) $request->user()->email,
            'releases' => PlatformRelease::query()->latest('id')->get()->map(fn (PlatformRelease $release): array => $this->row($release))->all(),
            'plans' => collect((array) config('billing.plans', []))
                ->map(fn ($plan, $key): array => ['key' => (string) $key, 'name' => (string) data_get($plan, 'name', $key)])
                ->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $release = PlatformRelease::query()->create($this->validated($request));
        $this->releases->deliver($release);

        PlatformAudit::record('release.created', $release->title_en, ['status' => $release->status, 'notified' => $release->notified_count]);

        return response()->json(['ok' => true, 'release' => $this->row($release->refresh())], 201);
    }

    public function update(Request $request, PlatformRelease $release): JsonResponse
    {
        $release->fill($this->validated($request))->save();
        $this->releases->deliver($release);

        PlatformAudit::record('release.updated', $release->title_en);

        return response()->json(['ok' => true, 'release' => $this->row($release->refresh())]);
    }

    public function publish(PlatformRelease $release): JsonResponse
    {
        abort_if($release->status === 'released', 422, 'This release is already published.');

        $this->releases->publish($release);

        PlatformAudit::record('release.published', $release->title_en, ['notified' => $release->notified_count]);

        return response()->json(['ok' => true, 'release' => $this->row($release->refresh())]);
    }

    public function destroy(PlatformRelease $release): JsonResponse
    {
        $release->delete();

        PlatformAudit::record('release.deleted', $release->title_en);

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title_ar' => ['required', 'string', 'max:140'],
            'title_en' => ['required', 'string', 'max:140'],
            'body_ar' => ['nullable', 'string', 'max:1000'],
            'body_en' => ['nullable', 'string', 'max:1000'],
            'link_url' => ['nullable', 'string', 'max:255', 'regex:/^\/[^\s]*$/'],
            'feature_path' => ['nullable', 'string', 'max:120', 'regex:/^\/[^\s]*$/'],
            'status' => ['required', Rule::in(PlatformRelease::STATUSES)],
            'delivery' => ['required', Rule::in(PlatformRelease::DELIVERIES)],
            'audience_type' => ['required', Rule::in(['all', 'plans'])],
            'plan_keys' => ['nullable', 'array', 'required_if:audience_type,plans'],
            'plan_keys.*' => ['string', Rule::in(array_keys((array) config('billing.plans', [])))],
            'release_at' => ['nullable', 'date'],
            'new_days' => ['required', 'integer', 'min:1', 'max:365'],
            'banner_days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);

        $data['plan_keys'] = $data['audience_type'] === 'plans' ? array_values($data['plan_keys'] ?? []) : null;

        return $data;
    }

    /** @return array<string, mixed> */
    private function row(PlatformRelease $release): array
    {
        return [
            'id' => $release->id,
            'title_ar' => $release->title_ar,
            'title_en' => $release->title_en,
            'body_ar' => $release->body_ar,
            'body_en' => $release->body_en,
            'link_url' => $release->link_url,
            'feature_path' => $release->feature_path,
            'status' => $release->status,
            'delivery' => $release->delivery,
            'audience_type' => $release->audience_type,
            'plan_keys' => $release->plan_keys ?? [],
            'release_at' => $release->release_at?->toIso8601String(),
            'released_at' => $release->released_at?->toIso8601String(),
            'new_days' => (int) $release->new_days,
            'banner_days' => (int) $release->banner_days,
            'new_until' => $release->new_until?->toIso8601String(),
            'banner_until' => $release->banner_until?->toIso8601String(),
            'notified_count' => (int) $release->notified_count,
        ];
    }
}
