<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeeAdjustment;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Salary;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $auditedModels = [
            ProductCategory::class,
            Product::class,
            Customer::class,
            Invoice::class,
            StockMovement::class,
            Employee::class,
            EmployeeAdjustment::class,
            Salary::class,
        ];

        foreach ($auditedModels as $modelClass) {
            $modelClass::created(fn (Model $model) => $this->audit('created', $model, [], $model->getAttributes()));
            $modelClass::updated(fn (Model $model) => $this->audit('updated', $model, $model->getOriginal(), $model->getChanges()));
            $modelClass::deleted(fn (Model $model) => $this->audit('deleted', $model, $model->getOriginal(), []));
        }
    }

    private function audit(string $action, Model $model, array $oldValues, array $newValues): void
    {
        AuditLog::withoutGlobalScopes()->create([
            'company_id' => $model->company_id,
            'user_id' => Auth::id(),
            'action' => class_basename($model) . '.' . $action,
            'auditable_type' => $model::class,
            'auditable_id' => $model->getKey(),
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'user_agent' => app()->runningInConsole() ? null : request()->userAgent(),
        ]);
    }
}
