<?php

namespace Tests\Feature\Registrar;

use App\Enums\Sex;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Program;
use App\Models\Student;
use App\Models\TempImport;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'student_id,first_name,middle_name,last_name,suffix,sex,contact_number,program_code,year_level';

    private User $registrar;

    private Program $programBsit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('private');

        $ccs = Department::create(['code' => 'CS', 'name' => 'College of Computer Studies']);
        $business = Department::create(['code' => 'BUS', 'name' => 'College of Business']);

        $this->programBsit = Program::create(['department_id' => $ccs->id, 'code' => 'BSIT', 'name' => 'BS Information Technology', 'years_to_complete' => 4]);
        Program::create(['department_id' => $business->id, 'code' => 'BSA', 'name' => 'BS Accountancy', 'years_to_complete' => 4]);

        $this->registrar = $this->makeUser('EMP-0002', 'registrar', $ccs);
    }

    private function makeUser(string $userId, string $role, ?Department $department = null): User
    {
        $user = User::create(['user_id' => $userId, 'password' => 'password', 'status' => 'active', 'must_change_password' => false]);
        $user->assignRole($role);

        if ($role !== 'student') {
            $employee = Employee::create([
                'user_fk_id' => $user->id,
                'employee_id' => $userId,
                'first_name' => 'Test',
                'last_name' => ucfirst($role),
                'sex' => Sex::Male,
                'position' => ucfirst($role),
            ]);

            if ($department) {
                $employee->departments()->attach($department->id);
            }
        }

        return $user;
    }

    private function row(string $studentId = '2025-00001'): string
    {
        return "{$studentId},Juan,Dela,Cruz,,male,09171234567,BSIT,1";
    }

    private function csv(string $content, string $name = 'students.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function upload(array $rows, string $header = self::HEADER, string $eol = "\n", string $prefix = ''): TestResponse
    {
        return $this->actingAs($this->registrar)->post(route('registrar.students.import.upload'), [
            'file' => $this->csv($prefix.implode($eol, [$header, ...$rows])),
        ]);
    }

    /** Uploads rows and returns the token of the pending import. */
    private function pending(array $rows): string
    {
        $this->upload($rows)->assertSessionHasNoErrors();

        return TempImport::latest('id')->value('token');
    }

    /** @return array<string, mixed> */
    private function preview(array $rows): array
    {
        $token = $this->pending($rows);

        return $this->get(route('registrar.students.import.show', $token))
            ->assertOk()
            ->viewData('page')['props']['preview'];
    }

    private function commit(string $token): TestResponse
    {
        return $this->actingAs($this->registrar)->post(route('registrar.students.import.commit', $token));
    }

    #[Test]
    public function upload_redirects_to_a_preview_that_writes_no_students(): void
    {
        $this->upload([$this->row()])
            ->assertRedirect(route('registrar.students.import.show', TempImport::value('token')));

        $this->get(route('registrar.students.import.show', TempImport::value('token')))
            ->assertInertia(fn ($page) => $page
                ->component('Registrar/Students/Import')
                ->where('preview.total', 1)
                ->where('preview.valid', 1)
                ->where('preview.invalid', 0));

        $this->assertSame(0, Student::count());
        Storage::disk('private')->assertExists(TempImport::first()->path());
    }

    #[Test]
    public function commit_imports_valid_rows_normalized_and_reports_the_rest(): void
    {
        $token = $this->pending([
            $this->row('2025-00001'),
            ' 2025-00002 , Maria ,,Reyes,Jr,F,,bsit,2',
            'BAD,Juan,,Cruz,,male,,BSIT,1',
        ]);

        $this->commit($token)
            ->assertRedirect(route('registrar.students.index'))
            ->assertSessionHas('import_result', fn (array $result) => $result['imported'] === 2
                && $result['skipped'] === 1
                && $result['errors'][0]['row'] === 4);

        $this->assertDatabaseHas('students', [
            'student_id' => '2025-00002',
            'first_name' => 'Maria',
            'middle_name' => null,
            'sex' => 'female',
            'contact_number' => null,
            'program_id' => $this->programBsit->id,
            'year_level' => 2,
        ]);
        $this->assertSame(2, Student::count());
        $this->assertSame(0, TempImport::count());
        Storage::disk('private')->assertMissing(TempImport::pathFor($token));
    }

    #[Test]
    public function invalid_rows_are_reported_with_spreadsheet_row_numbers(): void
    {
        $preview = $this->preview([
            'BAD,Juan,,Cruz,,male,,BSIT,1',                  // row 2
            '2025-00001,Juan,,Cruz,,x,,BSIT,1',              // row 3
            '',                                              // row 4 (blank, ignored)
            '2025-00002,Juan,,Cruz,,male,12345,BSIT,1',      // row 5
            '2025-00003,Juan,,Cruz,,male,,BSIT,9',           // row 6
            '2025-00004,Juan,,,,male,,BSIT,1',               // row 7: no last name
            '2025-00005,Juan,,Cruz,,male',                   // row 8: short row
        ]);

        $this->assertSame(6, $preview['total']);
        $this->assertSame(0, $preview['valid']);
        $this->assertSame([2, 3, 5, 6, 7, 8], array_column($preview['rowErrors'], 'row'));
        $this->assertStringContainsString('last name', $preview['rowErrors'][4]['reason']);
    }

    #[Test]
    public function another_departments_program_looks_the_same_as_an_unknown_one(): void
    {
        $preview = $this->preview([
            '2025-00001,Juan,,Cruz,,male,,BSA,1',
            '2025-00002,Juan,,Cruz,,male,,NOPE,1',
        ]);

        $this->assertSame(['unknown program', 'unknown program'], array_column($preview['rowErrors'], 'reason'));
    }

    #[Test]
    public function repeated_and_already_taken_student_ids_are_rejected(): void
    {
        $existing = ['first_name' => 'A', 'last_name' => 'B', 'sex' => Sex::Male, 'year_level' => 1, 'program_id' => $this->programBsit->id];
        Student::create(['student_id' => '2025-00002'] + $existing);
        Student::create(['student_id' => '2025-00003'] + $existing)->delete();
        $this->makeUser('2025-00004', 'student');

        $preview = $this->preview([
            $this->row('2025-00001'),
            $this->row('2025-00001'),
            $this->row('2025-00002'),
            $this->row('2025-00003'),
            $this->row('2025-00004'),
        ]);

        $this->assertSame(1, $preview['valid']);
        $this->assertSame([3, 4, 5, 6], array_column($preview['rowErrors'], 'row'));
        $this->assertStringContainsString('first seen on row 2', $preview['rowErrors'][0]['reason']);
    }

    #[Test]
    public function excel_style_files_parse(): void
    {
        $this->upload(
            ['2025-00001,"Juan, Jr.",,Muñoz,,male,,BSIT,1'],
            eol: "\r\n",
            prefix: "\xEF\xBB\xBF",
        )->assertSessionHasNoErrors();

        $this->commit(TempImport::value('token'));

        $this->assertDatabaseHas('students', ['first_name' => 'Juan, Jr.', 'last_name' => 'Muñoz']);
    }

    #[Test]
    public function formula_like_values_are_stored_as_plain_text(): void
    {
        $this->commit($this->pending(['2025-00001,"=1+1",,Cruz,,male,,BSIT,1']));

        $this->assertDatabaseHas('students', ['first_name' => '=1+1']);
    }

    #[Test]
    public function unusable_files_are_rejected_and_nothing_is_stored(): void
    {
        $tooManyRows = implode("\n", [self::HEADER, ...array_map(fn ($i) => $this->row(sprintf('2025-%05d', $i)), range(1, 2001))]);

        $files = [
            'wrong header' => $this->csv("student_id,first_name\n2025-00001,Juan"),
            'duplicated column' => $this->csv(self::HEADER.",sex\n".$this->row().',male'),
            'no data rows' => $this->csv(self::HEADER."\n"),
            'not UTF-8' => $this->csv(self::HEADER."\n2025-00001,Juan,,Mu\xF1oz,,male,,BSIT,1"),
            'too many rows' => $this->csv($tooManyRows),
            'over 2 MB' => UploadedFile::fake()->create('students.csv', 2049, 'text/csv'),
            'not a csv' => UploadedFile::fake()->create('students.pdf', 10),
        ];

        foreach ($files as $case => $file) {
            $this->actingAs($this->registrar)
                ->post(route('registrar.students.import.upload'), ['file' => $file])
                ->assertSessionHasErrors('file');

            $this->assertSame(0, TempImport::count(), $case);
        }

        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    #[Test]
    public function cancelling_imports_nothing_and_removes_the_file(): void
    {
        $token = $this->pending([$this->row()]);

        $this->delete(route('registrar.students.import.destroy', $token))
            ->assertRedirect(route('registrar.students.index'));

        $this->assertSame(0, Student::count());
        $this->assertSame(0, TempImport::count());
        Storage::disk('private')->assertMissing(TempImport::pathFor($token));
    }

    #[Test]
    public function a_token_cannot_be_committed_twice(): void
    {
        $token = $this->pending([$this->row()]);

        $this->commit($token)->assertSessionHas('import_result');
        $this->commit($token)->assertSessionHas('import_error');

        $this->assertSame(1, Student::count());
    }

    #[Test]
    public function expired_unknown_and_other_users_tokens_do_nothing(): void
    {
        $token = $this->pending([$this->row()]);
        $other = $this->makeUser('EMP-0005', 'registrar', Department::where('code', 'CS')->first());

        $this->actingAs($other)->post(route('registrar.students.import.commit', $token))->assertSessionHas('import_error');
        $this->actingAs($other)->get(route('registrar.students.import.show', $token))->assertSessionHas('import_error');
        $this->actingAs($other)->delete(route('registrar.students.import.destroy', $token));
        $this->commit('made-up-token')->assertSessionHas('import_error');
        $this->assertSame(1, TempImport::count());

        $this->travel(TempImport::LIFETIME_MINUTES + 1)->minutes();
        $this->commit($token)->assertSessionHas('import_error');

        $this->assertSame(0, Student::count());
    }

    #[Test]
    public function expired_uploads_are_cleaned_up_on_the_next_upload(): void
    {
        $old = $this->pending([$this->row()]);
        $this->travel(TempImport::LIFETIME_MINUTES + 1)->minutes();

        $this->pending([$this->row()]);

        $this->assertSame(1, TempImport::count());
        Storage::disk('private')->assertMissing(TempImport::pathFor($old));
    }

    #[Test]
    public function commit_revalidates_rows_that_became_duplicates_after_preview(): void
    {
        $token = $this->pending([$this->row()]);
        $this->makeUser('2025-00001', 'student');

        $this->commit($token)->assertSessionHas('import_result', fn (array $result) => $result['imported'] === 0
            && $result['skipped'] === 1);

        $this->assertSame(0, Student::count());
    }

    #[Test]
    public function audit_log_records_counts_only(): void
    {
        $this->commit($this->pending([$this->row('2025-00001'), $this->row('2025-00002')]));

        $log = DB::table('activity_log')->where('description', 'student import')->sole();

        $this->assertSame($this->registrar->id, (int) $log->causer_id);
        $this->assertEquals(['type' => 'student_import', 'imported' => 2, 'skipped' => 0], json_decode($log->properties, true));
    }

    #[Test]
    public function students_page_offers_import_to_the_registrar(): void
    {
        $this->actingAs($this->registrar)->get(route('registrar.students.index'))
            ->assertInertia(fn ($page) => $page->where('can.import', true));
        $this->get(route('registrar.students.import.index'))->assertOk();
    }

    #[Test]
    public function template_uses_the_registrars_own_program(): void
    {
        $content = $this->actingAs($this->registrar)
            ->get(route('registrar.students.import.template'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringStartsWith(self::HEADER, $content);
        $this->assertStringContainsString('BSIT', $content);
    }

    #[Test]
    public function only_the_registrar_may_use_the_import(): void
    {
        foreach (['admin' => 'EMP-0001', 'accounting' => 'EMP-0003', 'faculty' => 'EMP-0004', 'student' => '2025-00999'] as $role => $userId) {
            $user = $this->makeUser($userId, $role);

            $this->actingAs($user)->get(route('registrar.students.import.index'))->assertForbidden();
            $this->actingAs($user)->post(route('registrar.students.import.upload'), ['file' => $this->csv(self::HEADER."\n".$this->row())])->assertForbidden();
            $this->actingAs($user)->post(route('registrar.students.import.commit', 'x'))->assertForbidden();
            $this->assertFalse($user->can('importStudents', Student::class), $role);
        }

        $this->assertSame(0, TempImport::count());
    }

    #[Test]
    public function guests_are_redirected_to_login(): void
    {
        $this->get(route('registrar.students.import.index'))->assertRedirect(route('login'));
        $this->post(route('registrar.students.import.upload'))->assertRedirect(route('login'));
    }

    #[Test]
    public function manual_create_rejects_a_soft_deleted_student_id_instead_of_crashing(): void
    {
        $data = ['student_id' => '2025-00001', 'first_name' => 'A', 'last_name' => 'B', 'sex' => 'male', 'year_level' => 1, 'program_id' => $this->programBsit->id];
        Student::create($data)->delete();

        $this->actingAs($this->registrar)
            ->post(route('registrar.students.store'), $data)
            ->assertSessionHasErrors('student_id');
    }
}
