<?php

namespace App\Actions\Accounts;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Creates an employee record and its login together, with a generated ID.
 */
class CreateEmployeeAccount
{
    /**
     * @param  array<string, mixed>  $profile  Validated personal details.
     * @param  array<int, int>  $departmentIds
     * @return array{employee_id: string, user_id: string, name: string, temporary_password: string}
     */
    public function handle(User $actor, UserRole $role, array $profile, array $departmentIds): array
    {
        Gate::forUser($actor)->authorize('assignRole', [User::class, $role]);

        if (! $actor->isAdmin()) {
            abort_if(array_diff($departmentIds, $actor->departmentIds()) !== [], 403);
        }

        // The lock stops two people from being handed the same ID.
        return Cache::lock('employee-id', 10)->block(5, fn () => DB::transaction(
            function () use ($actor, $role, $profile, $departmentIds) {
                $employeeId = $this->nextId();
                $temporaryPassword = Str::password(10, symbols: false);

                $user = User::create([
                    'user_id' => $employeeId,
                    'password' => $temporaryPassword,
                    'status' => 'active',
                    'must_change_password' => true,
                ]);
                $user->assignRole($role->value);

                $employee = Employee::create($profile + [
                    'user_fk_id' => $user->id,
                    'employee_id' => $employeeId,
                ]);
                $employee->departments()->attach($departmentIds);

                activity()
                    ->causedBy($actor)
                    ->performedOn($employee)
                    ->withProperties(['employee_id' => $employeeId, 'role' => $role->value])
                    ->log('employee_account_created');

                return [
                    'employee_id' => $employeeId,
                    'user_id' => $employeeId,
                    'name' => $employee->full_name,
                    'temporary_password' => $temporaryPassword,
                ];
            }
        ));
    }

    /** The next EMP-NNNN. Deleted employees keep their numbers. */
    private function nextId(): string
    {
        $highest = Employee::withTrashed()->pluck('employee_id')
            ->merge(User::where('user_id', 'like', 'EMP-%')->pluck('user_id'))
            ->map(fn (string $id) => (int) Str::after($id, 'EMP-'))
            ->max() ?? 0;

        return sprintf('EMP-%04d', $highest + 1);
    }
}
