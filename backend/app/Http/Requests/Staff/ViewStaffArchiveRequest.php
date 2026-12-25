<?php

namespace App\Http\Requests\Staff;

class ViewStaffArchiveRequest extends StaffAccessRequest
{
    protected array $anyOf = ['staff.manage', 'staff.team_manage'];
}
