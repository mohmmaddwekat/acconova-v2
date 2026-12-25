<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Http\Resources\SmartImportProgressResource;
use App\Queries\AI\SmartImportDraftQuery;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Http\Request;

class SmartImportProgressController extends Controller
{
    /**
     * Report how many rows of a draft's commit have been processed.
     */
    public function __invoke(Request $request, int $draft, SmartImportDraftQuery $query): SmartImportProgressResource
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'ai.assistant.use');

        return new SmartImportProgressResource($query->withProgress($query->ownedBy($request->user(), $draft)));
    }
}
