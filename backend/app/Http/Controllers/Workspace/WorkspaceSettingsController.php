<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\UpdateWorkspaceSettingsRequest;
use App\Http\Requests\Workspace\UploadWorkspaceLogoRequest;
use App\Models\OrganizationSequence;
use App\Services\Finance\CurrencyRateRefresher;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class WorkspaceSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $context = app(TenantContext::class);

        $this->authorizeSettings($context);

        $organization = $context->organization();
        $preferences = $organization->preferences ?? [];

        return response()->json([
            'name' => $organization->name,
            'currency' => $preferences['currency'] ?? 'ILS',
            'reminder_days' => (int) ($preferences['reminder_days'] ?? 3),
            'can_manage' => true,

            'legal_name' => $preferences['legal_name'] ?? $organization->name,
            'trade_name' => $preferences['trade_name'] ?? $organization->name,
            'support_email' => $preferences['support_email'] ?? '',
            'phone' => $preferences['phone'] ?? '',
            'commercial_registration' => $preferences['commercial_registration'] ?? '',
            'vat_number' => $preferences['vat_number'] ?? '',
            'licensed_operator_number' => $preferences['licensed_operator_number'] ?? '',
            'website' => $preferences['website'] ?? '',
            'country' => $preferences['country'] ?? '',
            'city' => $preferences['city'] ?? '',
            'address' => $preferences['address'] ?? '',
            'invoice_footer' => $preferences['invoice_footer']
                ?? 'شكراً لتعاملكم معنا، للاستفسار يرجى التواصل معنا في أي وقت.',
            'logo_url' => ! empty($preferences['logo_path'])
                ? '/api/workspace-settings/logo?v='.urlencode((string) $organization->updated_at?->timestamp)
                : null,

            'fiscal_year_start_month' => (int) ($preferences['fiscal_year_start_month'] ?? 1),
            'decimal_places' => (int) ($preferences['decimal_places'] ?? 2),
            'rounding_method' => $preferences['rounding_method'] ?? 'normal',
            'default_tax_rate' => (string) ($preferences['default_tax_rate'] ?? '0'),
            'tax_inclusive' => (bool) ($preferences['tax_inclusive'] ?? false),
            'cost_method' => $preferences['cost_method'] ?? 'moving_average',
            'include_extra_costs' => (bool) ($preferences['include_extra_costs'] ?? true),
            'include_shipping_cost' => (bool) ($preferences['include_shipping_cost'] ?? true),

            'approval_invoice_threshold' => (string) ($preferences['approval_invoice_threshold'] ?? '10000'),
            'approval_discount_percent' => (string) ($preferences['approval_discount_percent'] ?? '15'),
            'approval_payment_threshold' => (string) ($preferences['approval_payment_threshold'] ?? '5000'),
            'inventory_reorder_lead_days' => (int) ($preferences['inventory_reorder_lead_days'] ?? 14),
            'inventory_safety_days' => (int) ($preferences['inventory_safety_days'] ?? 7),
            'staff_working_days_per_month' => (int) ($preferences['staff_working_days_per_month'] ?? 26),
            'absent_deduction_per_day' => (string) ($preferences['absent_deduction_per_day'] ?? '0'),

            'payment_methods' => array_values($preferences['payment_methods'] ?? [
                'bank_transfer',
                'card',
                'cash',
                'check',
            ]),
            'validate_check_date' => (bool) ($preferences['validate_check_date'] ?? true),
            'post_dated_checks_pending' => (bool) ($preferences['post_dated_checks_pending'] ?? true),
            'bank_accounts' => array_values($preferences['bank_accounts'] ?? []),
            'currency_rates' => array_values($preferences['currency_rates'] ?? []),
            'currency_rates_auto' => (bool) ($preferences['currency_rates_auto'] ?? true),
            'currency_rates_checked_at' => $preferences['currency_rates_checked_at'] ?? null,

            'invoice_template' => $preferences['invoice_template'] ?? 'professional',
            'purchase_template' => $preferences['purchase_template'] ?? 'professional',
            'receipt_template' => $preferences['receipt_template'] ?? 'professional',
            'invoice_accent_color' => $preferences['invoice_accent_color'] ?? '#2563EB',
            'print_paper_size' => $preferences['print_paper_size'] ?? 'a4',
            'print_margins' => $preferences['print_margins'] ?? 'normal',
            'logo_position' => $preferences['logo_position'] ?? 'center',
            'show_invoice_logo' => (bool) ($preferences['show_invoice_logo'] ?? true),
            'show_invoice_contact' => (bool) ($preferences['show_invoice_contact'] ?? true),
            'show_invoice_tax_number' => (bool) ($preferences['show_invoice_tax_number'] ?? true),
            'show_invoice_notes' => (bool) ($preferences['show_invoice_notes'] ?? true),
            'show_invoice_qr' => (bool) ($preferences['show_invoice_qr'] ?? false),
            'invoice_columns' => array_values($preferences['invoice_columns'] ?? [
                'description',
                'quantity',
                'unit_price',
                'discount',
                'tax',
                'total',
            ]),
            'invoice_prefix' => $preferences['invoice_prefix'] ?? 'SAL',
            'purchase_prefix' => $preferences['purchase_prefix'] ?? 'PUR',
            'receipt_prefix' => $preferences['receipt_prefix'] ?? 'RCV',
            'payment_prefix' => $preferences['payment_prefix'] ?? 'PAY',
            'invoice_number_pattern' => $preferences['invoice_number_pattern']
                ?? '{PREFIX}-{YYYY}-{SEQ:4}',
            'purchase_number_pattern' => $preferences['purchase_number_pattern']
                ?? '{PREFIX}-{YYYY}-{SEQ:4}',
            'receipt_number_pattern' => $preferences['receipt_number_pattern']
                ?? '{PREFIX}-{YYYY}-{SEQ:4}',
            'payment_number_pattern' => $preferences['payment_number_pattern']
                ?? '{PREFIX}-{YYYY}-{SEQ:4}',
            'invoice_start_number' => max(1, (int) ($preferences['invoice_start_number'] ?? 1)),
            'purchase_start_number' => max(1, (int) ($preferences['purchase_start_number'] ?? 1)),
        ]);
    }

    public function update(UpdateWorkspaceSettingsRequest $request): JsonResponse
    {
        $context = app(TenantContext::class);

        $this->authorizeSettings($context);

        $data = $request->validated();

        $organization = $context->organization();

        if (array_key_exists('name', $data)) {
            $organization->name = trim((string) $data['name']);
        }

        $preferences = $organization->preferences ?? [];

        foreach ($data as $key => $value) {
            if ($key === 'name') {
                continue;
            }

            if ($key === 'currency') {
                $value = strtoupper(trim((string) $value));
            }

            $preferences[$key] = $value;
        }

        if (isset($data['bank_accounts'])) {
            $accounts = array_values($data['bank_accounts']);
            $primarySeen = false;

            foreach ($accounts as &$account) {
                if ($account['is_primary'] && ! $primarySeen) {
                    $primarySeen = true;
                } else {
                    $account['is_primary'] = false;
                }
            }
            unset($account);

            if ($accounts !== [] && ! $primarySeen) {
                $accounts[0]['is_primary'] = true;
            }

            $preferences['bank_accounts'] = $accounts;
        }

        if (isset($data['currency_rates'])) {
            $base = strtoupper((string) ($preferences['currency'] ?? 'ILS'));
            $before = collect((array) ($organization->preferences['currency_rates'] ?? []))->keyBy('code');

            $preferences['currency_rates'] = collect($data['currency_rates'])
                ->map(fn (array $row): array => ['code' => strtoupper($row['code']), 'rate' => isset($row['rate']) ? (string) (0 + $row['rate']) : '', 'manual' => (bool) ($row['manual'] ?? false)])
                ->reject(fn (array $row): bool => $row['code'] === $base)
                ->unique('code')
                ->map(fn (array $row): array => $row + ['updated_at' => $before->has($row['code']) && (string) ($before->get($row['code'])['rate'] ?? null) === $row['rate'] ? $before->get($row['code'])['updated_at'] : now()->toDateString()])
                ->values()
                ->all();

            if (collect($preferences['currency_rates'])->contains(fn (array $row): bool => $row['rate'] === '')) {
                $feed = ($preferences['currency_rates_auto'] ?? true) ? app(CurrencyRateRefresher::class)->ratesPerBase($base) : [];

                $preferences['currency_rates'] = collect($preferences['currency_rates'])->map(function (array $row) use ($feed): array {
                    $value = (float) ($feed[$row['code']] ?? 0);

                    return $row['rate'] === '' && $value > 0
                        ? ['rate' => rtrim(rtrim(number_format(1 / $value, 8, '.', ''), '0'), '.'), 'manual' => false, 'updated_at' => now()->toDateString()] + $row
                        : $row;
                })->all();

                $stillEmpty = collect($preferences['currency_rates'])->contains(fn (array $row): bool => $row['rate'] === '');

                if ($stillEmpty && ! ($preferences['currency_rates_auto'] ?? true)) {
                    throw ValidationException::withMessages(['currency_rates' => 'Enter the rate by hand, or turn automatic updates on.']);
                }

                if ($stillEmpty) {
                    // No connection right now: keep the row without a rate so it fills in on the next refresh, or by hand.
                    unset($preferences['currency_rates_checked_at']);
                }
            }
        }

        $organization->preferences = $preferences;
        $organization->save();

        $this->advanceSequenceFloor(
            'sales_invoice',
            isset($data['invoice_start_number']) ? (int) $data['invoice_start_number'] : null,
        );
        $this->advanceSequenceFloor(
            'purchase_invoice',
            isset($data['purchase_start_number']) ? (int) $data['purchase_start_number'] : null,
        );

        return $this->show();
    }

    public function uploadLogo(UploadWorkspaceLogoRequest $request): JsonResponse
    {
        $context = app(TenantContext::class);

        $this->authorizeSettings($context);

        $data = $request->validated();

        $organization = $context->organization();
        $preferences = $organization->preferences ?? [];
        $oldPath = $preferences['logo_path'] ?? null;
        $extension = strtolower($data['logo']->getClientOriginalExtension() ?: 'png');
        $path = $data['logo']->storeAs(
            'organization-logos/'.$organization->id,
            'logo.'.$extension,
            'local',
        );

        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        $preferences['logo_path'] = $path;
        $organization->preferences = $preferences;
        $organization->touch();
        $organization->save();

        return response()->json([
            'logo_url' => '/api/workspace-settings/logo?v='.$organization->updated_at->timestamp,
        ]);
    }

    public function logo()
    {
        $organization = app(TenantContext::class)->organization();
        $path = $organization->preferences['logo_path'] ?? null;

        abort_unless(
            is_string($path)
            && $path !== ''
            && Storage::disk('local')->exists($path),
            404,
        );

        return Storage::disk('local')->response(
            $path,
            'workspace-logo.'.pathinfo($path, PATHINFO_EXTENSION),
            [
                'Cache-Control' => 'private, max-age=3600',
                'Content-Disposition' => 'inline',
            ],
        );
    }

    private function authorizeSettings(TenantContext $context): void
    {
        $user = request()->user();

        abort_unless(
            $user
            && (
                WorkspaceFeaturePermissions::allows(
                    $user,
                    'workspace.settings.view',
                )
                || WorkspaceFeaturePermissions::allows(
                    $user,
                    'workspace.settings.manage',
                )
                || WorkspaceFeaturePermissions::allows(
                    $user,
                    'workspace.logo.manage',
                )
            ),
            403,
        );
    }

    private function advanceSequenceFloor(string $name, ?int $nextNumber): void
    {
        if ($nextNumber === null) {
            return;
        }

        $sequence = OrganizationSequence::query()->firstOrCreate(
            ['name' => $name],
            ['current_value' => 0],
        );

        $floor = max(0, $nextNumber - 1);

        if ((int) $sequence->current_value < $floor) {
            $sequence->current_value = $floor;
            $sequence->save();
        }
    }
}
