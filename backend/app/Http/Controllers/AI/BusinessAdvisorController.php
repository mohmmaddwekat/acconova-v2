<?php

namespace App\Http\Controllers\AI;

use App\Actions\AI\AddBusinessAdvisorAction;
use App\Actions\AI\AnalyzeBusinessAdvisor;
use App\Actions\AI\AuditBusinessAdvisorReview;
use App\Actions\AI\ForgetBusinessAdvisorReview;
use App\Actions\AI\UpdateBusinessAdvisorAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\AI\BusinessAdvisorHistoryRequest;
use App\Http\Requests\AI\BusinessAdvisorInputRequest;
use App\Http\Requests\AI\CreateBusinessAdvisorActionRequest;
use App\Http\Requests\AI\UpdateBusinessAdvisorActionRequest;
use App\Http\Resources\BusinessAdvisorResource;
use App\Queries\AI\BusinessAdvisorReviewQuery;
use App\Services\AI\BusinessAdvisorSnapshot;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Http\JsonResponse;

final class BusinessAdvisorController extends Controller
{
    public function evidence(BusinessAdvisorInputRequest $request, BusinessAdvisorSnapshot $snapshot): BusinessAdvisorResource
    {
        [$from, $to] = $request->period();

        return (new BusinessAdvisorResource($snapshot->build($request->user(), $from, $to, $request->validated('focus'))))
            ->additional(['can_save_review' => WorkspaceFeaturePermissions::allows($request->user(), 'ai.business_advisor.history')]);
    }

    public function analyze(BusinessAdvisorInputRequest $request, AnalyzeBusinessAdvisor $action): BusinessAdvisorResource
    {
        [$from, $to] = $request->period();

        return new BusinessAdvisorResource($action->execute($request->user(), $request->validated(), $from, $to));
    }

    public function history(BusinessAdvisorHistoryRequest $request, BusinessAdvisorReviewQuery $reviews): BusinessAdvisorResource
    {
        $history = $reviews->history($request->user());

        return (new BusinessAdvisorResource($history['data']))->additional(['truncated' => $history['truncated']]);
    }

    public function saved(BusinessAdvisorHistoryRequest $request, int $review, BusinessAdvisorReviewQuery $reviews, AuditBusinessAdvisorReview $audit): BusinessAdvisorResource
    {
        [, $payload] = $reviews->open($request->user(), $review);
        $audit->execute($request->user(), $review, 'opened');

        return new BusinessAdvisorResource([...$payload, 'review_id' => $review]);
    }

    public function createAction(CreateBusinessAdvisorActionRequest $request, int $review, AddBusinessAdvisorAction $action): JsonResponse
    {
        return (new BusinessAdvisorResource($action->execute($request->user(), $review, $request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function updateAction(UpdateBusinessAdvisorActionRequest $request, int $review, string $action, UpdateBusinessAdvisorAction $update): BusinessAdvisorResource
    {
        return new BusinessAdvisorResource($update->execute($request->user(), $review, $action, $request->validated()));
    }

    public function forget(BusinessAdvisorHistoryRequest $request, int $review, ForgetBusinessAdvisorReview $action): JsonResponse
    {
        $action->execute($request->user(), $review);

        return response()->json(['deleted' => true]);
    }
}
