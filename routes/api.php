<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\Erp\CustomerController;
use App\Http\Controllers\Erp\EmployeeController;
use App\Http\Controllers\Erp\EmployeeAdjustmentController;
use App\Http\Controllers\Erp\ExpenseController;
use App\Http\Controllers\Erp\InvoiceController;
use App\Http\Controllers\Erp\InvoicePaymentController;
use App\Http\Controllers\Erp\InvoiceReturnController;
use App\Http\Controllers\Erp\ProductCategoryController;
use App\Http\Controllers\Erp\ProductController;
use App\Http\Controllers\Erp\RawMaterialController;
use App\Http\Controllers\Erp\RawMaterialMovementController;
use App\Http\Controllers\Erp\RawMaterialPurchaseInvoiceController;
use App\Http\Controllers\Erp\RawMaterialPurchasePaymentController;
use App\Http\Controllers\Erp\ReportController;
use App\Http\Controllers\Erp\SalaryController;
use App\Http\Controllers\Erp\StockMovementController;
use App\Http\Controllers\Erp\SupplierController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/register', [AuthController::class, 'register']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/my-permissions', [AuthController::class, 'myPermissions']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::middleware('super_admin')->prefix('super-admin')->group(function () {
        Route::get('/statistics', [CompanyController::class, 'statistics']);
        Route::apiResource('companies', CompanyController::class);
        Route::patch('/companies/{company}/status', [CompanyController::class, 'setStatus']);
    });

    Route::middleware('active_company')->prefix('erp')->group(function () {
        Route::get('/categories', [ProductCategoryController::class, 'index'])->middleware('permission:erp.categories.view');
        Route::post('/categories', [ProductCategoryController::class, 'store'])->middleware('permission:erp.categories.create');
        Route::get('/categories/{category}', [ProductCategoryController::class, 'show'])->middleware('permission:erp.categories.view');
        Route::put('/categories/{category}', [ProductCategoryController::class, 'update'])->middleware('permission:erp.categories.edit');
        Route::delete('/categories/{category}', [ProductCategoryController::class, 'destroy'])->middleware('permission:erp.categories.delete');

        Route::get('/products', [ProductController::class, 'index'])->middleware('permission:erp.products.view');
        Route::post('/products', [ProductController::class, 'store'])->middleware('permission:erp.products.create');
        Route::get('/products/{product}', [ProductController::class, 'show'])->middleware('permission:erp.products.view');
        Route::put('/products/{product}', [ProductController::class, 'update'])->middleware('permission:erp.products.edit');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->middleware('permission:erp.products.delete');

        Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:erp.customers.view');
        Route::post('/customers', [CustomerController::class, 'store'])->middleware('permission:erp.customers.create');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('permission:erp.customers.view');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->middleware('permission:erp.customers.edit');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->middleware('permission:erp.customers.delete');
        Route::get('/customers/{customer}/invoices', [CustomerController::class, 'invoices'])->middleware('permission:erp.customers.view');

        Route::get('/suppliers', [SupplierController::class, 'index'])->middleware('permission:erp.suppliers.view');
        Route::post('/suppliers', [SupplierController::class, 'store'])->middleware('permission:erp.suppliers.create');
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->middleware('permission:erp.suppliers.view');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('permission:erp.suppliers.edit');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->middleware('permission:erp.suppliers.delete');

        Route::get('/raw-materials', [RawMaterialController::class, 'index'])->middleware('permission:erp.raw-materials.view');
        Route::post('/raw-materials', [RawMaterialController::class, 'store'])->middleware('permission:erp.raw-materials.create');
        Route::get('/raw-materials/{rawMaterial}', [RawMaterialController::class, 'show'])->middleware('permission:erp.raw-materials.view');
        Route::put('/raw-materials/{rawMaterial}', [RawMaterialController::class, 'update'])->middleware('permission:erp.raw-materials.edit');
        Route::delete('/raw-materials/{rawMaterial}', [RawMaterialController::class, 'destroy'])->middleware('permission:erp.raw-materials.delete');

        Route::get('/raw-material-purchases', [RawMaterialPurchaseInvoiceController::class, 'index'])->middleware('permission:erp.raw-material-purchases.view');
        Route::post('/raw-material-purchases', [RawMaterialPurchaseInvoiceController::class, 'store'])->middleware('permission:erp.raw-material-purchases.create');
        Route::get('/raw-material-purchases/{rawMaterialPurchase}', [RawMaterialPurchaseInvoiceController::class, 'show'])->middleware('permission:erp.raw-material-purchases.view');
        Route::put('/raw-material-purchases/{rawMaterialPurchase}', [RawMaterialPurchaseInvoiceController::class, 'update'])->middleware('permission:erp.raw-material-purchases.edit');
        Route::delete('/raw-material-purchases/{rawMaterialPurchase}', [RawMaterialPurchaseInvoiceController::class, 'destroy'])->middleware('permission:erp.raw-material-purchases.delete');
        Route::get('/raw-material-purchases/{rawMaterialPurchase}/payments', [RawMaterialPurchaseInvoiceController::class, 'payments'])->middleware('permission:erp.raw-material-payments.view');
        Route::post('/raw-material-purchases/{rawMaterialPurchase}/payments', [RawMaterialPurchaseInvoiceController::class, 'storePayment'])->middleware('permission:erp.raw-material-payments.create');
        Route::delete('/raw-material-purchases/{rawMaterialPurchase}/payments/{payment}', [RawMaterialPurchaseInvoiceController::class, 'destroyPayment'])->middleware('permission:erp.raw-material-payments.delete');
        Route::get('/raw-material-purchase-payments', [RawMaterialPurchasePaymentController::class, 'index'])->middleware('permission:erp.raw-material-payments.view');
        Route::get('/raw-material-movements', [RawMaterialMovementController::class, 'index'])->middleware('permission:erp.raw-material-operations.view');
        Route::post('/raw-material-movements', [RawMaterialMovementController::class, 'store'])->middleware('permission:erp.raw-material-operations.create');

        Route::get('/invoices', [InvoiceController::class, 'index'])->middleware('permission:erp.invoices.view');
        Route::post('/invoices', [InvoiceController::class, 'store'])->middleware('permission:erp.invoices.create');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:erp.invoices.view');
        Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->middleware('permission:erp.invoices.edit');
        Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->middleware('permission:erp.invoices.delete');
        Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'print'])->middleware('permission:erp.invoices.view');
        Route::get('/invoices/{invoice}/payments', [InvoiceController::class, 'payments'])->middleware('permission:erp.invoice-payments.view');
        Route::post('/invoices/{invoice}/payments', [InvoiceController::class, 'storePayment'])->middleware('permission:erp.invoice-payments.create');
        Route::delete('/invoices/{invoice}/payments/{payment}', [InvoiceController::class, 'destroyPayment'])->middleware('permission:erp.invoice-payments.delete');
        Route::get('/invoice-returns', [InvoiceReturnController::class, 'index'])->middleware('permission:erp.invoice-returns.view');
        Route::post('/invoices/{invoice}/returns', [InvoiceReturnController::class, 'store'])->middleware('permission:erp.invoice-returns.create');
        Route::get('/invoice-returns/{invoiceReturn}', [InvoiceReturnController::class, 'show'])->middleware('permission:erp.invoice-returns.view');
        Route::delete('/invoice-returns/{invoiceReturn}', [InvoiceReturnController::class, 'destroy'])->middleware('permission:erp.invoice-returns.delete');

        Route::get('/stock-movements', [StockMovementController::class, 'index'])->middleware('permission:erp.inventory.view');
        Route::post('/stock-movements', [StockMovementController::class, 'store'])->middleware('permission:erp.inventory.create');
        Route::get('/inventory/low-stock', [StockMovementController::class, 'lowStock'])->middleware('permission:erp.inventory.view');
        Route::get('/operations', [StockMovementController::class, 'index'])->middleware('permission:erp.operations.view|erp.inventory.view');
        Route::get('/invoice-payments', [InvoicePaymentController::class, 'index'])->middleware('permission:erp.invoice-payments.view');

        Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('permission:erp.expenses.view');
        Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('permission:erp.expenses.create');
        Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->middleware('permission:erp.expenses.view');
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->middleware('permission:erp.expenses.edit');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware('permission:erp.expenses.delete');

        Route::get('/employees', [EmployeeController::class, 'index'])->middleware('permission:erp.employees.view');
        Route::post('/employees', [EmployeeController::class, 'store'])->middleware('permission:erp.employees.create');
        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->middleware('permission:erp.employees.view');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->middleware('permission:erp.employees.edit');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->middleware('permission:erp.employees.delete');

        Route::get('/employee-adjustments', [EmployeeAdjustmentController::class, 'index'])->middleware('permission:erp.employee-adjustments.view');
        Route::post('/employee-adjustments', [EmployeeAdjustmentController::class, 'store'])->middleware('permission:erp.employee-adjustments.create');
        Route::get('/employee-adjustments/summary', [EmployeeAdjustmentController::class, 'summary'])->middleware('permission:erp.employee-adjustments.view|erp.salaries.create|erp.salaries.edit');
        Route::get('/employee-adjustments/{employeeAdjustment}', [EmployeeAdjustmentController::class, 'show'])->middleware('permission:erp.employee-adjustments.view');
        Route::put('/employee-adjustments/{employeeAdjustment}', [EmployeeAdjustmentController::class, 'update'])->middleware('permission:erp.employee-adjustments.edit');
        Route::delete('/employee-adjustments/{employeeAdjustment}', [EmployeeAdjustmentController::class, 'destroy'])->middleware('permission:erp.employee-adjustments.delete');

        Route::get('/salaries', [SalaryController::class, 'index'])->middleware('permission:erp.salaries.view');
        Route::post('/salaries', [SalaryController::class, 'store'])->middleware('permission:erp.salaries.create');
        Route::get('/salaries/{salary}', [SalaryController::class, 'show'])->middleware('permission:erp.salaries.view');
        Route::put('/salaries/{salary}', [SalaryController::class, 'update'])->middleware('permission:erp.salaries.edit');
        Route::delete('/salaries/{salary}', [SalaryController::class, 'destroy'])->middleware('permission:erp.salaries.delete');

        Route::get('/reports/summary', [ReportController::class, 'summary'])->middleware('permission:erp.reports.view');
    });

    Route::middleware(['active_company', 'company_owner_or_permission:erp.access.view'])->group(function () {
        Route::get('/roles', [RoleController::class, 'index']);
        Route::get('/roles/{role}', [RoleController::class, 'show']);
        Route::get('/permissions', [PermissionController::class, 'index']);
        Route::get('/users', [UserController::class, 'index']);
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
    });

    Route::middleware(['active_company', 'company_owner_or_permission:erp.access.manage'])->group(function () {
        Route::post('/roles', [RoleController::class, 'store']);
        Route::put('/roles/{role}', [RoleController::class, 'update']);
        Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
        Route::post('/users/{user}/assign-role', [UserController::class, 'assignRole']);
    });
});
