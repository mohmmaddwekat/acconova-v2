<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ActualCashFlowPageRequest;
use App\Http\Requests\Reports\ActualCashFlowRequest;
use App\Services\Reports\ActualCashFlowService;
use App\Services\Reports\ReportCsv;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ActualCashFlowController extends Controller
{
    public function page(ActualCashFlowPageRequest $request): Response
    {
        return Inertia::render('Reports/ActualCashFlow');
    }

    public function index(ActualCashFlowRequest $request, ActualCashFlowService $service): JsonResponse
    {
        return response()->json(['data' => $service->summarize(app(TenantContext::class)->id(), $request->validated())]);
    }

    public function export(ActualCashFlowRequest $request, ActualCashFlowService $service): StreamedResponse
    {
        $filters = $request->validated();
        $ar = app()->getLocale() === 'ar';
        $header = $ar
            ? ['السند', 'تاريخ التقرير', 'تاريخ السند', 'العملة', 'المبلغ', 'الاتجاه', 'الفرع', 'الفئة', 'التصنيف', 'وسيلة الدفع', 'القناة', 'الدليل', 'سبب الاستبعاد', 'تاريخ البنك', 'تاريخ التسوية']
            : ['Voucher', 'Report date', 'Voucher date', 'Currency', 'Amount', 'Direction', 'Branch', 'Category', 'Classification', 'Method', 'Channel', 'Evidence', 'Exclusion reason', 'Bank date', 'Settlement date'];
        $rows = (function () use ($service, $filters) {
            foreach ($service->rows(app(TenantContext::class)->id(), $filters) as $r) {
                yield [$r['number'], $r['date'], $r['voucher_date'], $r['currency'], $r['amount'], $r['direction'], $r['branch'], $r['category'], $r['class'], $r['method'], $r['channel'], $r['evidence'], $r['excluded_reason'], $r['bank_date'], $r['settled_on']];
            }
        })();

        return ReportCsv::download('actual-cash-flow-'.$filters['from'].'-'.$filters['to'].'.csv', $header, $rows);
    }
}
