<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientManagementController extends Controller
{
    public function index(): Response
    {
        $students = Student::query()
            ->orderBy('last_name')
            ->get()
            ->map(fn (Student $student) => [
                'type' => 'student',
                'id' => $student->student_number,
                'name' => $student->name,
                'email' => $student->email,
                'department' => $student->department,
                'is_active' => $student->is_active,
            ]);

        $employees = Employee::query()
            ->orderBy('last_name')
            ->get()
            ->map(fn (Employee $employee) => [
                'type' => 'employee',
                'id' => $employee->employee_number,
                'name' => $employee->name,
                'email' => $employee->email,
                'department' => $employee->department,
                'is_active' => $employee->is_active,
            ]);

        return Inertia::render('ClinicStaff/PatientManagement/Index', [
            'patients' => $students->concat($employees)->values(),
        ]);
    }

    public function update(Request $request, string $type, string $id): RedirectResponse
    {
        $data = $request->validate([
            'department' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);

        $patient = $type === 'employee'
            ? Employee::findOrFail($id)
            : Student::findOrFail($id);

        $patient->update($data);

        return redirect()->route('patient.management.index');
    }
}
