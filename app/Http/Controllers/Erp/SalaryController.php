<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Salary;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;

class SalaryController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = Salary::query()->with('employee');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }
        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }
        if ($request->filled('month')) {
            $query->whereDate('salary_month', $request->month);
        }

        return response()->json($this->paginate($query, $request, ['id', 'salary_month', 'net_salary', 'payment_status', 'payment_date']));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['net_salary'] = $this->netSalary($data);

        return response()->json(Salary::create($data)->load('employee'), 201);
    }

    public function show(Salary $salary)
    {
        return response()->json($salary->load('employee'));
    }

    public function update(Request $request, Salary $salary)
    {
        $data = $this->validated($request, true);
        $salary->fill($data);
        $salary->net_salary = $this->netSalary($salary->toArray());
        $salary->save();

        return response()->json($salary->load('employee'));
    }

    public function destroy(Salary $salary)
    {
        $salary->delete();

        return response()->json(['message' => 'Salary record deleted successfully.']);
    }

    private function validated(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'employee_id' => ($updating ? 'sometimes|required' : 'required') . '|exists:employees,id',
            'salary_month' => ($updating ? 'sometimes|required' : 'required') . '|date',
            'basic_salary' => ($updating ? 'sometimes|required' : 'required') . '|numeric|min:0',
            'bonuses' => 'nullable|numeric|min:0',
            'deductions' => 'nullable|numeric|min:0',
            'payment_status' => 'nullable|in:paid,unpaid',
            'payment_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);
    }

    private function netSalary(array $data): float
    {
        return round((float) ($data['basic_salary'] ?? 0) + (float) ($data['bonuses'] ?? 0) - (float) ($data['deductions'] ?? 0), 2);
    }
}
