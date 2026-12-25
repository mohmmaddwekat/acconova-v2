<?php

namespace App\Services\Finance\Import;

use App\Tenancy\TenantContext;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The downloadable Excel template for a finance import.
 */
class FinanceImportTemplate
{
    public function __construct(
        private FinanceImportSheet $sheet,
        private TenantContext $tenant,
    ) {}

    public function download(string $type): StreamedResponse
    {
        [$headers, $samples] = $this->sheet->templateDefinition($type);
        $currency = strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));

        $spreadsheet = new Spreadsheet;
        $data = $spreadsheet->getActiveSheet();
        $data->setTitle('Data');
        $data->fromArray($headers, null, 'A1');
        $data->fromArray($samples, null, 'A2');

        $instructions = $spreadsheet->createSheet();
        $instructions->setTitle('Instructions');
        $instructions->fromArray($this->instructions($currency), null, 'A1');

        foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
            foreach (range('A', $worksheet->getHighestColumn()) as $column) {
                $worksheet->getColumnDimension($column)->setAutoSize(true);
            }
            $worksheet->freezePane('A2');
        }

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'acconova-'.$type.'-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return list<list<string>>
     */
    private function instructions(string $currency): array
    {
        return [
            ['AccoNova finance import template'],
            ['Workspace currency', $currency],
            ['Dates', 'YYYY-MM-DD'],
            ['Important', 'Do not change the column names in the Data sheet.'],
            ['Historical invoices', 'Imported invoice lines do not affect current inventory quantities. Product SKU/name can optionally link old lines to your current catalog.'],
            ['Customer / supplier pricing', 'When an imported historical invoice line is linked to a product, AccoNova can reuse that party’s latest historical unit price on future invoices.'],
            ['Duplicate protection', 'Existing external numbers / movement references are skipped where possible.'],
            ['Payments linked to invoices', 'Use invoice_external_number. For multiple invoices, separate numbers with ;. Allocation follows the listed order and any remainder becomes party advance credit.'],
            ['Allowed directions', 'incoming, outgoing'],
            ['Invoice line discounts', 'discount_type can be percent or fixed; discount_value holds the percentage or fixed amount. Legacy discount_percent columns are still accepted.'],
            ['Allowed methods', 'cash, bank_transfer, check, card, electronic_wallet, direct_debit, other'],
            ['Common outgoing categories', 'supplier_payment, raw_material, goods_for_resale, packaging, operating_expense, rent, utilities, shipping_customs, maintenance, marketing, tax_payment, government_fee, asset_purchase, other_expense, other'],
            ['Common incoming categories', 'customer_receipt, capital, loan, asset_sale, refund, other_income, other'],
        ];
    }
}
