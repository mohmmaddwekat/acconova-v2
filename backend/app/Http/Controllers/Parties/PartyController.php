<?php

namespace App\Http\Controllers\Parties;

use App\Actions\Parties\CreateParty;
use App\Actions\Parties\DeleteParty;
use App\Actions\Parties\RestoreParty;
use App\Actions\Parties\UpdateParty;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeletePartyRequest;
use App\Http\Requests\IndexPartyRequest;
use App\Http\Requests\RestorePartyRequest;
use App\Http\Requests\ShowPartyRequest;
use App\Http\Requests\StorePartyRequest;
use App\Http\Requests\UpdatePartyNotesRequest;
use App\Http\Requests\UpdatePartyRequest;
use App\Http\Resources\PartyResource;
use App\Models\Party;
use App\Services\Collaboration\MentionNotifier;
use App\Services\Parties\PartyListing;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PartyController extends Controller
{
    /**
     * A searchable, paginated party list for the active tenant.
     */
    public function index(IndexPartyRequest $request, PartyListing $listing): AnonymousResourceCollection
    {
        return PartyResource::collection($listing->page($request->user(), $request->validated()));
    }

    /**
     * Workspace-wide balance totals and tab counts for the party index.
     */
    public function overview(IndexPartyRequest $request, PartyListing $listing): JsonResponse
    {
        return response()->json(['data' => $listing->overview($request->user())]);
    }

    public function show(ShowPartyRequest $request): JsonResponse
    {
        return (new PartyResource($request->party()))->response();
    }

    public function store(StorePartyRequest $request, CreateParty $createParty): JsonResponse
    {
        return (new PartyResource($createParty->execute($request->validated())))->response()->setStatusCode(201);
    }

    /**
     * Update a party and optionally synchronize its roles. Mentions in changed notes are notified.
     */
    public function update(UpdatePartyRequest $request, UpdateParty $updateParty, MentionNotifier $mentions, TenantContext $tenant): JsonResponse
    {
        $party = $updateParty->execute($request->party(), $request->validated());

        if ($request->has('notes')) {
            $this->notifyMentions($mentions, $tenant, $request, $party);
        }

        return (new PartyResource($party))->response();
    }

    /**
     * Update internal notes through the normal update action so the PartyUpdated event stays consistent.
     */
    public function updateNotes(UpdatePartyNotesRequest $request, UpdateParty $updateParty, MentionNotifier $mentions, TenantContext $tenant): JsonResponse
    {
        $party = $updateParty->execute($request->party(), $request->validated());

        $this->notifyMentions($mentions, $tenant, $request, $party);

        return (new PartyResource($party))->response();
    }

    /**
     * Archive a party while keeping its history.
     */
    public function destroy(DeletePartyRequest $request, DeleteParty $deleteParty): Response
    {
        $deleteParty->execute($request->party());

        return response()->noContent();
    }

    public function restore(RestorePartyRequest $request, RestoreParty $restoreParty): JsonResponse
    {
        return (new PartyResource($restoreParty->execute($request->party())))->response();
    }

    private function notifyMentions(MentionNotifier $mentions, TenantContext $tenant, UpdatePartyRequest|UpdatePartyNotesRequest $request, Party $party): void
    {
        $mentions->notify(
            $tenant->id(),
            $request->user(),
            (string) ($request->validated()['notes'] ?? ''),
            'party-notes:'.$party->id.':'.$party->updated_at?->getTimestamp(),
            '/app/parties?focus='.$party->id,
        );
    }
}
