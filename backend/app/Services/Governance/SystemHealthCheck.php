<?php

namespace App\Services\Governance;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Checks that the workspace's database, tables, pages, API routes and storage are in place.
 */
class SystemHealthCheck
{
    private const REQUIRED_TABLES = [
        'invoice_templates', 'recurring_invoice_profiles', 'record_tags', 'record_taggables', 'record_comments',
        'record_attachments', 'record_reminders', 'party_relationship_links', 'party_product_prices',
        'financial_line_fulfillments', 'approval_requests', 'inventory_transfer_requests', 'purchase_requisitions',
        'bank_statement_lines',
    ];

    private const NAMED_ROUTES = [
        'app.finance', 'app.finance.cashflow', 'app.finance.anomalies', 'app.finance.approvals',
        'app.finance.bank-reconciliation', 'app.purchases.requisitions', 'app.parties.intelligence',
        'app.inventory.intelligence', 'app.inventory.transfers', 'app.follow-ups',
    ];

    private const API_URIS = [
        'api/customer-intelligence', 'api/inventory/intelligence', 'api/approval-requests',
        'api/purchase-requisitions', 'api/bank-reconciliation', 'api/inventory/transfer-requests',
    ];

    public function __construct(private TenantContext $tenant) {}

    /**
     * @return array<string, mixed>
     */
    public function run(): array
    {
        $checks = [$this->database(), ...$this->tables(), ...$this->pages(), ...$this->apiRoutes(), $this->storage()];
        $passed = collect($checks)->where('passed', true)->count();

        return [
            'workspace' => ['id' => $this->tenant->id(), 'name' => $this->tenant->organization()->name],
            'summary' => ['passed' => $passed, 'failed' => count($checks) - $passed, 'total' => count($checks)],
            'checks' => $checks,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string}
     */
    private function database(): array
    {
        try {
            $row = DB::selectOne('SELECT 1 AS ok');

            return $this->result('database_connection', 'Database connection', (int) ($row->ok ?? 0) === 1, DB::connection()->getDriverName());
        } catch (Throwable $exception) {
            return $this->result('database_connection', 'Database connection', false, class_basename($exception).': '.$exception->getMessage());
        }
    }

    /**
     * @return list<array{key: string, label: string, passed: bool, detail: string}>
     */
    private function tables(): array
    {
        return array_map(function (string $table): array {
            $exists = Schema::hasTable($table);

            return $this->result('table:'.$table, 'Table '.$table, $exists, $exists ? 'ready' : 'missing migration/table');
        }, self::REQUIRED_TABLES);
    }

    /**
     * @return list<array{key: string, label: string, passed: bool, detail: string}>
     */
    private function pages(): array
    {
        return array_map(function (string $name): array {
            $exists = Route::has($name);

            return $this->result('route:'.$name, 'Route '.$name, $exists, $exists ? route($name, [], false) : 'missing');
        }, self::NAMED_ROUTES);
    }

    /**
     * @return list<array{key: string, label: string, passed: bool, detail: string}>
     */
    private function apiRoutes(): array
    {
        $registered = collect(Route::getRoutes())->map(fn ($route): string => $route->uri())->all();

        return array_map(function (string $uri) use ($registered): array {
            $found = in_array($uri, $registered, true);

            return $this->result('api:'.$uri, 'API /'.$uri, $found, $found ? 'registered' : 'missing');
        }, self::API_URIS);
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string}
     */
    private function storage(): array
    {
        return $this->result('storage', 'Laravel storage writable', is_writable(storage_path()), storage_path());
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string}
     */
    private function result(string $key, string $label, bool $passed, string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'passed' => $passed, 'detail' => $detail];
    }
}
