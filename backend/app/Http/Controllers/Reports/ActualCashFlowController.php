<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\ActualCashFlowService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ActualCashFlowController extends Controller
{
    public function page(Request $request): Response
    {
        $this->authorizeReport($request);

        return Inertia::render('Reports/ActualCashFlow');
    }

    public function index(Request $request, ActualCashFlowService $service): JsonResponse
    {
        $this->authorizeReport($request);

        return response()->json(['data' => $service->summarize(app(TenantContext::class)->id(), $this->filters($request))]);
    }

    public function export(Request $request, ActualCashFlowService $service): StreamedResponse
    {
        $this->authorizeReport($request);
        $filters = $this->filters($request);
        $stream = tmpfile();
        abort_unless($stream, 503);
        fwrite($stream, "\xEF\xBB\xBF");
        $ar = app()->getLocale() === 'ar';
        fputcsv($stream, $ar ? ['السند', 'تاريخ التقرير', 'تاريخ السند', 'العملة', 'المبلغ', 'الاتجاه', 'الفرع', 'الفئة', 'التصنيف', 'وسيلة الدفع', 'القناة', 'الدليل', 'سبب الاستبعاد', 'تاريخ البنك', 'تاريخ التسوية'] : ['Voucher', 'Report date', 'Voucher date', 'Currency', 'Amount', 'Direction', 'Branch', 'Category', 'Classification', 'Method', 'Channel', 'Evidence', 'Exclusion reason', 'Bank date', 'Settlement date'], ',', '"', '');
        $safe = fn ($value) => is_string($value) && preg_match('/^[\s\x00-\x20]*[=+\-@]/u', $value) ? "'".$value : $value;
        foreach ($service->rows(app(TenantContext::class)->id(), $filters) as $r) {
            fputcsv($stream, array_map($safe, [$r['number'], $r['date'], $r['voucher_date'], $r['currency'], $r['amount'], $r['direction'], $r['branch'], $r['category'], $r['class'], $r['method'], $r['channel'], $r['evidence'], $r['excluded_reason'], $r['bank_date'], $r['settled_on']]), ',', '"', '');
        }
        rewind($stream);

        return response()->streamDownload(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 'actual-cash-flow-'.$filters['from'].'-'.$filters['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'category' => ['nullable', 'string', 'max:120'],
            'branch' => ['nullable', 'string', 'max:120'],
        ]);
    }

    private function authorizeReport(Request $request): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'reports.actual_cash_flow.view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'reports.view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.cash.view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.reconciliation.view');
    }
}
