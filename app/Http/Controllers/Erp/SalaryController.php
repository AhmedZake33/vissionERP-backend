<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAdjustment;
use App\Models\Salary;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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

        $statsQuery = clone $query;
        $stats = [
            'total_count' => (clone $statsQuery)->count(),
            'total_net_salary' => (float) (clone $statsQuery)->sum('net_salary'),
            'paid_total' => (float) (clone $statsQuery)->where('payment_status', 'paid')->sum('net_salary'),
            'unpaid_total' => (float) (clone $statsQuery)->where('payment_status', 'unpaid')->sum('net_salary'),
            'paid_count' => (clone $statsQuery)->where('payment_status', 'paid')->count(),
            'unpaid_count' => (clone $statsQuery)->where('payment_status', 'unpaid')->count(),
        ];

        $payload = $this->paginate($query, $request, ['id', 'salary_month', 'net_salary', 'payment_status', 'payment_date'])->toArray();
        $payload['stats'] = $stats;

        return response()->json($payload);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        return DB::transaction(function () use ($data) {
            $applyAdjustments = (bool) ($data['apply_adjustments'] ?? false);
            unset($data['apply_adjustments']);

            $adjustmentsQuery = null;

            if ($applyAdjustments) {
                $adjustmentsQuery = $this->salaryAdjustmentsQuery((int) $data['employee_id'], $data['salary_month']);
                $data['bonuses'] = (float) (clone $adjustmentsQuery)->where('type', 'bonus')->sum('amount');
                $data['deductions'] = (float) (clone $adjustmentsQuery)->where('type', 'deduction')->sum('amount');
            }

            $data['net_salary'] = $this->netSalary($data);
            $salary = Salary::create($data);

            if ($adjustmentsQuery) {
                $adjustmentsQuery->update([
                    'applied_to_salary' => true,
                    'salary_id' => $salary->id,
                ]);
            }

            return response()->json($salary->load(['employee', 'adjustments']), 201);
        });
    }

    public function show(Salary $salary)
    {
        return response()->json($salary->load(['employee', 'adjustments']));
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
            'employee_id' => [
                $updating ? 'sometimes' : 'required',
                Rule::exists('employees', 'id')->where('company_id', $request->user()->company_id),
            ],
            'salary_month' => ($updating ? 'sometimes|required' : 'required') . '|date',
            'basic_salary' => ($updating ? 'sometimes|required' : 'required') . '|numeric|min:0',
            'bonuses' => 'nullable|numeric|min:0',
            'deductions' => 'nullable|numeric|min:0',
            'payment_status' => 'nullable|in:paid,unpaid',
            'payment_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'apply_adjustments' => 'nullable|boolean',
        ]);
    }

    private function netSalary(array $data): float
    {
        return round((float) ($data['basic_salary'] ?? 0) + (float) ($data['bonuses'] ?? 0) - (float) ($data['deductions'] ?? 0), 2);
    }

    private function salaryAdjustmentsQuery(int $employeeId, string $salaryMonth)
    {
        $month = Carbon::parse($salaryMonth);

        return EmployeeAdjustment::query()
            ->where('employee_id', $employeeId)
            ->where('applied_to_salary', false)
            ->whereBetween('adjustment_date', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()]);
    }
}
