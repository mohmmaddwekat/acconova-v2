<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\IssueDispatchCertificate;
use App\Actions\Finance\UpdateDispatchCertificate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Dispatch\IssueDispatchCertificateRequest;
use App\Http\Requests\Finance\Dispatch\UpdateDispatchCertificateRequest;
use App\Http\Resources\DispatchCertificateResource;
use App\Models\DispatchCertificate;
use App\Services\Finance\DispatchCertificateLines;
use Illuminate\Http\JsonResponse;

class DispatchCertificateController extends Controller
{
    /** The latest certificates, newest first. */
    public function index(DispatchCertificateLines $certificateLines): JsonResponse
    {
        return response()->json([
            'data' => DispatchCertificateResource::collection(DispatchCertificate::query()->latest('id')->limit(200)->get())->resolve(),
            'meta' => ['operator_number' => $certificateLines->settingsOperatorNumber()],
        ]);
    }

    public function store(IssueDispatchCertificateRequest $request, IssueDispatchCertificate $action): JsonResponse
    {
        $certificate = $action->execute($request->user(), $request->validated());

        return response()->json(['data' => (new DispatchCertificateResource($certificate))->resolve()], 201);
    }

    public function update(UpdateDispatchCertificateRequest $request, UpdateDispatchCertificate $action): JsonResponse
    {
        $certificate = $action->execute($request->certificate(), $request->validated());

        return response()->json(['data' => (new DispatchCertificateResource($certificate))->resolve()]);
    }
}
