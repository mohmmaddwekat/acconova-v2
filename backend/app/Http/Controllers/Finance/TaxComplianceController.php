<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\CreateGovernmentObligation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Tax\SaveTaxRuleRequest;
use App\Http\Requests\Finance\Tax\StoreGovernmentObligationRequest;
use App\Http\Requests\Finance\Tax\ViewTaxesRequest;
use App\Http\Resources\GovernmentObligationResource;
use App\Http\Resources\TaxRuleResource;
use App\Models\TaxRule;
use App\Queries\Finance\TaxComplianceQuery;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * Tax rules and the government payments that are due.
 */
class TaxComplianceController extends Controller
{
    public function index(ViewTaxesRequest $request, TaxComplianceQuery $taxes, TenantContext $tenant): JsonResponse
    {
        return response()->json([
            'currency' => $tenant->organization()->preferences['currency'] ?? 'ILS',
            'rules' => TaxRuleResource::collection($taxes->rules())->resolve($request),
            'obligations' => GovernmentObligationResource::collection($taxes->obligations())->resolve($request),
        ]);
    }

    public function storeRule(SaveTaxRuleRequest $request): JsonResponse
    {
        $rule = TaxRule::create($request->validated());

        return response()->json(['data' => (new TaxRuleResource($rule))->resolve($request)], 201);
    }

    public function updateRule(SaveTaxRuleRequest $request): JsonResponse
    {
        $rule = $request->taxRule();
        $rule->update($request->validated());

        return response()->json(['data' => (new TaxRuleResource($rule->fresh()))->resolve($request)]);
    }

    public function storeObligation(StoreGovernmentObligationRequest $request, CreateGovernmentObligation $action): JsonResponse
    {
        $obligation = $action->execute($request->user(), $request->validated());

        return response()->json(['data' => (new GovernmentObligationResource($obligation))->resolve($request)], 201);
    }
}
