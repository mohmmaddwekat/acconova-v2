<?php

namespace App\Http\Controllers\Mcp;

use App\Actions\Mcp\DeleteMcpWorkspaceRecord;
use App\Actions\Mcp\RunMcpWorkflow;
use App\Actions\Mcp\SaveMcpConnection;
use App\Actions\Mcp\SaveMcpCustomTool;
use App\Actions\Mcp\SaveMcpWorkflow;
use App\Actions\Mcp\UpdateMcpSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mcp\McpAdminRequest;
use App\Http\Requests\Mcp\McpBusinessDataRequest;
use App\Http\Requests\Mcp\McpSandboxRequest;
use App\Http\Requests\Mcp\SaveMcpConnectionRequest;
use App\Http\Requests\Mcp\SaveMcpCustomToolRequest;
use App\Http\Requests\Mcp\SaveMcpWorkflowRequest;
use App\Http\Requests\Mcp\UpdateMcpSettingsRequest;
use App\Queries\Mcp\McpDashboardQuery;
use App\Services\Mcp\McpExecutor;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The MCP admin screen and its settings, outbound connections, custom tools, workflows and sandbox.
 */
final class McpManagementController extends Controller
{
    public function page(McpBusinessDataRequest $request): Response
    {
        return Inertia::render('Mcp/Index', ['mcpEndpoint' => url('/mcp')]);
    }

    public function dashboard(McpBusinessDataRequest $request, McpDashboardQuery $dashboard): JsonResponse
    {
        return response()->json($dashboard->build(WorkspaceFeaturePermissions::allows($request->user(), 'ai.admin.configure')));
    }

    public function updateSettings(UpdateMcpSettingsRequest $request, UpdateMcpSettings $action): JsonResponse
    {
        $action->execute($request->validated());

        return response()->json(['ok' => true]);
    }

    public function saveConnection(SaveMcpConnectionRequest $request, SaveMcpConnection $action, ?int $connection = null): JsonResponse
    {
        $saved = $action->execute($request->user(), $request->validated(), $connection);

        return response()->json(['ok' => true, 'id' => $saved['id']], $saved['created'] ? 201 : 200);
    }

    public function deleteConnection(McpAdminRequest $request, int $connection, DeleteMcpWorkspaceRecord $action): JsonResponse
    {
        $action->execute(DeleteMcpWorkspaceRecord::CONNECTIONS, $connection);

        return response()->json(['ok' => true]);
    }

    public function saveCustomTool(SaveMcpCustomToolRequest $request, SaveMcpCustomTool $action, ?int $tool = null): JsonResponse
    {
        $saved = $action->execute($request->user(), $request->validated(), $tool);

        return response()->json(['ok' => true, 'id' => $saved['id'], 'tool_name' => 'custom.'.$request->validated('slug')], $saved['created'] ? 201 : 200);
    }

    public function deleteCustomTool(McpAdminRequest $request, int $tool, DeleteMcpWorkspaceRecord $action): JsonResponse
    {
        $action->execute(DeleteMcpWorkspaceRecord::CUSTOM_TOOLS, $tool);

        return response()->json(['ok' => true]);
    }

    public function saveWorkflow(SaveMcpWorkflowRequest $request, SaveMcpWorkflow $action, ?int $workflow = null): JsonResponse
    {
        $saved = $action->execute($request->user(), $request->validated(), $workflow);

        return response()->json(['ok' => true, 'id' => $saved['id']], $saved['created'] ? 201 : 200);
    }

    public function deleteWorkflow(McpAdminRequest $request, int $workflow, DeleteMcpWorkspaceRecord $action): JsonResponse
    {
        $action->execute(DeleteMcpWorkspaceRecord::WORKFLOWS, $workflow);

        return response()->json(['ok' => true]);
    }

    public function runWorkflow(McpBusinessDataRequest $request, int $workflow, RunMcpWorkflow $action): JsonResponse
    {
        return response()->json(['ok' => true, 'results' => $action->execute($request->user(), $workflow)]);
    }

    public function sandbox(McpSandboxRequest $request, McpExecutor $executor): JsonResponse
    {
        $data = $request->validated();

        return response()->json($executor->execute($data['tool'], $data['arguments'] ?? [], $request->user(), null, true));
    }
}
