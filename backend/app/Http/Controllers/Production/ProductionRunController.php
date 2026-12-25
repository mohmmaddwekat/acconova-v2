<?php

namespace App\Http\Controllers\Production;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteProductionRunRequest;
use App\Http\Requests\ListProductionRunsRequest;
use App\Http\Requests\PostProductionRunRequest;
use App\Http\Requests\QuickProductionRunRequest;
use App\Http\Requests\ReverseProductionRunRequest;
use App\Http\Requests\SaveProductionRunRequest;
use App\Http\Requests\ViewProductionRunsRequest;
use App\Http\Resources\ProductionRunResource;
use App\Models\ProductionRun;
use App\Queries\Production\ProductionRunQuery;
use App\Services\Production\ProductionRunService;
use App\Services\Production\QuickProductionEntryService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ProductionRunController extends Controller
{
    /**
     * Return searchable Production Run history.
     */
    public function index(ListProductionRunsRequest $request, ProductionRunQuery $runs): AnonymousResourceCollection
    {
        return ProductionRunResource::collection($runs->search($request->validated()));
    }

    /**
     * Production runs that look duplicated: single-product runs on the same
     * day with the same product and quantity. The oldest of each group is kept
     * as the original; the others are the candidates to remove or reverse.
     */
    public function duplicates(ViewProductionRunsRequest $request, ProductionRunQuery $runs): JsonResponse
    {
        return response()->json(['data' => $runs->duplicates()]);
    }

    /**
     * Create one Production Draft.
     */
    public function store(
        SaveProductionRunRequest $request,
        ProductionRunService $service,
    ): JsonResponse {
        return (
            new ProductionRunResource(
                $service->createDraft(
                    $request->validated(),
                    $request->user()->id,
                ),
            )
        )
            ->response()
            ->setStatusCode(
                Response::HTTP_CREATED,
            );
    }

    /**
     * Create one Production Run per row from each Product's active Recipe.
     *
     * Posting needs an operational management role; other members get drafts.
     */
    public function quick(
        QuickProductionRunRequest $request,
        QuickProductionEntryService $quick,
    ): JsonResponse {
        $data = $request->validated();

        $canPost = in_array(
            app(TenantContext::class)->role(),
            [OrganizationRole::Owner, OrganizationRole::Admin, OrganizationRole::Manager],
            true,
        );

        $results = $quick->enter(
            $data['rows'],
            (int) $data['warehouse_id'],
            $canPost && (bool) ($data['post'] ?? false),
            $request->user()->id,
        );

        return response()->json(['data' => $results], Response::HTTP_CREATED);
    }

    /**
     * Return one Production Run.
     */
    public function show(ViewProductionRunsRequest $request, string $run, ProductionRunQuery $runs): ProductionRunResource
    {
        return new ProductionRunResource($runs->find($run));
    }

    /**
     * Replace an editable Draft.
     */
    public function update(
        SaveProductionRunRequest $request,
        ProductionRunService $service,
        string $run,
    ): ProductionRunResource {
        return new ProductionRunResource(
            $service->updateDraft(
                ProductionRun::query()
                    ->findOrFail(
                        $run,
                    ),
                $request->validated(),
            ),
        );
    }

    /**
     * Return Recipe-vs-Actual comparison and aggregate stock availability.
     */
    public function preview(
        ViewProductionRunsRequest $request,
        string $run,
        ProductionRunService $service,
    ): JsonResponse {

        return response()->json([
            'data' => $service->preview(
                ProductionRun::query()
                    ->findOrFail(
                        $run,
                    ),
            ),
        ]);
    }

    /**
     * Soft-delete an unposted Draft.
     */
    public function destroy(
        DeleteProductionRunRequest $request,
        ProductionRunService $service,
        string $run,
    ): Response {
        $service->deleteDraft(
            ProductionRun::query()
                ->findOrFail(
                    $run,
                ),
            (int) $request->validated(
                'expected_revision',
            ),
        );

        return response()->noContent();
    }

    /**
     * Restore one archived Production Draft.
     */
    public function restore(
        string $run,
        ProductionRunService $service,
    ): ProductionRunResource {
        return new ProductionRunResource(
            $service->restoreDraft((int) $run),
        );
    }

    /**
     * Permanently delete one archived Production Draft.
     */
    public function forceDestroy(
        DeleteProductionRunRequest $request,
        ProductionRunService $service,
        string $run,
    ): Response {
        $service->forceDeleteDraft(
            (int) $run,
            (int) $request->validated('expected_revision'),
        );

        return response()->noContent();
    }

    /**
     * Post authoritative actual consumption to Inventory.
     */
    public function post(
        PostProductionRunRequest $request,
        ProductionRunService $service,
        string $run,
    ): ProductionRunResource {
        return new ProductionRunResource(
            $service->post(
                ProductionRun::query()
                    ->findOrFail(
                        $run,
                    ),
                (int) $request->validated(
                    'expected_revision',
                ),
                $request->user()->id,
            ),
        );
    }

    /**
     * Reverse all remaining outputs in one Production Run.
     */
    public function reverse(
        ReverseProductionRunRequest $request,
        ProductionRunService $service,
        string $run,
    ): ProductionRunResource {
        $data =
            $request->validated();

        return new ProductionRunResource(
            $service->reverseRun(
                ProductionRun::query()
                    ->findOrFail(
                        $run,
                    ),
                (int) $data['expected_revision'],
                $data['reason'],
                $request->user()->id,
            ),
        );
    }

    /**
     * Reverse one incorrect Product without rewriting other outputs.
     */
    public function reverseOutput(
        ReverseProductionRunRequest $request,
        ProductionRunService $service,
        string $run,
        string $output,
    ): ProductionRunResource {
        $data =
            $request->validated();

        return new ProductionRunResource(
            $service->reverseOutput(
                ProductionRun::query()
                    ->findOrFail(
                        $run,
                    ),
                (int) $output,
                (int) $data['expected_revision'],
                $data['reason'],
                $request->user()->id,
            ),
        );
    }
}
