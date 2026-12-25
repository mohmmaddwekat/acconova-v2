<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mcp\McpRpcRequest;
use App\Services\Mcp\McpExecutor;
use App\Services\Mcp\McpPromptCatalog;
use App\Services\Mcp\McpResourceReader;
use App\Services\Mcp\McpToolDirectory;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The MCP JSON-RPC endpoint: dispatches each method and turns failures into JSON-RPC errors.
 */
final class McpProtocolController extends Controller
{
    public function __construct(
        private McpToolDirectory $directory,
        private McpResourceReader $resources,
        private McpPromptCatalog $prompts,
        private McpExecutor $executor,
    ) {}

    public function __invoke(McpRpcRequest $request): JsonResponse
    {
        $payload = $request->validated();
        $id = $payload['id'] ?? null;
        $params = $payload['params'] ?? [];

        try {
            $user = $request->user();
            $token = $request->mcpToken();
            $visible = $this->directory->visibleNames($user, $token);

            $result = match ($payload['method']) {
                'initialize' => $this->initialize(),
                'ping' => (object) [],
                'tools/list' => ['tools' => $this->directory->tools($user, $token)],
                'tools/call' => $this->callTool($params, $request),
                'resources/list' => $this->resources->list($visible),
                'resources/read' => $this->resources->read((string) ($params['uri'] ?? ''), $user, $token, $visible),
                'prompts/list' => $this->prompts->list($visible),
                'prompts/get' => $this->prompts->get((string) ($params['name'] ?? ''), $visible),
                default => throw new \RuntimeException('METHOD_NOT_FOUND'),
            };

            return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
        } catch (HttpExceptionInterface $exception) {
            $code = match ($exception->getStatusCode()) {
                401 => -32001,
                403 => -32003,
                404 => -32004,
                422 => -32602,
                429 => -32029,
                default => -32603,
            };

            if ($exception->getStatusCode() >= 500) {
                report($exception);
            }

            return $this->error($id, $code, $code === -32603 ? 'Internal MCP error.' : ($exception->getMessage() ?: 'MCP request failed.'));
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'METHOD_NOT_FOUND') {
                return $this->error($id, -32601, 'Method not found.');
            }

            report($exception);

            return $this->error($id, -32603, 'Internal MCP error.');
        } catch (\Throwable $exception) {
            report($exception);

            return $this->error($id, -32603, 'Internal MCP error.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function initialize(): array
    {
        return [
            'protocolVersion' => '2025-06-18',
            'capabilities' => [
                'tools' => ['listChanged' => true],
                'resources' => ['subscribe' => false, 'listChanged' => true],
                'prompts' => ['listChanged' => true],
            ],
            'serverInfo' => ['name' => 'AccoNova MCP', 'version' => '1.0.0'],
            'instructions' => 'Use AccoNova tools only within the authenticated workspace and the scopes granted to this MCP token.',
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function callTool(array $params, McpRpcRequest $request): array
    {
        $name = trim((string) ($params['name'] ?? ''));

        if ($name === '') {
            throw new HttpException(422, 'Tool name is required.');
        }

        $result = $this->executor->execute($name, is_array($params['arguments'] ?? null) ? $params['arguments'] : [], $request->user(), $request->mcpToken());

        return [
            'content' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
            'structuredContent' => $result,
            'isError' => false,
        ];
    }

    private function error(mixed $id, int $code, string $message): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
    }
}
