<?php

namespace App\Actions\Mcp;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class RejectMcpApproval
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Reject a pending MCP request. A missing or already-reviewed one is a 404.
     */
    public function execute(User $reviewer, int $approvalId, ?string $note): void
    {
        $updated = DB::table('mcp_approvals')
            ->where('organization_id', $this->tenant->id())->where('id', $approvalId)->where('status', 'pending')
            ->update(['status' => 'rejected', 'reviewed_by' => $reviewer->id, 'review_note' => $note, 'reviewed_at' => now(), 'updated_at' => now()]);

        abort_unless($updated, 404);
    }
}
