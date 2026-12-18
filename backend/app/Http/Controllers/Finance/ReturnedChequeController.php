<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\CashMovement;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReturnedChequeController extends Controller
{
    public function index(Request $request): JsonResponse|StreamedResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['available', 'returned', 'all', 'pending', 'cleared', 'cancelled', 'unknown', 'overdue'])],
            'report' => ['nullable', 'boolean'],
            'date_basis' => ['nullable', Rule::in(['due', 'movement', 'returned'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'currency' => ['nullable', 'string', 'size:3'],
            'branch' => ['nullable', 'string', 'max:120'],
            'format' => ['nullable', Rule::in(['csv'])],
            'lang' => ['nullable', Rule::in(['ar', 'en'])],
            'direction' => ['nullable', Rule::in(['incoming', 'outgoing'])],
        ]);
        abort_if(filled($filters['from'] ?? null) && filled($filters['to'] ?? null) && $filters['from'] > $filters['to'], 422, 'Invalid date range.');
        $canReport = WorkspaceFeaturePermissions::allows($request->user(), 'reports.view')
            && WorkspaceFeaturePermissions::allows($request->user(), 'reports.cheque_register.view');
        $report = $request->boolean('report');
        abort_if(($report || isset($filters['format'])) && ! $canReport, 403);
        abort_if(! $report && (filled($filters['from'] ?? null) || filled($filters['to'] ?? null) || filled($filters['currency'] ?? null) || filled($filters['branch'] ?? null) || isset($filters['format']) || in_array($filters['status'] ?? 'all', ['pending', 'cleared', 'cancelled', 'unknown', 'overdue'], true)), 403);

        $query = CashMovement::query()->with('party:id,name,company_name')
            ->where('method', 'check')->where('status', 'posted')->whereNull('reversal_of_id');
        $status = $filters['status'] ?? 'all';
        if ($status === 'available') {
            $query->where(fn ($q) => $q->whereNull('check_status')->orWhereIn('check_status', ['pending', 'cleared']));
        } elseif ($status === 'returned') {
            $query->where('check_status', 'bounced');
        } elseif ($status === 'unknown') {
            $query->whereNull('check_status');
        } elseif ($status === 'overdue') {
            $query->where('check_status', 'pending')->whereDate('check_due_date', '<', today()->toDateString());
        } elseif (in_array($status, ['pending', 'cleared', 'cancelled'], true)) {
            $query->where('check_status', $status);
        }

        if (filled($filters['direction'] ?? null)) {
            $query->where('direction', $filters['direction']);
        }

        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('number', 'like', $term)->orWhere('check_number', 'like', $term)->orWhere('check_bank', 'like', $term)
                ->orWhereHas('party', fn ($party) => $party->where(fn ($names) => $names->where('name', 'like', $term)->orWhere('company_name', 'like', $term))));
        }

        $summary = [];
        $currencies = [];
        $branches = [];
        if ($report) {
            $column = match ($filters['date_basis'] ?? 'due') {
                'movement' => 'movement_date',
                'returned' => 'check_returned_on',
                default => 'check_due_date',
            };
            if (filled($filters['from'] ?? null)) {
                $query->whereDate($column, '>=', $filters['from']);
            }
            if (filled($filters['to'] ?? null)) {
                $query->whereDate($column, '<=', $filters['to']);
            }
            $currencies = CashMovement::query()->where('method', 'check')->where('status', 'posted')->whereNull('reversal_of_id')
                ->distinct()->orderBy('currency')->pluck('currency');
            $branches = CashMovement::query()->where('method', 'check')->where('status', 'posted')->whereNull('reversal_of_id')
                ->whereNotNull('branch_label')->where('branch_label', '!=', '')->distinct()->orderBy('branch_label')->pluck('branch_label');
            if (filled($filters['branch'] ?? null)) {
                $query->where('branch_label', $filters['branch']);
            }
            if (filled($filters['currency'] ?? null)) {
                $query->where('currency', strtoupper($filters['currency']));
            }
            $summary = (clone $query)->withoutEagerLoads()
                ->selectRaw('currency, direction, check_status, count(*) as row_count, sum(amount) as total')
                ->groupBy('currency', 'direction', 'check_status')->orderBy('currency')->orderBy('direction')->orderBy('check_status')->get()
                ->map(fn (CashMovement $row): array => [
                    'currency' => $row->currency, 'direction' => $row->direction, 'check_status' => $row->check_status,
                    'row_count' => (int) $row->row_count,
                    'total' => is_float($row->total) ? number_format($row->total, 4, '.', '') : (string) $row->total,
                ]);
            $query->orderByRaw($column.' IS NULL')->orderBy($column)->orderBy('id');
            if (($filters['format'] ?? null) === 'csv') {
                return $this->export($query, ($filters['lang'] ?? 'en') === 'ar');
            }
        } else {
            $query->orderByDesc('movement_date')->orderByDesc('id');
        }
        $rows = $query->paginate(50)->through(fn (CashMovement $row): array => $this->row($row));

        return response()->json([
            'data' => $rows, 'can_manage' => FinanceAuthorization::allows($request->user(), 'finance.cash.correct'),
            'can_report' => $canReport, 'summary' => $summary, 'currencies' => $currencies, 'branches' => $branches,
            'as_of' => today()->toDateString(),
        ]);
    }

    private function row(CashMovement $row): array
    {
        return [
            'id' => $row->id, 'number' => $row->number, 'direction' => $row->direction,
            'party_name' => $row->party?->company_name ?: $row->party?->name, 'branch' => $row->branch_label,
            'amount' => $row->amount, 'currency' => $row->currency,
            'movement_date' => $row->movement_date->toDateString(),
            'check_number' => $row->check_number, 'check_bank' => $row->check_bank,
            'check_due_date' => $row->check_due_date?->toDateString(), 'check_status' => $row->check_status,
            'returned_on' => $row->check_returned_on?->toDateString(), 'return_reason' => $row->check_return_reason,
            'endorsed_movement_id' => $row->method_details['endorsed_movement_id'] ?? null,
        ];
    }

    private function export(Builder $query, bool $arabic): StreamedResponse
    {
        // Build the temporary stream while the request's tenant context is active.
        // ResolveOrganization clears the context before a streamed response is sent.
        $out = fopen('php://temp/maxmemory:2097152', 'w+b');
        abort_unless($out, 500);
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $arabic
            ? ['رقم السند', 'الاتجاه', 'الطرف', 'الفرع', 'المبلغ', 'العملة', 'تاريخ السند', 'رقم الشيك', 'البنك', 'الاستحقاق', 'الحالة الحالية', 'تاريخ الرجوع', 'سبب الرجوع', 'رقم السند المجيّر']
            : ['Movement', 'Direction', 'Party', 'Branch', 'Amount', 'Currency', 'Movement date', 'Cheque number', 'Bank', 'Due date', 'Current status', 'Returned on', 'Return reason', 'Endorsed movement ID'], ',', '"', '');
        $safe = fn ($value): string => preg_match('/^[\s\x00-\x1F]*[=+@-]/u', (string) $value) || preg_match('/^[\t\r\n]/', (string) $value) ? "'".$value : (string) $value;
        foreach ($query->lazy(500) as $movement) {
            $row = $this->row($movement);
            $direction = $row['direction'] === 'incoming' ? ($arabic ? 'وارد' : 'Incoming') : ($arabic ? 'صادر' : 'Outgoing');
            $status = match ($row['check_status']) {
                'pending' => $arabic ? 'معلق' : 'Pending',
                'cleared' => $arabic ? 'مصروف' : 'Cleared',
                'bounced' => $arabic ? 'راجع' : 'Returned',
                'cancelled' => $arabic ? 'ملغى' : 'Cancelled',
                default => $arabic ? 'غير محدد' : 'Unknown',
            };
            fputcsv($out, [
                $safe($row['number']), $direction, $safe($row['party_name']), $safe($row['branch']), $row['amount'], $safe($row['currency']),
                $row['movement_date'], $safe($row['check_number']), $safe($row['check_bank']), $row['check_due_date'], $status,
                $row['returned_on'], $safe($row['return_reason']), $safe($row['endorsed_movement_id']),
            ], ',', '"', '');
        }
        rewind($out);

        return response()->streamDownload(function () use ($out): void {
            fpassthru($out);
            fclose($out);
        }, 'cheque-register.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function correct(Request $request, string $movement, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $corrected = $service->returnCheque((int) $movement, $data['date'], $data['reason'], (int) $request->user()->id, true);

        return response()->json(['data' => ['id' => $corrected->id, 'number' => $corrected->number, 'status' => $corrected->check_status]]);
    }

    public function store(Request $request, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $data = $request->validate([
            'movement_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $movement = $service->returnCheque((int) $data['movement_id'], $data['date'], $data['reason'], (int) $request->user()->id);

        return response()->json(['data' => ['id' => $movement->id, 'number' => $movement->number, 'status' => $movement->check_status]]);
    }
}
