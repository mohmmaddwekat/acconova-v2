<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\ChangeInvoiceAutomation;
use App\Actions\Finance\CreateDraftFromInvoiceTemplate;
use App\Actions\Finance\SaveInvoiceTemplate;
use App\Actions\Finance\SaveRecurringInvoice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Automation\IndexInvoiceAutomationRequest;
use App\Http\Requests\Finance\Automation\InvoiceTemplateRequest;
use App\Http\Requests\Finance\Automation\RecurringInvoiceRequest;
use App\Http\Requests\Finance\Automation\SaveInvoiceTemplateRequest;
use App\Http\Requests\Finance\Automation\SaveRecurringInvoiceRequest;
use App\Http\Requests\Finance\Automation\SetRecurringInvoiceActiveRequest;
use App\Queries\Finance\InvoiceAutomationQuery;
use App\Services\Finance\InvoiceAutomationService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * Invoice templates and recurring invoice profiles.
 */
class InvoiceAutomationController extends Controller
{
    public function index(IndexInvoiceAutomationRequest $request, InvoiceAutomationService $automation, InvoiceAutomationQuery $query): JsonResponse
    {
        $automation->syncDue(app(TenantContext::class)->id());
        $kind = $request->validated('kind');

        return response()->json([
            'data' => [
                'templates' => $query->templates($kind),
                'recurring' => $query->recurring($kind),
            ],
        ]);
    }

    public function saveTemplate(SaveInvoiceTemplateRequest $request, string $document, SaveInvoiceTemplate $action): JsonResponse
    {
        return response()->json([
            'ok' => $action->execute($request->user(), $request->document(), $request->validated('name')),
        ], 201);
    }

    public function createFromTemplate(InvoiceTemplateRequest $request, string $template, CreateDraftFromInvoiceTemplate $action): JsonResponse
    {
        $document = $action->execute($request->user(), $request->template());

        return response()->json([
            'data' => [
                'id' => $document->id,
                'kind' => $document->kind,
                'url' => $document->isSale()
                    ? '/app/invoices/sales/'.$document->id
                    : '/app/invoices/purchases/'.$document->id,
            ],
        ], 201);
    }

    public function deleteTemplate(InvoiceTemplateRequest $request, string $template, ChangeInvoiceAutomation $action): JsonResponse
    {
        $action->deleteTemplate($request->template());

        return response()->json(['ok' => true]);
    }

    public function saveRecurring(SaveRecurringInvoiceRequest $request, string $document, SaveRecurringInvoice $action): JsonResponse
    {
        return response()->json([
            'id' => $action->execute($request->user(), $request->document(), $request->validated()),
        ], 201);
    }

    public function updateRecurring(SetRecurringInvoiceActiveRequest $request, string $profile, ChangeInvoiceAutomation $action): JsonResponse
    {
        $action->setRecurringActive($request->profile(), (bool) $request->validated('active'));

        return response()->json(['ok' => true]);
    }

    public function deleteRecurring(RecurringInvoiceRequest $request, string $profile, ChangeInvoiceAutomation $action): JsonResponse
    {
        $action->deleteRecurring($request->profile());

        return response()->json(['ok' => true]);
    }
}
