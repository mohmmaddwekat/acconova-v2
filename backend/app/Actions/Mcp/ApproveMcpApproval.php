<?php

namespace App\Actions\Mcp;

use App\Models\User;
use App\Services\Mcp\McpExecutor;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ApproveMcpApproval
{
    public function __construct(private TenantContext $tenant, private McpExecutor $executor) {}

    /**
     * Approve a pending MCP request and run it as the key's owner (or the reviewer, for requests without a key).
     * The request is claimed first so two reviewers cannot run it twice, and a failed run is recorded as failed.
     *
     * @return mixed what the approved capability returned
     *
     * @throws ValidationException when the approval expired or its key or key owner is no longer valid
     */
    public function execute(User $reviewer, int $approvalId, ?string $note): mixed
    {
        $orgId = $this->tenant->id();

        $row = DB::table('mcp_approvals')->where('organization_id', $orgId)->where('id', $approvalId)->where('status', 'pending')->first();
        abort_unless($row, 404);

        if ($row->expires_at && now()->isAfter($row->expires_at)) {
            DB::table('mcp_approvals')->where('organization_id', $orgId)->where('id', $row->id)->where('status', 'pending')
                ->update(['status' => 'expired', 'updated_at' => now()]);

            throw ValidationException::withMessages(['approval' => ['This approval has expired.']]);
        }

        [$token, $executionUser] = $this->executionContext($row, $reviewer);

        $claimed = DB::table('mcp_approvals')->where('organization_id', $orgId)->where('id', $row->id)->where('status', 'pending')->update([
            'status' => 'processing',
            'reviewed_by' => $reviewer->id,
            'review_note' => $note,
            'reviewed_at' => now(),
            'updated_at' => now(),
        ]);

        abort_unless($claimed === 1, 409, 'This MCP approval is already being processed.');

        try {
            $result = $this->executor->execute($row->capability, json_decode((string) $row->input, true) ?: [], $executionUser, $token, false, true);
        } catch (Throwable $exception) {
            DB::table('mcp_approvals')->where('organization_id', $orgId)->where('id', $row->id)->where('status', 'processing')->update([
                'status' => 'failed',
                'review_note' => $note ?? 'Execution failed. Review the MCP audit log before retrying.',
                'updated_at' => now(),
            ]);

            throw $exception;
        }

        DB::table('mcp_approvals')->where('organization_id', $orgId)->where('id', $row->id)->where('status', 'processing')
            ->update(['status' => 'approved', 'updated_at' => now()]);

        return $result;
    }

    /**
     * @return array{0: ?object, 1: ?User} the originating key and the user to run as
     *
     * @throws ValidationException
     */
    private function executionContext(object $row, User $reviewer): array
    {
        if (! $row->mcp_access_token_id) {
            return [null, $reviewer];
        }

        $orgId = $this->tenant->id();
        $token = DB::table('mcp_access_tokens')->where('organization_id', $orgId)->where('id', $row->mcp_access_token_id)->whereNull('revoked_at')->first();

        if (! $token || ($token->expires_at && now()->isAfter($token->expires_at))) {
            throw ValidationException::withMessages(['approval' => ['The originating MCP key is no longer active.']]);
        }

        $owner = User::query()->find($token->user_id);
        $stillMember = $owner && DB::table('memberships')->where('organization_id', $orgId)->where('user_id', $owner->id)->exists();

        if (! $stillMember) {
            throw ValidationException::withMessages(['approval' => ['The MCP key owner no longer has access to this workspace.']]);
        }

        return [$token, $owner];
    }
}
