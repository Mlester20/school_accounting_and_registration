<?php

namespace App\Actions\Accounts;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SetEmployeeAccountStatus
{
    /** @param 'active'|'inactive' $status */
    public function handle(User $actor, Employee $employee, string $status): void
    {
        abort_unless(in_array($status, ['active', 'inactive'], true), 422, 'Invalid status.');

        Gate::forUser($actor)->authorize('manage', $employee);

        DB::transaction(function () use ($actor, $employee, $status) {
            $user = User::lockForUpdate()->findOrFail($employee->user_fk_id);
            $oldStatus = $user->status;
            $user->update(['status' => $status]);

            if ($status === 'inactive') {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            activity()
                ->causedBy($actor)
                ->performedOn($employee)
                ->withProperties([
                    'employee_id' => $employee->employee_id,
                    'old_status' => $oldStatus,
                    'new_status' => $status,
                ])
                ->log('employee_account_status_changed');
        });
    }
}
