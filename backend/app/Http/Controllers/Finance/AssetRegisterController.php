<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Period\ManageAccountingPeriodRequest;
use App\Http\Requests\Finance\Period\PostDepreciationRequest;
use App\Http\Requests\Finance\Period\RegisterAssetRequest;
use App\Services\Finance\AssetRegister;
use Illuminate\Http\JsonResponse;

class AssetRegisterController extends Controller
{
    public function index(ManageAccountingPeriodRequest $request, AssetRegister $assets): JsonResponse
    {
        $input = $request->validate(['through' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => $assets->schedule($input['through'])]);
    }

    public function store(RegisterAssetRequest $request, AssetRegister $assets): JsonResponse
    {
        $assets->register($request->validated(), $request->user()->id);

        return response()->json(['saved' => true], 201);
    }

    public function post(PostDepreciationRequest $request, AssetRegister $assets): JsonResponse
    {
        $assets->post($request->validated('through'), $request->user()->id);

        return response()->json(['data' => $assets->schedule($request->validated('through'))]);
    }
}
