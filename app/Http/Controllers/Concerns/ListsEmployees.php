<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The employee account list shared by the faculty and staff pages. */
trait ListsEmployees
{
    private function employeeList(Request $request, string $page, Builder $query, Builder $departments): Response
    {
        $actor = $request->user();

        // Escape LIKE wildcards: \, %, _
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $request->query('search'));

        $employees = $query
            ->with(['user.roles', 'departments'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $sub) => $sub
                ->where('employee_id', 'like', "%{$search}%")
                ->orWhere('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        // One-time delivery of temporary passwords; see docs/Project.md.
        if ($credentials = $request->session()->pull('credentials')) {
            Inertia::flash('credentials', $credentials);
        }

        return Inertia::render($page, [
            'employees' => $employees->getCollection()->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'employee_id' => $employee->employee_id,
                'full_name' => $employee->full_name,
                'position' => $employee->position,
                'roles' => $employee->user->getRoleNames()->all(),
                'departments' => $employee->departments->map(fn (Department $d) => $d->code)->all(),
                'status' => $employee->user->status,
                'can_manage' => $actor->can('manage', $employee),
            ])->all(),
            'pagination' => [
                'last_page' => $employees->lastPage(),
                'from' => $employees->firstItem(),
                'to' => $employees->lastItem(),
                'total' => $employees->total(),
                'links' => $employees->linkCollection()->all(),
            ],
            'departments' => $departments->orderBy('code')->get(['id', 'code', 'name']),
            'filters' => $request->only('search'),
        ]);
    }
}
