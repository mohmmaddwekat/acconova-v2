<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\ConfigureContractRemindersRequest;
use App\Http\Requests\Procurement\ContractRequest;
use App\Services\Procurement\ContractReminderSettings;
use Illuminate\Http\JsonResponse;

final class ContractReminderController extends Controller
{
    public function settings(ContractRequest $request, ContractReminderSettings $settings): JsonResponse
    {
        return response()->json($settings->forUser($request->user()))->header('Cache-Control', 'private, no-store');
    }

    public function configure(ConfigureContractRemindersRequest $request, ContractReminderSettings $settings): JsonResponse
    {
        $settings->save($request->user(), $request->validated());

        return response()->json($settings->forUser($request->user()))->header('Cache-Control', 'private, no-store');
    }
}
