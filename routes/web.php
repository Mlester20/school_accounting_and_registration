<?php

use App\Enums\UserRole;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Registrar\FacultyController;
use App\Http\Controllers\Registrar\ImportController;
use App\Http\Controllers\Registrar\StudentController;
use App\Http\Controllers\Registrar\StudentAccountController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Root URL: guests go to the login page, authenticated users to their
// role dashboard (via the /dashboard redirect below).
Route::get('/', function () {
    $user = auth()->user();

    return $user
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

/**
 * Dashboard redirect based on role priority.
 * Priority: admin > registrar > accounting > faculty > student
 */
Route::get('/dashboard', function () {
    $user = auth()->user();

    if (! $user) {
        return redirect()->route('login');
    }

    // Check roles in priority order
    if ($user->hasRole(UserRole::Admin->value)) {
        return redirect()->route('admin.dashboard');
    }
    if ($user->hasRole(UserRole::Registrar->value)) {
        return redirect()->route('registrar.dashboard');
    }
    if ($user->hasRole(UserRole::Accounting->value)) {
        return redirect()->route('accounting.dashboard');
    }
    if ($user->hasRole(UserRole::Faculty->value)) {
        return redirect()->route('faculty.dashboard');
    }
    if ($user->hasRole(UserRole::Student->value)) {
        return redirect()->route('student.dashboard');
    }

    // No role assigned
    abort(403, 'No role assigned.');
})->middleware(['auth', 'password.changed', 'active'])->name('dashboard');

// Admin area
Route::middleware(['auth', 'password.changed', 'active', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', function () {
        return Inertia::render('Admin/Dashboard');
    })->name('dashboard');

    // Staff accounts
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
    Route::post('/staff/{id}/reset-password', [StaffController::class, 'resetPassword'])
        ->name('staff.reset-password')
        ->whereNumber('id');
    Route::put('/staff/{id}/status', [StaffController::class, 'updateStatus'])
        ->name('staff.status')
        ->whereNumber('id');
});

// Registrar area
Route::middleware(['auth', 'password.changed', 'active', 'role:registrar'])->prefix('registrar')->name('registrar.')->group(function () {
    Route::get('/', function () {
        return Inertia::render('Registrar/Dashboard');
    })->name('dashboard');

    // Faculty accounts
    Route::get('/faculty', [FacultyController::class, 'index'])->name('faculty.index');
    Route::post('/faculty', [FacultyController::class, 'store'])->name('faculty.store');
    Route::post('/faculty/{id}/reset-password', [FacultyController::class, 'resetPassword'])
        ->name('faculty.reset-password')
        ->whereNumber('id');
    Route::put('/faculty/{id}/status', [FacultyController::class, 'updateStatus'])
        ->name('faculty.status')
        ->whereNumber('id');

    // Student CSV import (registered before the students resource so "import" is not read as an ID)
    Route::get('/students/import', [ImportController::class, 'index'])->name('students.import.index');
    Route::post('/students/import', [ImportController::class, 'upload'])->name('students.import.upload');
    Route::get('/students/import/template', [ImportController::class, 'template'])->name('students.import.template');
    Route::get('/students/import/{token}', [ImportController::class, 'show'])->name('students.import.show');
    Route::post('/students/import/{token}', [ImportController::class, 'commit'])->name('students.import.commit');
    Route::delete('/students/import/{token}', [ImportController::class, 'destroy'])->name('students.import.destroy');

    Route::resource('students', StudentController::class)
        ->only(['index', 'create', 'store', 'show', 'edit', 'update'])
        ->parameters(['students' => 'student']);

    Route::post('students/{student}/account', [StudentAccountController::class, 'store'])
        ->name('students.account.store')
        ->whereNumber('student');
    Route::post('students/accounts/bulk', [StudentAccountController::class, 'bulkStore'])
        ->name('students.accounts.bulk');
    Route::post('students/{student}/account/reset-password', [StudentAccountController::class, 'resetPassword'])
        ->name('students.account.reset-password')
        ->whereNumber('student');
    Route::put('students/{student}/account/status', [StudentAccountController::class, 'updateStatus'])
        ->name('students.account.status')
        ->whereNumber('student');
});

// Accounting area
Route::middleware(['auth', 'password.changed', 'active', 'role:accounting'])->prefix('accounting')->name('accounting.')->group(function () {
    Route::get('/', function () {
        return Inertia::render('Accounting/Dashboard');
    })->name('dashboard');
});

// Faculty area
Route::middleware(['auth', 'password.changed', 'active', 'role:faculty'])->prefix('faculty')->name('faculty.')->group(function () {
    Route::get('/', function () {
        return Inertia::render('Faculty/Dashboard');
    })->name('dashboard');
});

// Student area
Route::middleware(['auth', 'password.changed', 'active', 'role:student'])->prefix('student')->name('student.')->group(function () {
    Route::get('/', function () {
        return Inertia::render('Student/Dashboard');
    })->name('dashboard');
});

Route::middleware(['auth', 'password.changed', 'active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/password', [\App\Http\Controllers\Auth\PasswordController::class, 'update'])->name('password.update');
});

require __DIR__.'/auth.php';