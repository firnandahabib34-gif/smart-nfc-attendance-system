<?php

namespace App\Http\Controllers;

use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    public const DEFAULT_DEPARTMENT = 'Teknik Informatika';

    public const DEFAULT_PROGRAM = 'Informatika';

    public function index(Request $request): View|JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'class_name' => ['nullable', Rule::in(config('academic.class_options'))],
        ]);

        $students = Student::query()
            ->when($request->filled('q'), function ($query) use ($filters) {
                $term = $filters['q'];
                $query->where(fn ($query) => $query
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('student_number', 'like', "%{$term}%"));
            })
            ->when($request->filled('class_name'), fn ($query) => $query->where('class_name', $filters['class_name']))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        $classes = $this->classOptions();

        if ($request->expectsJson()) {
            return response()->json([
                'rows' => view('students.partials.rows', compact('students'))->render(),
                'pagination' => view('students.partials.pagination', compact('students'))->render(),
                'total' => $students->total(),
            ]);
        }

        return view('students.index', [
            'students' => $students,
            'classes' => $classes,
            'defaultDepartment' => self::DEFAULT_DEPARTMENT,
            'defaultProgram' => self::DEFAULT_PROGRAM,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Student::create($this->validatedData($request));

        $destination = $request->input('origin') === 'nfc' ? 'nfc.index' : 'students.index';

        return redirect()->route($destination)->with('success', 'Data mahasiswa berhasil ditambahkan.');
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $student->update($this->validatedData($request, $student));

        return redirect()->route('students.index')->with('success', 'Data mahasiswa berhasil diperbarui.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        if ($student->attendances()->exists()) {
            $student->update(['is_active' => false]);

            return redirect()->route('students.index')->with('success', 'Mahasiswa dinonaktifkan agar riwayat absensinya tetap tersimpan.');
        }

        $student->delete();

        return redirect()->route('students.index')->with('success', 'Data mahasiswa berhasil dihapus.');
    }

    private function validatedData(Request $request, ?Student $student = null): array
    {
        $validated = $request->validate([
            'student_number' => ['required', 'string', 'max:50', Rule::unique('students')->ignore($student?->id)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'class_name' => ['required', Rule::in($this->classOptions())],
            'phone' => ['required', 'string', 'max:30'],
            'is_active' => ['required', 'boolean'],
        ]);

        // Fokus Teknik Informatika / Informatika (diisi otomatis dari konfigurasi)
        $validated['department'] = self::DEFAULT_DEPARTMENT;
        $validated['program'] = self::DEFAULT_PROGRAM;

        return $validated;
    }

    private function classOptions(): array
    {
        return config('academic.class_options');
    }
}
