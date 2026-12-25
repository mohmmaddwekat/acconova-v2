<?php

namespace App\Http\Controllers\Collections;

use App\Http\Controllers\Controller;
use App\Http\Requests\Collections\ActOnCollectionsRequest;
use App\Http\Requests\Collections\UpdateCollectionRuleRequest;
use App\Http\Requests\Collections\ViewCollectionsRequest;
use App\Http\Resources\CollectionContactResource;
use App\Http\Resources\CollectionRuleResource;
use App\Models\CollectionAlert;
use App\Models\Party;
use App\Queries\Collections\CollectionContactsQuery;
use App\Services\Collections\CollectionAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The collections follow-up queue, its alert rules and the contact log.
 * Viewing needs collections and sales visibility; recording contacts or
 * snoozing needs promise management; changing rules needs sales management.
 * Input is validated by CollectionAlertService, which the chat tools share.
 */
class CollectionFollowUpController extends Controller
{
    public function index(ViewCollectionsRequest $request, CollectionAlertService $service): JsonResponse
    {
        if ($request->boolean('refresh')) {
            $service->evaluate();
        } else {
            $service->evaluateIfStale();
        }

        return response()->json([
            'data' => $service->followUps(),
            'meta' => ['outbound_messages' => 'never_automatic'],
        ]);
    }

    public function rules(ViewCollectionsRequest $request, CollectionAlertService $service): AnonymousResourceCollection
    {
        return CollectionRuleResource::collection($service->rules()->values());
    }

    public function updateRule(UpdateCollectionRuleRequest $request, string $kind, CollectionAlertService $service): CollectionRuleResource
    {
        return new CollectionRuleResource($service->updateRule($kind, $request->ruleInput()));
    }

    public function contacts(ViewCollectionsRequest $request, int $party, CollectionContactsQuery $query): AnonymousResourceCollection
    {
        return CollectionContactResource::collection($query->recentFor(Party::withTrashed()->findOrFail($party)));
    }

    public function logContact(ActOnCollectionsRequest $request, int $party, CollectionAlertService $service): JsonResponse
    {
        $record = Party::withTrashed()->findOrFail($party);

        $contact = $service->logContact($record, $request->only(['channel', 'outcome', 'note', 'contacted_at', 'next_contact_on']), $request->user());

        return response()->json(['data' => ['id' => $contact->id]], 201);
    }

    public function snooze(ActOnCollectionsRequest $request, int $alert, CollectionAlertService $service): JsonResponse
    {
        $updated = $service->snooze(CollectionAlert::query()->findOrFail($alert), (string) $request->input('until'));

        return response()->json(['data' => ['id' => $updated->id, 'status' => $updated->status, 'snoozed_until' => $updated->snoozed_until?->toDateString()]]);
    }

    public function resolve(ActOnCollectionsRequest $request, int $alert, CollectionAlertService $service): JsonResponse
    {
        $updated = $service->resolve(CollectionAlert::query()->findOrFail($alert));

        return response()->json(['data' => ['id' => $updated->id, 'status' => $updated->status]]);
    }
}
