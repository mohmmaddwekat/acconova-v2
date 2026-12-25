<?php

namespace App\Services\Finance;

use App\Http\Resources\ReturnedChequeResource;
use App\Models\CashMovement;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The cheque register as a CSV download.
 */
class ChequeRegisterCsv
{
    /**
     * Build the file while the request's tenant context is still active:
     * the context is cleared before a streamed response is sent.
     *
     * @param  Builder<CashMovement>  $query
     */
    public function download(Builder $query, bool $arabic): StreamedResponse
    {
        $out = fopen('php://temp/maxmemory:2097152', 'w+b');
        abort_unless($out, 500);
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $arabic
            ? ['رقم السند', 'الاتجاه', 'الطرف', 'الفرع', 'المبلغ', 'العملة', 'تاريخ السند', 'رقم الشيك', 'البنك', 'الاستحقاق', 'الحالة الحالية', 'تاريخ الرجوع', 'سبب الرجوع', 'رقم السند المجيّر']
            : ['Movement', 'Direction', 'Party', 'Branch', 'Amount', 'Currency', 'Movement date', 'Cheque number', 'Bank', 'Due date', 'Current status', 'Returned on', 'Return reason', 'Endorsed movement ID'], ',', '"', '');

        foreach ($query->lazy(500) as $movement) {
            $row = (new ReturnedChequeResource($movement))->resolve();
            $direction = $row['direction'] === 'incoming' ? ($arabic ? 'وارد' : 'Incoming') : ($arabic ? 'صادر' : 'Outgoing');
            $status = match ($row['check_status']) {
                'pending' => $arabic ? 'معلق' : 'Pending',
                'cleared' => $arabic ? 'مصروف' : 'Cleared',
                'bounced' => $arabic ? 'راجع' : 'Returned',
                'cancelled' => $arabic ? 'ملغى' : 'Cancelled',
                default => $arabic ? 'غير محدد' : 'Unknown',
            };
            fputcsv($out, [
                $this->safe($row['number']), $direction, $this->safe($row['party_name']), $this->safe($row['branch']), $row['amount'], $this->safe($row['currency']),
                $row['movement_date'], $this->safe($row['check_number']), $this->safe($row['check_bank']), $row['check_due_date'], $status,
                $row['returned_on'], $this->safe($row['return_reason']), $this->safe($row['endorsed_movement_id']),
            ], ',', '"', '');
        }

        rewind($out);

        return response()->streamDownload(function () use ($out): void {
            fpassthru($out);
            fclose($out);
        }, 'cheque-register.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Stop spreadsheet apps from running a cell that starts like a formula.
     */
    private function safe(mixed $value): string
    {
        return preg_match('/^[\s\x00-\x1F]*[=+@-]/u', (string) $value) || preg_match('/^[\t\r\n]/', (string) $value) ? "'".$value : (string) $value;
    }
}
