<?php

namespace App\Http\Controllers\Mcp;

use App\Actions\Mcp\CreateMcpOAuthConnection;
use App\Actions\Mcp\RevokeMcpOAuthConnection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mcp\StoreMcpOAuthConnectionRequest;
use App\Queries\Mcp\McpOAuthConnectionQuery;
use Illuminate\Http\JsonResponse;

final class McpOAuthConnectionController extends Controller
{
    public function index(McpOAuthConnectionQuery $connections): JsonResponse
    {
        return response()->json([
            'oauth_enabled' => true,
            'authorization_server' => url('/'),
            'connections' => $connections->list(),
        ]);
    }

    public function store(StoreMcpOAuthConnectionRequest $request, CreateMcpOAuthConnection $action): JsonResponse
    {
        $created = $action->execute($request->user(), $request->validated());

        return response()->json([
            'id' => $created['id'],
            'endpoint_url' => url('/mcp/oauth/'.$created['public_id']),
            'warning' => 'OAuth clients still require explicit authorization by this AccoNova user.',
        ], 201);
    }

    public function destroy(int $connection, RevokeMcpOAuthConnection $action): JsonResponse
    {
        $action->execute($connection);

        return response()->json(['ok' => true]);
    }
}
