<?php

namespace Tests\Feature\Registrar;

use App\Enums\Sex;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FacultyAccountTest extends TestCase
{
    use RefreshDatabase;

    private Department $ccs;

    private Department $business;

    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->ccs = Department::create(['code' => 'CS', 'name' => 'College of Computer Studies']);
        $this->business = Department::create(['code' => 'BUS', 'name' => 'College of Business']);

        $this->registrar = $this->makeEmployee('EMP-0002', ['registrar'], [$this->ccs])->user;
    }

    private function makeEmployee(string $id, array $roles, array $departments = []): Employee
    {
        $user = User::create(['user_id' => $id, 'password' => 'password', 'status' => 'active', 'must_change_password' => false]);
        $user->assignRole($roles);

        $employee = Employee::create(['user_fk_id' => $user->id, 'employee_id' => $id, 'first_name' => 'Test', 'last_name' => $id, 'sex' => Sex::Male]);
        $employee->departments()->attach(collect($departments)->pluck('id'));

        return $employee;
    }

    private function form(array $overrides = []): array
    {
        return $overrides + [
            'first_name' => 'Ana',
            'middle_name' => '',
            'last_name' => 'Garcia',
            'suffix' => '',
            'sex' => 'female',
            'contact_number' => '09171234567',
            'position' => 'Instructor',
            'department_ids' => [$this->ccs->id],
        ];
    }

    private function create(array $overrides = [])
    {
        return $this->actingAs($this->registrar)->post(route('registrar.faculty.store'), $this->form($overrides));
    }

    #[Test]
    public function registrar_creates_a_faculty_account_with_the_next_employee_id(): void
    {
        $this->makeEmployee('EMP-0009', ['faculty'], [$this->ccs])->delete();

        $this->create()->assertRedirect(route('registrar.faculty.index'))->assertSessionHas('credentials');

        $credentials = session('credentials')[0];
        $this->assertSame('EMP-0010', $credentials['user_id']);

        $user = User::where('user_id', 'EMP-0010')->sole();
        $this->assertSame(['faculty'], $user->getRoleNames()->all());
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check($credentials['temporary_password'], $user->password));
        $this->assertSame([$this->ccs->id], $user->departmentIds());

        $log = DB::table('activity_log')->where('description', 'employee_account_created')->sole();
        $this->assertStringNotContainsString($credentials['temporary_password'], $log->properties);
    }

    #[Test]
    public function temporary_password_is_delivered_once_through_flash(): void
    {
        $this->create();
        $password = session('credentials')[0]['temporary_password'];

        $first = $this->get(route('registrar.faculty.index'));
        $this->assertSame($password, $first->viewData('page')['flash']['credentials'][0]['temporary_password']);
        $this->assertArrayNotHasKey('credentials', $first->viewData('page')['props']);

        $second = $this->get(route('registrar.faculty.index'));
        $this->assertArrayNotHasKey('credentials', $second->viewData('page')['flash'] ?? []);
    }

    #[Test]
    public function registrar_cannot_assign_another_department_or_none(): void
    {
        $this->create(['department_ids' => [$this->business->id]])->assertSessionHasErrors('department_ids.0');
        $this->create(['department_ids' => []])->assertSessionHasErrors('department_ids');

        $this->assertSame(1, Employee::count());
    }

    #[Test]
    public function a_role_sent_with_the_form_is_ignored(): void
    {
        $this->create(['role' => 'admin']);

        $this->assertSame(['faculty'], User::where('user_id', 'EMP-0003')->sole()->getRoleNames()->all());
    }

    #[Test]
    public function list_shows_only_faculty_of_the_registrars_departments(): void
    {
        $this->makeEmployee('EMP-0003', ['faculty'], [$this->ccs]);
        $this->makeEmployee('EMP-0004', ['faculty'], [$this->business]);
        $this->makeEmployee('EMP-0005', ['faculty'], [$this->ccs, $this->business]);
        $this->makeEmployee('EMP-0006', ['accounting'], [$this->ccs]);

        $props = $this->actingAs($this->registrar)->get(route('registrar.faculty.index'))->viewData('page')['props'];
        $manageable = array_column($props['employees'], 'can_manage', 'employee_id');

        $this->assertSame(['EMP-0003' => true, 'EMP-0005' => false], $manageable);
        $this->assertSame(['CS'], collect($props['departments'])->pluck('code')->all());
    }

    #[Test]
    public function registrar_resets_and_toggles_a_faculty_account(): void
    {
        $faculty = $this->makeEmployee('EMP-0003', ['faculty'], [$this->ccs]);
        $oldHash = $faculty->user->password;
        $this->actingAs($this->registrar);

        $this->post(route('registrar.faculty.reset-password', $faculty->id))->assertSessionHas('credentials');
        $user = $faculty->user()->first();
        $this->assertNotSame($oldHash, $user->password);
        $this->assertTrue($user->must_change_password);

        $this->put(route('registrar.faculty.status', $faculty->id), ['status' => 'inactive'])->assertSessionHasNoErrors();
        $this->assertSame('inactive', $faculty->user()->first()->status);

        // A reset must not quietly re-enable a deactivated account.
        $this->post(route('registrar.faculty.reset-password', $faculty->id));
        $this->assertSame('inactive', $faculty->user()->first()->status);
    }

    #[Test]
    public function registrar_cannot_manage_accounts_outside_their_authority(): void
    {
        $otherDepartment = $this->makeEmployee('EMP-0003', ['faculty'], [$this->business]);
        $shared = $this->makeEmployee('EMP-0004', ['faculty'], [$this->ccs, $this->business]);
        $facultyAndAccounting = $this->makeEmployee('EMP-0005', ['faculty', 'accounting'], [$this->ccs]);
        $admin = $this->makeEmployee('EMP-0006', ['admin'], [$this->ccs]);

        $this->actingAs($this->registrar);

        foreach ([[$otherDepartment, 404], [$shared, 403], [$facultyAndAccounting, 403], [$admin, 404]] as [$employee, $status]) {
            $this->post(route('registrar.faculty.reset-password', $employee->id))->assertStatus($status);
            $this->put(route('registrar.faculty.status', $employee->id), ['status' => 'inactive'])->assertStatus($status);
            $this->assertSame('active', $employee->user()->first()->status);
        }
    }

    #[Test]
    public function other_roles_cannot_use_the_faculty_pages(): void
    {
        foreach (['admin' => 'EMP-0011', 'accounting' => 'EMP-0012', 'faculty' => 'EMP-0013'] as $role => $id) {
            $user = $this->makeEmployee($id, [$role], [$this->ccs])->user;

            $this->actingAs($user)->get(route('registrar.faculty.index'))->assertForbidden();
            $this->actingAs($user)->post(route('registrar.faculty.store'), $this->form())->assertForbidden();
        }
    }
}
