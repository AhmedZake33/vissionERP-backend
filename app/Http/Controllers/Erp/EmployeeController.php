<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = Employee::query();

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('phone', 'like', "%{$request->search}%")
                    ->orWhere('email', 'like', "%{$request->search}%");
            });
        }
        if ($request->filled('department')) {
            $query->where('department', $request->department);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($this->paginate($query, $request, ['id', 'name', 'department', 'salary', 'status', 'hire_date']));
    }

    public function store(Request $request)
    {
        return response()->json(Employee::create($this->validated($request)), 201);
    }

    public function show(Employee $employee)
    {
        return response()->json($employee->load(['salaries' => fn ($q) => $q->latest('salary_month')]));
    }

    public function update(Request $request, Employee $employee)
    {
        $employee->update($this->validated($request, $employee));

        return response()->json($employee);
    }

    public function destroy(Employee $employee)
    {
        $employee->delete();

        return response()->json(['message' => 'Employee deleted successfully.']);
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        return $request->validate([
            'name' => ($employee ? 'sometimes|required' : 'required') . '|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('employees', 'email')
                    ->where('company_id', $request->user()->company_id)
                    ->ignore($employee?->id),
            ],
            'address' => 'nullable|string',
            'job_title' => ($employee ? 'sometimes|required' : 'required') . '|string|max:255',
            'department' => 'nullable|string|max:255',
            'hire_date' => 'nullable|date',
            'salary' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:active,inactive,terminated',
        ]);
    }
}
