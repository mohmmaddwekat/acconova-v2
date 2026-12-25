<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\UpdateDepartment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ManageDepartmentRequest;
use App\Http\Requests\Staff\ViewDepartmentsRequest;
use App\Models\Department;
use App\Queries\Staff\DepartmentsQuery;
use Illuminate\Http\JsonResponse;

class DepartmentController extends Controller
{
    public function index(ViewDepartmentsRequest $request, DepartmentsQuery $departments): JsonResponse
    {
        return response()->json($departments->overview());
    }

    public function store(ManageDepartmentRequest $request): JsonResponse
    {
        return response()->json(['data' => Department::create($request->validated())], 201);
    }

    public function update(ManageDepartmentRequest $request, string $department, UpdateDepartment $update): JsonResponse
    {
        return response()->json(['data' => $update->execute($department, $request->validated())]);
    }
}
