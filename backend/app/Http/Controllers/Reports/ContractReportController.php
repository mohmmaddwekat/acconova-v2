<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ContractReportPageRequest;
use App\Http\Requests\Reports\ContractReportRequest;
use App\Services\Reports\ContractReportService;
use App\Services\Reports\ReportCsv;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ContractReportController extends Controller
{
    public function page(ContractReportPageRequest $request): Response
    {
        return Inertia::render('Reports/ProcurementContracts');
    }

    public function index(ContractReportRequest $request, ContractReportService $service): JsonResponse
    {
        $organization = app(TenantContext::class)->id();

        return response()->json(['data' => [
            ...$service->summarize($organization, $request->filters()),
            'suppliers' => $service->suppliers($organization),
            'available_currencies' => $service->currencies($organization),
        ]]);
    }

    public function export(ContractReportRequest $request, ContractReportService $service): StreamedResponse
    {
        $filters = $request->filters();
        $organization = app(TenantContext::class)->id();
        $arabic = app()->getLocale() === 'ar';
        $header = $arabic
            ? ['رقم العقد', 'العنوان', 'المورد', 'الحالة', 'العملة', 'قيمة العقد الاسمية', 'البداية', 'النهاية', 'موعد التجديد', 'نشط منتهي', 'التزامات معلقة', 'التزامات نشطة متأخرة', 'التزامات مستحقة بالفترة', 'منفذة', 'معفاة']
            : ['Contract', 'Title', 'Supplier', 'Status', 'Currency', 'Face value', 'Starts', 'Expires', 'Renewal due', 'Expired active', 'Pending obligations', 'Overdue active obligations', 'Due in period', 'Completed due', 'Waived due'];
        $rows = (function () use ($service, $organization, $filters) {
            foreach ($service->query($organization, $filters)->cursor() as $record) {
                $r = $service->row($record);
                yield [$r['number'], $r['title'], $r['supplier'], $r['status'], $r['currency'], $r['value'], $r['starts_on'], $r['ends_on'], (int) $r['renewal_due'], (int) $r['expired_active'], $r['pending'], $r['overdue_active'], $r['due_in_period'], $r['completed_due'], $r['waived_due']];
            }
        })();

        return ReportCsv::download('procurement-contracts-'.$filters['from'].'-'.$filters['to'].'.csv', $header, $rows);
    }
}
