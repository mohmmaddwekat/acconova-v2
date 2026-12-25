<?php

namespace App\Http\Controllers\Workspace;

use App\Actions\Organizations\TransferOrganizationOwnership;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\TransferOwnershipRequest;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

class OwnershipTransferController extends Controller
{
    /**
     * Transfer the active workspace to one existing non-Owner member.
     *
     * This operation intentionally requires the current Owner password and an
     * exact workspace-name confirmation because it immediately removes the
     * caller's Owner privileges.
     */
    public function store(
        TransferOwnershipRequest $request,
        TenantContext $context,
        TransferOrganizationOwnership $transferOwnership,
    ): JsonResponse {
        $organization =
            $context->organization();

        $data = $request->validated();

        $result =
            $transferOwnership->execute(
                $request->user(),
                $organization->id,
                (int) $data['target_membership_id'],
                $data['previous_owner_role'],
                isset(
                    $data['previous_owner_workspace_role_id'],
                )
                    ? (int) $data['previous_owner_workspace_role_id']
                    : null,
            );

        return response()->json([
            'transferred' => true,

            'data' => $result,
        ]);
    }
}
