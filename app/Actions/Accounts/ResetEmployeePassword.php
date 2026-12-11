<?php

namespace App\Actions\Accounts;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Issues a new temporary password. A deactivated account stays deactivated.
 */
class ResetEmployeePassword
{
    /** @return array{employee_id: string, user_id: string, name: string, temporary_password: string} */
    public function handle(User $actor, Employee $employee): array
    {
        Gate::forUser($actor)->authorize('manage', $employee);

        return DB::transaction(function () use ($actor, $employee) {
            $user = User::lockForUpdate()->findOrFail($employee->user_fk_id);
            $temporaryPassword = Str::password(10, symbols: false);

            // A new remember token also signs out "remember me" cookies.
            $user->forceFill([
                'password' => $temporaryPassword,
                'must_change_password' => true,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('sessions')->where('user_id', $user->id)->delete();

            activity()
                ->causedBy($actor)
                ->performedOn($employee)
                ->withProperties(['employee_id' => $employee->employee_id])
                ->log('employee_password_reset');

            return [
                'employee_id' => $employee->employee_id,
                'user_id' => $user->user_id,
                'name' => $employee->full_name,
                'temporary_password' => $temporaryPassword,
            ];
        });
    }
}
