<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Http\Requests\AI\AiUsageRequest;
use App\Services\AI\AiUsageService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

class AiUsageController extends Controller
{
    /**
     * Assistant usage for the current month: the signed-in user's own usage
     * always, workspace totals only for assistant administrators.
     */
    public function __invoke(AiUsageRequest $request, AiUsageService $usage): JsonResponse
    {
        return response()->json(['data' => $usage->forUser(
            $request->user(),
            app(TenantContext::class)->organization(),
            $request->validated('conversation'),
        )]);
    }
}
