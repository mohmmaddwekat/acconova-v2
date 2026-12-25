<?php

namespace App\Http\Controllers\AI;

use App\Actions\AI\UpdateAiAutoRecharge;
use App\Http\Controllers\Controller;
use App\Http\Requests\AI\UpdateAiCreditSettingsRequest;
use App\Http\Resources\AiAutoRechargeResource;
use App\Tenancy\TenantContext;

final class AiCreditSettingsController extends Controller
{
    public function update(UpdateAiCreditSettingsRequest $request, UpdateAiAutoRecharge $action): AiAutoRechargeResource
    {
        $organizationId = (int) app(TenantContext::class)->organization()->id;

        return new AiAutoRechargeResource($action->execute($organizationId, $request->validated()));
    }
}
