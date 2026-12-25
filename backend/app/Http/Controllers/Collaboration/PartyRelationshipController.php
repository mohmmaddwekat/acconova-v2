<?php

namespace App\Http\Controllers\Collaboration;

use App\Actions\Collaboration\LinkPartyRelationship;
use App\Actions\Collaboration\UnlinkPartyRelationship;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collaboration\AddPartyRelationshipRequest;
use App\Http\Requests\Collaboration\ManageRecordCollaborationRequest;
use App\Http\Requests\Collaboration\RecordCollaborationRequest;
use App\Http\Resources\RelatedPartyOptionResource;
use App\Queries\Collaboration\RecordCollaborationQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Person-to-company links on a party record.
 */
class PartyRelationshipController extends Controller
{
    public function options(RecordCollaborationRequest $request, RecordCollaborationQuery $query): AnonymousResourceCollection
    {
        return RelatedPartyOptionResource::collection(
            $query->relationshipCandidates($request->party(), trim((string) $request->query('search', ''))),
        );
    }

    public function store(AddPartyRelationshipRequest $request, LinkPartyRelationship $action): JsonResponse
    {
        $action->execute($request->party(), $request->validated());

        return response()->json(['ok' => true], 201);
    }

    public function destroy(ManageRecordCollaborationRequest $request, UnlinkPartyRelationship $action): JsonResponse
    {
        $action->execute($request->party(), (int) $request->route('relationship'));

        return response()->json(['ok' => true]);
    }
}
