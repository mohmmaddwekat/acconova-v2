<?php

namespace App\Services\Finance\Import;

use App\Models\Party;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Throwable;

/**
 * Spreadsheet reading and value parsing shared by finance imports.
 */
class FinanceImportSheet
{
    public const MAX_ROWS = 10000;

    /** @return list<array<string,mixed>> */
    public function readRows(string $path, string $extension = ''): array
    {
        if ($extension === 'json') {
            $decoded = json_decode((string) file_get_contents($path), true);

            if (! is_array($decoded)) {
                throw new RuntimeException('The JSON file is not valid.');
            }

            if (isset($decoded['data']) && is_array($decoded['data'])) {
                $decoded = $decoded['data'];
            }

            $rows = [];

            foreach (array_values($decoded) as $row) {
                if (count($rows) >= self::MAX_ROWS) {
                    throw new RuntimeException('Import is limited to 10,000 rows per file.');
                }

                if (! is_array($row)) {
                    continue;
                }

                $normalized = [];

                foreach ($row as $key => $value) {
                    $header = $this->header((string) $key);

                    if ($header !== '') {
                        $normalized[$header] = is_scalar($value) || $value === null
                            ? $value
                            : json_encode($value, JSON_UNESCAPED_UNICODE);
                    }
                }

                if ($normalized !== []) {
                    $rows[] = $normalized;
                }
            }

            return $rows;
        }

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $raw = $sheet->toArray(null, true, true, false);

        if ($raw === []) {
            return [];
        }

        $headers = array_map(fn ($value): string => $this->header((string) $value), array_shift($raw) ?? []);
        $rows = [];

        foreach ($raw as $row) {
            if (count($rows) >= self::MAX_ROWS) {
                throw new RuntimeException('Import is limited to 10,000 rows per file.');
            }

            if (! collect($row)->contains(fn ($value): bool => trim((string) $value) !== '')) {
                continue;
            }

            $associated = [];
            foreach ($headers as $column => $header) {
                if ($header !== '') {
                    $associated[$header] = $row[$column] ?? null;
                }
            }
            $rows[] = $associated;
        }

        return $rows;
    }

    public function header(string $value): string
    {
        $raw = mb_strtolower(trim($value));
        $normalized = trim((string) preg_replace('/[\\s\\-\\/]+/u', '_', $raw), '_');

        $aliases = [
            'معرف_الفاتورة' => 'document_key',
            'رقم_الفاتورة' => 'document_key',
            'invoice_number' => 'document_key',
            'invoice_no' => 'document_key',
            'document_number' => 'document_key',
            'الرقم_الخارجي' => 'external_number',
            'رقم_المورد' => 'external_number',
            'external_invoice_number' => 'external_number',
            'اسم_العميل' => 'party_name',
            'العميل' => 'party_name',
            'اسم_المورد' => 'party_name',
            'المورد' => 'party_name',
            'اسم_الطرف' => 'party_name',
            'الطرف' => 'party_name',
            'تاريخ_الفاتورة' => 'issue_date',
            'تاريخ_الإصدار' => 'issue_date',
            'التاريخ' => 'movement_date',
            'تاريخ_الاستحقاق' => 'due_date',
            'رمز_المنتج' => 'product_sku',
            'كود_المنتج' => 'product_sku',
            'sku' => 'product_sku',
            'product_code' => 'product_sku',
            'اسم_المنتج' => 'product_name',
            'المنتج' => 'product_name',
            'product' => 'product_name',
            'وصف_البند' => 'line_description',
            'الوصف' => 'line_description',
            'البيان' => 'line_description',
            'الوحدة' => 'unit',
            'الكمية' => 'quantity',
            'سعر_الوحدة' => 'unit_price',
            'السعر' => 'unit_price',
            'نوع_الخصم' => 'discount_type',
            'discount_mode' => 'discount_type',
            'قيمة_الخصم' => 'discount_value',
            'مبلغ_الخصم' => 'discount_value',
            'discount_amount' => 'discount_value',
            'نسبة_الخصم' => 'discount_percent',
            'الخصم' => 'discount_percent',
            'نسبة_الضريبة' => 'tax_rate',
            'الضريبة' => 'tax_rate',
            'الشحن' => 'shipping_total',
            'ملاحظات' => 'notes',
            'الملاحظات' => 'notes',
            'معرف_الحركة' => 'movement_key',
            'رقم_الحركة' => 'movement_key',
            'movement_number' => 'movement_key',
            'الاتجاه' => 'direction',
            'نوع_الحركة' => 'direction',
            'الفئة' => 'category',
            'التصنيف' => 'category',
            'المبلغ' => 'amount',
            'تاريخ_الحركة' => 'movement_date',
            'طريقة_الدفع' => 'method',
            'طريقة_القبض' => 'method',
            'الطريقة' => 'method',
            'المرجع' => 'reference',
            'رقم_المرجع' => 'reference',
            'الحساب' => 'account_label',
            'الصندوق' => 'account_label',
            'الفاتورة_المرتبطة' => 'invoice_external_number',
            'رقم_الفاتورة_المرتبطة' => 'invoice_external_number',
            'رقم_الشيك' => 'check_number',
            'بنك_الشيك' => 'check_bank',
            'البنك' => 'check_bank',
            'استحقاق_الشيك' => 'check_due_date',
        ];

        if (isset($aliases[$normalized])) {
            return $aliases[$normalized];
        }

        return strtolower(trim(preg_replace('/[^A-Za-z0-9_]+/', '_', $normalized) ?? ''));
    }

    public function decimal(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $normalized = str_replace([',', ' '], '', (string) $value);
        if (! is_numeric($normalized)) {
            return null;
        }

        return number_format((float) $normalized, 4, '.', '');
    }

    public function date(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (Throwable) {
                return null;
            }
        }

        try {
            return CarbonImmutable::parse((string) $value)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    public function findOrCreateParty(string $name, string $role): Party
    {
        $party = Party::query()
            ->where(function ($query) use ($name): void {
                $query->where('company_name', $name)->orWhere('name', $name);
            })
            ->first();

        if (! $party) {
            $party = Party::create([
                'type' => 'company',
                'company_name' => $name,
                'name' => $name,
            ]);
        }

        if (! $party->roles()->where('role', $role)->exists()) {
            $party->roles()->create(['role' => $role]);
        }

        return $party->load('roles');
    }

    /** @param list<array{row:int,message:string}> $errors */
    public function pushError(array &$errors, int $row, string $message): void
    {
        if (count($errors) < 50) {
            $errors[] = ['row' => $row, 'message' => $message];
        }
    }

    /** @return array{0:list<string>,1:list<list<string|int|float>>} */
    public function templateDefinition(string $type): array
    {
        if ($type === 'cash_movements') {
            return [[
                'movement_key', 'direction', 'party_name', 'category', 'amount', 'movement_date',
                'method', 'reference', 'account_label', 'invoice_external_number',
                'check_number', 'check_bank', 'check_due_date', 'notes',
            ], [
                ['PAY-001', 'outgoing', 'Supplier A', 'supplier_payment', 6000, '2026-01-15', 'bank_transfer', 'OLD-PAY-001', 'Main bank', 'PUR-100', '', '', '', '4000 invoice + 2000 supplier advance'],
                ['EXP-001', 'outgoing', '', 'rent', 1200, '2026-01-31', 'cash', 'OLD-RENT-01', 'Cash box', '', '', '', '', 'Legacy rent expense'],
                ['RCV-001', 'incoming', 'Customer A', 'customer_receipt', 2500, '2026-02-01', 'bank_transfer', 'OLD-RCV-001', 'Main bank', 'SAL-200', '', '', '', 'Legacy receipt'],
            ]];
        }

        return [[
            'document_key', 'external_number', 'party_name', 'issue_date', 'due_date',
            'product_sku', 'product_name', 'line_description', 'unit', 'quantity',
            'unit_price', 'discount_type', 'discount_value', 'tax_rate', 'shipping_total', 'notes',
        ], [
            ['INV-001', $type === 'sales_invoices' ? 'SAL-100' : 'PUR-100', $type === 'sales_invoices' ? 'Customer A' : 'Supplier A', '2026-01-10', '2026-02-10', 'SKU-001', 'Catalog item', 'Legacy line 1', 'unit', 2, 100, 'percent', 5, 0, 0, 'If SKU/name matches AccoNova, the historical line is linked to that product'],
            ['INV-001', $type === 'sales_invoices' ? 'SAL-100' : 'PUR-100', $type === 'sales_invoices' ? 'Customer A' : 'Supplier A', '2026-01-10', '2026-02-10', '', '', 'Legacy manual line', 'unit', 1, 50, 'fixed', 3, 0, 0, 'Same document_key groups lines into one invoice'],
        ]];
    }

    /** @return array{0:list<string>,1:list<string>} */
    public function requiredColumns(string $type): array
    {
        if ($type === 'cash_movements') {
            return [[
                'movement_key', 'direction', 'category', 'amount', 'movement_date', 'method',
            ], []];
        }

        return [[
            'document_key', 'party_name', 'issue_date', 'line_description', 'quantity', 'unit_price',
        ], []];
    }
}
