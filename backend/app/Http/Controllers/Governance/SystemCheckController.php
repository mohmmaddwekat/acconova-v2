<?php

namespace App\Http\Controllers\Governance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governance\SystemCheckRequest;
use App\Services\Governance\SystemHealthCheck;
use Illuminate\Http\JsonResponse;

/**
 * A quick self-check that the workspace's setup is complete.
 */
class SystemCheckController extends Controller
{
    public function __invoke(SystemCheckRequest $request, SystemHealthCheck $health): JsonResponse
    {
        return response()->json(['data' => $health->run()]);
    }
}
