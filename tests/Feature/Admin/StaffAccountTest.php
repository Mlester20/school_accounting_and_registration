<?php

namespace Tests\Feature\Admin;

use App\Enums\Sex;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StaffAccountTest extends TestCase
{
    use RefreshDatabase;

    private Department $ccs;

    private Employee $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->ccs = Department::create(['code' => 'CS', 'name' => 'College of Computer Studies']);
        $this->admin = $this->makeEmployee('EMP-0001', 'admin');
    }

    private function makeEmployee(string $id, string $role): Employee
    {
        $user = User::create(['user_id' => $id, 'password' => 'password', 'status' => 'active', 'must_change_password' => false]);
        $user->assignRole($role);

        return Employee::create(['user_fk_id' => $user->id, 'employee_id' => $id, 'first_name' => 'Test', 'last_name' => $id, 'sex' => Sex::Male]);
    }

    private function create(array $overrides = [])
    {
        return $this->actingAs($this->admin->user)->post(route('admin.staff.store'), $overrides + [
            'role' => 'accounting',
            'first_name' => 'Juan',
            'last_name' => 'Cruz',
            'sex' => 'male',
            'department_ids' => [],
        ]);
    }

    #[Test]
    public function admin_creates_each_staff_role(): void
    {
        $this->create(['role' => 'registrar', 'department_ids' => [$this->ccs->id]])->assertSessionHas('credentials');
        $this->create(['role' => 'accounting'])->assertSessionHas('credentials');
        $this->create(['role' => 'admin'])->assertSessionHas('credentials');

        foreach (['EMP-0002' => 'registrar', 'EMP-0003' => 'accounting', 'EMP-0004' => 'admin'] as $id => $role) {
            $user = User::where('user_id', $id)->sole();
            $this->assertSame([$role], $user->getRoleNames()->all());
            $this->assertTrue($user->must_change_password);
        }

        $this->assertSame([$this->ccs->id], User::where('user_id', 'EMP-0002')->sole()->departmentIds());
    }

    #[Test]
    public function departments_are_required_for_registrars_and_ignored_for_others(): void
    {
        $this->create(['role' => 'registrar'])->assertSessionHasErrors('department_ids');
        $this->create(['role' => 'accounting', 'department_ids' => [$this->ccs->id]])->assertSessionHasNoErrors();

        $this->assertSame([], User::where('user_id', 'EMP-0002')->sole()->departmentIds());
    }

    #[Test]
    public function admin_cannot_create_faculty_or_student_accounts(): void
    {
        $this->create(['role' => 'faculty'])->assertSessionHasErrors('role');
        $this->create(['role' => 'student'])->assertSessionHasErrors('role');

        $this->assertSame(1, User::count());
    }

    #[Test]
    public function admin_lists_everyone_and_can_manage_all_but_themselves(): void
    {
        $this->makeEmployee('EMP-0002', 'faculty');

        $props = $this->actingAs($this->admin->user)->get(route('admin.staff.index'))->viewData('page')['props'];

        $this->assertSame(['EMP-0001' => false, 'EMP-0002' => true], array_column($props['employees'], 'can_manage', 'employee_id'));
    }

    #[Test]
    public function admin_resets_and_toggles_another_account(): void
    {
        $faculty = $this->makeEmployee('EMP-0002', 'faculty');
        $this->actingAs($this->admin->user);

        $this->post(route('admin.staff.reset-password', $faculty->id))->assertSessionHas('credentials');
        $this->assertTrue($faculty->user()->first()->must_change_password);

        $this->put(route('admin.staff.status', $faculty->id), ['status' => 'inactive']);
        $this->assertSame('inactive', $faculty->user()->first()->status);
    }

    #[Test]
    public function admin_cannot_deactivate_or_reset_themselves(): void
    {
        $this->actingAs($this->admin->user);

        $this->put(route('admin.staff.status', $this->admin->id), ['status' => 'inactive'])->assertForbidden();
        $this->post(route('admin.staff.reset-password', $this->admin->id))->assertForbidden();

        $this->assertSame('active', $this->admin->user()->first()->status);
    }

    #[Test]
    public function only_admins_can_use_the_staff_pages(): void
    {
        foreach (['registrar' => 'EMP-0002', 'accounting' => 'EMP-0003', 'faculty' => 'EMP-0004'] as $role => $id) {
            $user = $this->makeEmployee($id, $role)->user;

            $this->actingAs($user)->get(route('admin.staff.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.staff.store'), [])->assertForbidden();
            $this->actingAs($user)->put(route('admin.staff.status', $this->admin->id), ['status' => 'inactive'])->assertForbidden();
        }
    }
}
