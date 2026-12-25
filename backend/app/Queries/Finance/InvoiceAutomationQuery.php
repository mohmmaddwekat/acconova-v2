<?php

namespace App\Queries\Finance;

use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Saved invoice templates and recurring invoice profiles of the workspace.
 * They have no models, so they are read as plain rows.
 */
class InvoiceAutomationQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @return Collection<int, object>
     */
    public function templates(?string $kind): Collection
    {
        return DB::table('invoice_templates')
            ->where('organization_id', $this->tenant->id())
            ->when($kind, fn ($query, $kind) => $query->where('kind', $kind))
            ->latest('id')
            ->get(['id', 'name', 'kind', 'source_document_id', 'created_at', 'updated_at']);
    }

    /**
     * @return Collection<int, object>
     */
    public function recurring(?string $kind): Collection
    {
        return DB::table('recurring_invoice_profiles')
            ->where('organization_id', $this->tenant->id())
            ->when($kind, fn ($query, $kind) => $query->where('kind', $kind))
            ->orderByDesc('active')
            ->orderBy('next_run_on')
            ->get(['id', 'name', 'kind', 'source_document_id', 'frequency', 'interval', 'next_run_on', 'ends_on', 'active', 'last_generated_on', 'created_at', 'updated_at']);
    }

    /**
     * @throws HttpException 404 when it is not the workspace's
     */
    public function template(int $id): object
    {
        $row = DB::table('invoice_templates')->where('organization_id', $this->tenant->id())->where('id', $id)->first();

        abort_unless($row, 404);

        return $row;
    }

    /**
     * @throws HttpException 404 when it is not the workspace's
     */
    public function profile(int $id): object
    {
        $row = DB::table('recurring_invoice_profiles')->where('organization_id', $this->tenant->id())->where('id', $id)->first();

        abort_unless($row, 404);

        return $row;
    }
}
