<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    /**
     * Reset the password of, activate or deactivate an employee account.
     *
     * Whoever does a reset sees the temporary password, so it amounts to access
     * to the account. A registrar therefore needs authority over all of it.
     */
    public function manage(User $actor, Employee $employee): bool
    {
        // Nobody manages their own account here; the profile page is for that.
        if ($employee->user_fk_id === $actor->id) {
            return false;
        }

        if ($actor->isAdmin()) {
            return $actor->can('users.manage');
        }

        if (! $actor->isRegistrar() || ! $actor->can('accounts.faculty.create')) {
            return false;
        }

        // Faculty only: an account that also holds a staff role belongs to the admin.
        if ($employee->user->getRoleNames()->all() !== [UserRole::Faculty->value]) {
            return false;
        }

        $departmentIds = $employee->departments->pluck('id');

        return $departmentIds->isNotEmpty()
            && $departmentIds->diff($actor->departmentIds())->isEmpty();
    }
}
