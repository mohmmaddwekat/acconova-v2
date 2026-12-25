<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\AcceptStaffInvitationRequest;
use App\Http\Requests\Staff\InviteStaffMemberRequest;
use App\Services\Staff\StaffInvitations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffInvitationController extends Controller
{
    public function store(InviteStaffMemberRequest $request, string $staff, StaffInvitations $invitations): JsonResponse
    {
        return $invitations->invite($staff, $request->validated('workspace_role_id'));
    }

    public function show(Request $request, string $token, StaffInvitations $invitations): Response
    {
        $details = $invitations->details($token);
        $request->session()->put('staff_invitation_return', route('staff.invitation', ['token' => $token], false));

        return Inertia::render('StaffInvitation', ['invitation' => $details]);
    }

    public function accept(AcceptStaffInvitationRequest $request, string $token, StaffInvitations $invitations): JsonResponse
    {
        return response()->json(['url' => $invitations->accept($request, $request->user(), $request->invite())]);
    }
}
