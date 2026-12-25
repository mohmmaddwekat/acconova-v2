<?php

namespace App\Http\Controllers\Mcp;

use App\Actions\Mcp\CreateMcpToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mcp\CreateMcpTokenRequest;
use App\Http\Requests\Mcp\McpAdminRequest;
use App\Services\Mcp\McpRowPresenter;
use App\Services\Mcp\McpTokenService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

final class McpTokenController extends Controller
{
    public function store(CreateMcpTokenRequest $request, CreateMcpToken $action, McpRowPresenter $presenter): JsonResponse
    {
        $created = $action->execute($request->user(), $request->validated());

        return response()->json([
            'token' => $created['token'],
            'record' => $presenter->token($created['record']),
            'warning' => 'This token is shown once. Store it securely.',
        ], 201);
    }

    public function destroy(McpAdminRequest $request, int $token, TenantContext $context, McpTokenService $tokens): JsonResponse
    {
        abort_unless($tokens->revoke($context->id(), $token), 404);

        return response()->json(['ok' => true]);
    }
}
