<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\ContractReportService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ContractReportController extends Controller
{
    public function page(Request $request): Response
    {
        $this->authorizeReport($request);

        return Inertia::render('Reports/ProcurementContracts');
    }

    public function index(Request $request, ContractReportService $service): JsonResponse
    {
        $this->authorizeReport($request);
        $filters = $this->filters($request);
        $organization = app(TenantContext::class)->id();

        return response()->json(['data' => [
            ...$service->summarize($organization, $filters),
            'suppliers' => $service->suppliers($organization),
            'available_currencies' => DB::table('procurement_contracts')->where('organization_id', $organization)->distinct()->orderBy('currency')->pluck('currency'),
        ]]);
    }

    public function export(Request $request, ContractReportService $service): StreamedResponse
    {
        $this->authorizeReport($request);
        $filters = $this->filters($request);
        $organization = app(TenantContext::class)->id();
        $stream = tmpfile();
        abort_unless($stream, 503);
        fwrite($stream, "\xEF\xBB\xBF");
        $arabic = app()->getLocale() === 'ar';
        fputcsv($stream, $arabic ? ['رقم العقد', 'العنوان', 'المورد', 'الحالة', 'العملة', 'قيمة العقد الاسمية', 'البداية', 'النهاية', 'موعد التجديد', 'نشط منتهي', 'التزامات معلقة', 'التزامات نشطة متأخرة', 'التزامات مستحقة بالفترة', 'منفذة', 'معفاة'] : ['Contract', 'Title', 'Supplier', 'Status', 'Currency', 'Face value', 'Starts', 'Expires', 'Renewal due', 'Expired active', 'Pending obligations', 'Overdue active obligations', 'Due in period', 'Completed due', 'Waived due'], ',', '"', '');
        $safe = fn ($value) => is_string($value) && preg_match('/^[\s\x00-\x20]*[=+\-@]/u', $value) ? "'".$value : $value;
        foreach ($service->query($organization, $filters)->cursor() as $record) {
            $r = $service->row($record);
            fputcsv($stream, array_map($safe, [$r['number'], $r['title'], $r['supplier'], $r['status'], $r['currency'], $r['value'], $r['starts_on'], $r['ends_on'], (int) $r['renewal_due'], (int) $r['expired_active'], $r['pending'], $r['overdue_active'], $r['due_in_period'], $r['completed_due'], $r['waived_due']]), ',', '"', '');
        }
        rewind($stream);

        return response()->streamDownload(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 'procurement-contracts-'.$filters['from'].'-'.$filters['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'basis' => ['nullable', 'in:expiry,start,created,obligation_due,portfolio'],
            'status' => ['nullable', 'in:draft,active,completed,cancelled'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return [...$data, 'basis' => $data['basis'] ?? 'expiry'];
    }

    private function authorizeReport(Request $request): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'reports.contracts.view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.contracts.view');
        WorkspaceFeaturePermissions::authorize($request->user(), 'reports.view');
    }
}
