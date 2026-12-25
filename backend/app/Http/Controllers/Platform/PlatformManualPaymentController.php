<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\ApproveManualPayment;
use App\Actions\Platform\RecordManualPayment;
use App\Actions\Platform\RejectManualPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\ApproveManualPaymentRequest;
use App\Http\Requests\Platform\PlatformAdminRequest;
use App\Http\Requests\Platform\RecordManualPaymentRequest;
use App\Http\Requests\Platform\RejectManualPaymentRequest;
use App\Models\BillingManualPayment;
use App\Queries\Platform\ManualPaymentsQuery;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformManualPaymentController extends Controller
{
    public function index(PlatformAdminRequest $request, ManualPaymentsQuery $screen): Response
    {
        return Inertia::render('Admin/ManualPayments', [
            'adminEmail' => (string) $request->user()->email,
            ...$screen->screen(),
            'storageReady' => true,
        ]);
    }

    public function store(RecordManualPaymentRequest $request, RecordManualPayment $record): JsonResponse
    {
        $payment = $record->execute($request->user(), $request->validated());

        return response()->json([
            'ok' => true,
            'message' => 'Manual payment recorded and subscription access activated.',
            'payment' => ManualPaymentsQuery::payload($payment),
        ], 201);
    }

    public function approve(ApproveManualPaymentRequest $request, BillingManualPayment $payment, ApproveManualPayment $approve): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'message' => 'Manual payment request approved and subscription activated.',
            'payment' => ManualPaymentsQuery::payload($approve->execute($request->user(), $payment, $request->validated())),
        ]);
    }

    public function reject(RejectManualPaymentRequest $request, BillingManualPayment $payment, RejectManualPayment $reject): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'message' => 'Manual payment request rejected.',
            'payment' => ManualPaymentsQuery::payload($reject->execute($request->user(), $payment, $request->validated('reason'))),
        ]);
    }
}
