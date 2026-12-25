<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\AddContractObligationRequest;
use App\Http\Requests\Procurement\ArchiveContractAttachmentRequest;
use App\Http\Requests\Procurement\AttachContractFileRequest;
use App\Http\Requests\Procurement\ContractRegisterRequest;
use App\Http\Requests\Procurement\ContractRequest;
use App\Http\Requests\Procurement\ManageContractPolicyRequest;
use App\Http\Requests\Procurement\ResolveContractObligationRequest;
use App\Http\Requests\Procurement\ReviewContractRequest;
use App\Http\Requests\Procurement\SaveContractRequest;
use App\Http\Requests\Procurement\TransitionContractRequest;
use App\Http\Requests\Procurement\ViewContractPolicyHistoryRequest;
use App\Services\Procurement\ContractWorkflow;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ContractController extends Controller
{
    public function page(ContractRequest $request): Response
    {
        return Inertia::render('Procurement/Contracts');
    }

    public function index(ContractRegisterRequest $request, ContractWorkflow $contracts): JsonResponse
    {
        return response()->json($contracts->register($request->user(), $request->validated('contract')));
    }

    public function store(SaveContractRequest $request, ContractWorkflow $contracts): JsonResponse
    {
        return response()->json(['data' => ['id' => $contracts->create($request->user(), $request->validated())]], 201);
    }

    public function update(SaveContractRequest $request, int $contract, ContractWorkflow $contracts): JsonResponse
    {
        $contracts->updateDraft($request->user(), $contract, $request->validated());

        return response()->json(['data' => ['id' => $contract]]);
    }

    public function transition(TransitionContractRequest $request, int $contract, ContractWorkflow $contracts): JsonResponse
    {
        $pending = $contracts->transition($request->user(), $contract, $request->validated());

        return response()->json(['data' => ['id' => $contract], 'approval_pending' => $pending], $pending ? 202 : 200);
    }

    public function review(ReviewContractRequest $request, int $contract, int $approval, ContractWorkflow $contracts): JsonResponse
    {
        $contracts->review($request->user(), $contract, $approval, $request->validated());

        return response()->json(['data' => ['id' => $contract]]);
    }

    public function policy(ManageContractPolicyRequest $request, ContractWorkflow $contracts): JsonResponse
    {
        $contracts->setPolicy($request->user(), $request->validated());

        return response()->json(['data' => ['id' => $contracts->organizationId()]]);
    }

    public function history(ContractRequest $request, int $contract, ContractWorkflow $contracts): JsonResponse
    {
        return response()->json($contracts->history($contract));
    }

    public function policyHistory(ViewContractPolicyHistoryRequest $request, ContractWorkflow $contracts): JsonResponse
    {
        return response()->json($contracts->policyHistory());
    }

    public function addObligation(AddContractObligationRequest $request, int $contract, ContractWorkflow $contracts): JsonResponse
    {
        return response()->json(['data' => ['id' => $contracts->addObligation($request->user(), $contract, $request->validated())]], 201);
    }

    public function resolveObligation(ResolveContractObligationRequest $request, int $contract, int $obligation, ContractWorkflow $contracts): JsonResponse
    {
        $contracts->resolveObligation($request->user(), $contract, $obligation, $request->validated());

        return response()->json(['data' => ['id' => $obligation]]);
    }

    public function attachments(ContractRequest $request, int $contract, ContractWorkflow $contracts): JsonResponse
    {
        return response()->json(['data' => $contracts->attachments($contract)])->header('Cache-Control', 'private, no-store');
    }

    public function attach(AttachContractFileRequest $request, int $contract, ContractWorkflow $contracts): JsonResponse
    {
        return response()->json(['data' => ['id' => $contracts->attach($request->user(), $contract, $request->file('file'))]], 201);
    }

    public function downloadAttachment(ContractRequest $request, int $contract, int $attachment, ContractWorkflow $contracts): BinaryFileResponse
    {
        $response = response()->download($contracts->attachmentPath($contract, $attachment), 'contract-attachment-'.$attachment.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    public function archiveAttachment(ArchiveContractAttachmentRequest $request, int $contract, int $attachment, ContractWorkflow $contracts): JsonResponse
    {
        $contracts->archiveAttachment($request->user(), $contract, $attachment, $request->validated());

        return response()->json(['data' => ['id' => $attachment]]);
    }
}
