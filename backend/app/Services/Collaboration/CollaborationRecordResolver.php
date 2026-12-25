<?php

namespace App\Services\Collaboration;

use App\Http\Controllers\Staff\StaffController;
use App\Models\FinancialDocument;
use App\Models\Party;
use App\Models\Product;
use App\Models\StaffMember;
use App\Models\Task;
use App\Services\Finance\FinanceAuthorization;
use App\Support\TaskAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Finds the record a collaboration action targets and builds its party relationships and links.
 */
class CollaborationRecordResolver
{
    /** @var array<string, class-string<Model>> */
    public const TYPES = [
        'party' => Party::class,
        'product' => Product::class,
        'document' => FinancialDocument::class,
        'task' => Task::class,
        'staff' => StaffMember::class,
    ];

    public function resolveRecord(
        Request $request,
        string $type,
        int $recordId,
        bool $write,
    ): Model {
        abort_unless(isset(self::TYPES[$type]), 404);

        if ($type === 'party') {
            $record = Party::withTrashed()->findOrFail($recordId);
            Gate::authorize($write ? 'update' : 'view', $record);

            return $record;
        }

        if ($type === 'product') {
            $record = Product::withTrashed()->findOrFail($recordId);
            Gate::authorize($write ? 'update' : 'view', $record);

            return $record;
        }

        if ($type === 'document') {
            $record = FinancialDocument::query()->findOrFail($recordId);
            FinanceAuthorization::authorize(
                $request->user(),
                $record->isSale()
                    ? ($write ? 'finance.sales.manage' : 'finance.sales.view')
                    : ($write ? 'finance.purchases.manage' : 'finance.purchases.view'),
            );

            return $record;
        }

        if ($type === 'task') {
            $record = TaskAccess::applyVisible(
                Task::query(),
                $request->user(),
            )->findOrFail($recordId);

            if ($write) {
                abort_unless(
                    TaskAccess::canUpdate($record, $request->user()),
                    403,
                );
            }

            return $record;
        }

        $record = StaffMember::query()->findOrFail($recordId);

        abort_unless(
            StaffController::canView($record),
            403,
        );

        if ($write) {
            abort_unless(
                StaffController::canManage($record),
                403,
            );
        }

        return $record;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function partyRelationships(
        int $partyId,
    ): array {
        $organizationId = app(TenantContext::class)->id();

        return DB::table('party_relationship_links as l')
            ->join('parties as person', 'person.id', '=', 'l.person_party_id')
            ->join('parties as company', 'company.id', '=', 'l.company_party_id')
            ->where('l.organization_id', $organizationId)
            ->where(function ($query) use ($partyId): void {
                $query
                    ->where('l.person_party_id', $partyId)
                    ->orWhere('l.company_party_id', $partyId);
            })
            ->orderByDesc('l.is_primary')
            ->orderBy('l.id')
            ->get([
                'l.id',
                'l.person_party_id',
                'l.company_party_id',
                'l.title',
                'l.department',
                'l.is_primary',
                'person.name as person_name',
                'person.email as person_email',
                'company.company_name as company_name',
            ])
            ->map(fn ($row) => [
                'id' => $row->id,
                'person_party_id' => $row->person_party_id,
                'company_party_id' => $row->company_party_id,
                'person_name' => $row->person_name,
                'person_email' => $row->person_email,
                'company_name' => $row->company_name,
                'title' => $row->title,
                'department' => $row->department,
                'is_primary' => (bool) $row->is_primary,
            ])
            ->all();
    }

    public function recordUrl(
        string $type,
        int $recordId,
    ): string {
        return match ($type) {
            'party' => '/app/parties?focus='.$recordId,
            'product' => '/app/products?focus='.$recordId,
            'task' => '/app/task-management/'.$recordId,
            'staff' => '/app/staff/directory?staff='.$recordId,
            'document' => $this->documentUrl($recordId),
            default => '/app',
        };
    }

    public function documentUrl(
        int $recordId,
    ): string {
        $document = FinancialDocument::query()->find($recordId);

        if (! $document) {
            return '/app/invoices';
        }

        return $document->isSale()
            ? '/app/invoices/sales/'.$document->id
            : '/app/invoices/purchases/'.$document->id;
    }
}
