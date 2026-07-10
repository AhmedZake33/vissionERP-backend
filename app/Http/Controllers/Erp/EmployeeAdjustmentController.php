<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAdjustment;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class EmployeeAdjustmentController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = EmployeeAdjustment::query()->with(['employee:id,name,job_title,department', 'creator:id,name,email']);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('applied_to_salary')) {
            $query->where('applied_to_salary', $request->boolean('applied_to_salary'));
        }

        if ($request->filled('from')) {
            $query->whereDate('adjustment_date', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->whereDate('adjustment_date', '<=', $request->to);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('employee', fn ($employeeQuery) => $employeeQuery->where('name', 'like', "%{$search}%"));
            });
        }

        $statsQuery = clone $query;
        $stats = [
            'total_count' => (clone $statsQuery)->count(),
            'bonuses_total' => (float) (clone $statsQuery)->where('type', 'bonus')->sum('amount'),
            'deductions_total' => (float) (clone $statsQuery)->where('type', 'deduction')->sum('amount'),
            'pending_count' => (clone $statsQuery)->where('applied_to_salary', false)->count(),
        ];

        $payload = $this->paginate($query, $request, ['id', 'adjustment_date', 'amount', 'type', 'applied_to_salary'])->toArray();
        $payload['stats'] = $stats;

        return response()->json($payload);
    }

    public function store(Request $request)
    {
        $adjustment = EmployeeAdjustment::create($this->validated($request) + [
            'created_by' => Auth::id(),
        ]);

        return response()->json($adjustment->load(['employee:id,name,job_title,department', 'creator:id,name,email']), 201);
    }

    public function show(EmployeeAdjustment $employeeAdjustment)
    {
        return response()->json($employeeAdjustment->load(['employee:id,name,job_title,department', 'creator:id,name,email']));
    }

    public function update(Request $request, EmployeeAdjustment $employeeAdjustment)
    {
        abort_if($employeeAdjustment->applied_to_salary, 422, 'Applied salary adjustments cannot be modified.');

        $employeeAdjustment->update($this->validated($request, true));

        return response()->json($employeeAdjustment->refresh()->load(['employee:id,name,job_title,department', 'creator:id,name,email']));
    }

    public function destroy(EmployeeAdjustment $employeeAdjustment)
    {
        abort_if($employeeAdjustment->applied_to_salary, 422, 'Applied salary adjustments cannot be deleted.');

        $employeeAdjustment->delete();

        return response()->json(['message' => 'Employee adjustment deleted successfully.']);
    }

    public function summary(Request $request)
    {
        $data = $request->validate([
            'employee_id' => [
                'required',
                Rule::exists('employees', 'id')->where('company_id', $request->user()->company_id),
            ],
            'salary_month' => 'required|date',
            'include_applied' => 'nullable|boolean',
        ]);

        $month = Carbon::parse($data['salary_month']);
        $query = EmployeeAdjustment::query()
            ->where('employee_id', $data['employee_id'])
            ->whereBetween('adjustment_date', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()]);

        if (!$request->boolean('include_applied')) {
            $query->where('applied_to_salary', false);
        }

        return response()->json([
            'bonuses' => (float) (clone $query)->where('type', 'bonus')->sum('amount'),
            'deductions' => (float) (clone $query)->where('type', 'deduction')->sum('amount'),
            'items' => $query->with('employee:id,name')->orderBy('adjustment_date')->get(),
        ]);
    }

    private function validated(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'employee_id' => [
                $updating ? 'sometimes' : 'required',
                Rule::exists('employees', 'id')->where('company_id', $request->user()->company_id),
            ],
            'type' => [$updating ? 'sometimes' : 'required', Rule::in(['bonus', 'deduction'])],
            'title' => ($updating ? 'sometimes|required' : 'required') . '|string|max:255',
            'amount' => ($updating ? 'sometimes|required' : 'required') . '|numeric|min:0.01',
            'adjustment_date' => ($updating ? 'sometimes|required' : 'required') . '|date',
            'notes' => 'nullable|string',
        ]);
    }
}
