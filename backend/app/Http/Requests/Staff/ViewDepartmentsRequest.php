<?php

namespace App\Http\Requests\Staff;

class ViewDepartmentsRequest extends StaffAccessRequest
{
    protected array $anyOf = ['staff.view', 'staff.team_view'];
}
