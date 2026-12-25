<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\UpdateMarketplaceTool;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\EditPlatformMarketplaceRequest;
use App\Http\Requests\Platform\FilePlatformMarketplaceRequest;
use App\Http\Requests\Platform\PreviewGatewayPlatformMarketplaceRequest;
use App\Http\Requests\Platform\PublishPlatformMarketplaceRequest;
use App\Http\Requests\Platform\UpdatePlatformMarketplaceRequest;
use App\Http\Requests\Platform\UploadPlatformMarketplaceRequest;
use App\Models\MarketplaceInstallation;
use App\Models\MarketplaceRelease;
use App\Models\MarketplaceTool;
use App\Queries\Platform\MarketplaceAdminQuery;
use App\Services\Marketplace\MarketplaceInstallService;
use App\Services\Marketplace\MarketplacePreviewService;
use App\Services\Marketplace\MarketplaceReleaseEditor;
use App\Services\Marketplace\MarketplaceReleaseService;
use App\Services\Marketplace\StarterToolPackage;
use App\Services\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PlatformMarketplaceController extends Controller
{
    public function __construct(
        private readonly MarketplaceReleaseService $releases,
        private readonly MarketplaceInstallService $installs,
        private readonly MarketplacePreviewService $previews,
        private readonly MarketplaceReleaseEditor $editor,
        private readonly MarketplaceAdminQuery $screens,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Marketplace', [
            'adminEmail' => (string) $request->user()->email,
            'tools' => $this->screens->toolRows(),
            'pending' => $this->screens->pendingRows(),
            'options' => $this->screens->options(),
        ]);
    }

    public function tool(Request $request, MarketplaceTool $tool): Response
    {
        return Inertia::render('Admin/MarketplaceTool', [
            'adminEmail' => (string) $request->user()->email,
            'tools' => $this->screens->toolRows(),
            'toolId' => $tool->id,
            'options' => $this->screens->options(),
        ]);
    }

    /** The developer handbook: everything a person (or an AI assistant) needs to write a tool that passes review. */
    public function guide(Request $request): Response
    {
        return Inertia::render('Admin/MarketplaceGuide', [
            'adminEmail' => (string) $request->user()->email,
            'placements' => config('marketplace.placements'),
            'positions' => config('marketplace.positions'),
        ]);
    }

    /** A minimal tool that already passes every check, to start a new tool from. */
    public function starter(StarterToolPackage $starter): BinaryFileResponse
    {
        return response()->download($starter->build(), 'acconova-tool-starter.zip')->deleteFileAfterSend(true);
    }

    public function editorPage(Request $request, MarketplaceRelease $release): Response
    {
        return Inertia::render('Admin/MarketplaceEditor', [
            'adminEmail' => (string) $request->user()->email,
            'release' => ['id' => $release->id, 'version' => $release->version, 'tool_id' => $release->marketplace_tool_id, 'tool_name' => $release->tool->name_en],
            'files' => $this->editor->files($release),
        ]);
    }

    /** Upload a ZIP: a new tool, or a new version of the tool given in the path. */
    public function upload(UploadPlatformMarketplaceRequest $request, ?MarketplaceTool $tool = null): JsonResponse
    {
        $request->validated();

        $release = $this->releases->createFromUpload($tool, $request->file('package'));
        $this->releases->runChecks($release);

        PlatformAudit::record('marketplace.uploaded', $release->tool->slug.' v'.$release->version);

        return response()->json(['ok' => true, 'tools' => $this->screens->toolRows(), 'tool_id' => $release->marketplace_tool_id], 201);
    }

    public function update(UpdatePlatformMarketplaceRequest $request, MarketplaceTool $tool, UpdateMarketplaceTool $update): JsonResponse
    {
        $update->execute($tool, $request->validated());

        PlatformAudit::record('marketplace.updated', $tool->slug);

        return response()->json(['ok' => true, 'tools' => $this->screens->toolRows()]);
    }

    /** Workspace picker for restricted tools. */
    public function organizations(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->screens->organizations((string) $request->query('q', ''))]);
    }

    public function check(MarketplaceRelease $release): JsonResponse
    {
        $this->releases->runChecks($release);

        return response()->json(['ok' => true, 'tools' => $this->screens->toolRows()]);
    }

    public function files(MarketplaceRelease $release): JsonResponse
    {
        return response()->json(['files' => $this->editor->files($release)]);
    }

    public function file(FilePlatformMarketplaceRequest $request, MarketplaceRelease $release): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['content' => $this->editor->read($release, $data['path'])]);
    }

    /** Saves edited files as a brand-new draft version and runs its checks. */
    public function edit(EditPlatformMarketplaceRequest $request, MarketplaceRelease $release): JsonResponse
    {
        $data = $request->validated();

        foreach ($data['changes'] as $content) {
            abort_unless($content === null || is_string($content), 422);
        }

        $new = $this->editor->saveAsNewVersion($release, $data['changes'], $data['version'] ?? null);
        $this->releases->runChecks($new);

        PlatformAudit::record('marketplace.edited', $release->tool->slug.' v'.$release->version.' -> v'.$new->version);

        return response()->json(['ok' => true, 'tools' => $this->screens->toolRows(), 'release_id' => $new->id], 201);
    }

    /** Opens a sandboxed preview of a release (demo data only) and records that the admin tried it. */
    public function preview(MarketplaceRelease $release): JsonResponse
    {
        $release->forceFill(['previewed_at' => now()])->save();

        return response()->json(['ok' => true, 'url' => url('/marketplace-preview/'.$this->previews->issueToken($release)).'/', 'tools' => $this->screens->toolRows()]);
    }

    public function previewGateway(PreviewGatewayPlatformMarketplaceRequest $request, MarketplaceRelease $release): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $this->previews->call($release, $data['plan'], $data['capability'], $data['params'] ?? [])]);
    }

    public function approvePermissions(Request $request, MarketplaceRelease $release): JsonResponse
    {
        $this->releases->approvePermissions($release, $request->user());

        return response()->json(['ok' => true, 'tools' => $this->screens->toolRows()]);
    }

    public function approveFunctional(Request $request, MarketplaceRelease $release): JsonResponse
    {
        $this->releases->approveFunctional($release, $request->user());

        return response()->json(['ok' => true, 'tools' => $this->screens->toolRows()]);
    }

    public function publish(PublishPlatformMarketplaceRequest $request, MarketplaceRelease $release): JsonResponse
    {
        $data = $request->validated();

        $this->releases->publish($release, $data['notes']);

        return response()->json(['ok' => true, 'tools' => $this->screens->toolRows()]);
    }

    public function rollback(MarketplaceTool $tool): JsonResponse
    {
        $this->releases->rollback($tool);

        return response()->json(['ok' => true, 'tools' => $this->screens->toolRows()]);
    }

    public function confirmPayment(MarketplaceInstallation $installation): JsonResponse
    {
        $this->installs->confirmPayment($installation);

        return response()->json(['ok' => true, 'pending' => $this->screens->pendingRows()]);
    }

    public function rejectPayment(MarketplaceInstallation $installation): JsonResponse
    {
        $this->installs->rejectPayment($installation);

        return response()->json(['ok' => true, 'pending' => $this->screens->pendingRows()]);
    }
}
