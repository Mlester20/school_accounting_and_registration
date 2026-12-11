<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Accounts\CreateEmployeeAccount;
use App\Actions\Accounts\ResetEmployeePassword;
use App\Actions\Accounts\SetEmployeeAccountStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ListsEmployees;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStaffRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Response;

class StaffController extends Controller
{
    use ListsEmployees;

    /** Lists every employee: faculty a registrar cannot manage fall to the admin. */
    public function index(Request $request): Response
    {
        Gate::authorize('assignRole', [User::class, UserRole::Registrar]);

        return $this->employeeList($request, 'Admin/Staff/Index', Employee::query(), Department::query());
    }

    public function store(StoreStaffRequest $request, CreateEmployeeAccount $create): RedirectResponse
    {
        $data = $request->validated();

        $result = $create->handle(
            $request->user(),
            UserRole::from($data['role']),
            Arr::except($data, ['role', 'department_ids']),
            $data['department_ids'] ?? [],
        );

        return redirect()->route('admin.staff.index')->with('credentials', [$result]);
    }

    public function resetPassword(Request $request, int $id, ResetEmployeePassword $reset): RedirectResponse
    {
        $result = $reset->handle($request->user(), Employee::findOrFail($id));

        return redirect()->route('admin.staff.index')->with('credentials', [$result]);
    }

    public function updateStatus(Request $request, int $id, SetEmployeeAccountStatus $setStatus): RedirectResponse
    {
        $employee = Employee::findOrFail($id);
        $validated = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);

        $setStatus->handle($request->user(), $employee, $validated['status']);

        return back();
    }
}
