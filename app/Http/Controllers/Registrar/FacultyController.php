<?php

namespace App\Http\Controllers\Registrar;

use App\Actions\Accounts\CreateEmployeeAccount;
use App\Actions\Accounts\ResetEmployeePassword;
use App\Actions\Accounts\SetEmployeeAccountStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ListsEmployees;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registrar\StoreFacultyRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Response;

class FacultyController extends Controller
{
    use ListsEmployees;

    public function index(Request $request): Response
    {
        Gate::authorize('assignRole', [User::class, UserRole::Faculty]);

        return $this->employeeList(
            $request,
            'Registrar/Faculty/Index',
            Employee::facultyInDepartments($request->user()->departmentIds()),
            Department::whereIn('id', $request->user()->departmentIds()),
        );
    }

    public function store(StoreFacultyRequest $request, CreateEmployeeAccount $create): RedirectResponse
    {
        $data = $request->validated();

        $result = $create->handle(
            $request->user(),
            UserRole::Faculty,
            Arr::except($data, 'department_ids'),
            $data['department_ids'],
        );

        return redirect()->route('registrar.faculty.index')->with('credentials', [$result]);
    }

    public function resetPassword(Request $request, int $id, ResetEmployeePassword $reset): RedirectResponse
    {
        $result = $reset->handle($request->user(), $this->findFaculty($request, $id));

        return redirect()->route('registrar.faculty.index')->with('credentials', [$result]);
    }

    public function updateStatus(Request $request, int $id, SetEmployeeAccountStatus $setStatus): RedirectResponse
    {
        $employee = $this->findFaculty($request, $id);
        $validated = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);

        $setStatus->handle($request->user(), $employee, $validated['status']);

        return back();
    }

    /** Faculty outside the registrar's departments are reported as not found. */
    private function findFaculty(Request $request, int $id): Employee
    {
        return Employee::facultyInDepartments($request->user()->departmentIds())->findOrFail($id);
    }
}
