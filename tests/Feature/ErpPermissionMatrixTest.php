<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeeAdjustment;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\InvoiceReturn;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RawMaterial;
use App\Models\RawMaterialMovement;
use App\Models\RawMaterialPurchaseInvoice;
use App\Models\Salary;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\ErpRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ErpPermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ErpRolesAndPermissionsSeeder::class);

        $this->company = Company::create([
            'company_name' => 'Permission Test Company',
            'company_type' => 'factory',
            'owner_name' => 'Owner',
            'owner_email' => 'owner-permission-test@example.com',
            'owner_phone' => '+201000000000',
            'subscription_plan' => 'pro',
            'max_users' => 50,
            'max_products' => 500,
            'max_branches' => 1,
            'status' => 'active',
            'subscription_ends_at' => now()->addYear(),
        ]);

        $this->user = User::factory()->create([
            'company_id' => $this->company->id,
            'role' => 'employee',
            'is_active' => true,
        ]);
    }

    public function test_each_protected_action_requires_its_permission(): void
    {
        Sanctum::actingAs($this->user);

        foreach ($this->permissionCases() as $label => $case) {
            $response = $this->callCase($case);

            $this->assertSame(
                403,
                $response->getStatusCode(),
                "{$label} should be forbidden without {$case['permission']}."
            );
        }
    }

    public function test_each_protected_action_allows_its_permission(): void
    {
        Sanctum::actingAs($this->user);

        foreach ($this->permissionCases() as $label => $case) {
            $this->user->syncPermissions([$case['permission']]);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $response = $this->callCase($case);

            $this->assertNotSame(
                403,
                $response->getStatusCode(),
                "{$label} should pass the permission gate with {$case['permission']}. Response: {$response->getContent()}"
            );
        }
    }

    public function test_company_owner_role_can_open_every_company_action(): void
    {
        $owner = User::factory()->create([
            'company_id' => $this->company->id,
            'role' => 'company_owner',
            'is_active' => true,
        ]);
        $owner->syncRoles(['company_owner']);

        Sanctum::actingAs($owner);

        foreach ($this->permissionCases() as $label => $case) {
            $response = $this->callCase($case);

            $this->assertNotSame(
                403,
                $response->getStatusCode(),
                "{$label} should be available to the company owner role."
            );
        }
    }

    public function test_invoice_payment_records_the_user_who_created_it(): void
    {
        Sanctum::actingAs($this->user);
        $this->user->syncPermissions(['erp.invoice-payments.create']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $invoice = $this->invoice();

        $this->postJson("/api/erp/invoices/{$invoice->id}/payments", $this->paymentPayload())
            ->assertCreated()
            ->assertJsonPath('creator.id', $this->user->id)
            ->assertJsonPath('creator.name', $this->user->name);

        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $invoice->id,
            'created_by' => $this->user->id,
        ]);
    }

    public function test_invoice_payments_can_be_searched_by_customer(): void
    {
        Sanctum::actingAs($this->user);
        $this->user->syncPermissions(['erp.invoice-payments.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $targetCustomer = Customer::create(array_merge($this->customerPayload('Target Customer'), [
            'company_id' => $this->company->id,
            'email' => 'target-customer@example.com',
            'phone' => '+201111111111',
        ]));
        $otherCustomer = Customer::create(array_merge($this->customerPayload('Other Customer'), [
            'company_id' => $this->company->id,
            'email' => 'other-customer@example.com',
            'phone' => '+202222222222',
        ]));

        $targetInvoice = $this->invoiceForCustomer($targetCustomer, 'INV-TARGET-CUSTOMER');
        $otherInvoice = $this->invoiceForCustomer($otherCustomer, 'INV-OTHER-CUSTOMER');

        InvoicePayment::create([
            'company_id' => $this->company->id,
            'invoice_id' => $targetInvoice->id,
            'amount' => 25,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'reference_number' => 'PAY-TARGET-CUSTOMER',
            'created_by' => $this->user->id,
        ]);
        InvoicePayment::create([
            'company_id' => $this->company->id,
            'invoice_id' => $otherInvoice->id,
            'amount' => 30,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'reference_number' => 'PAY-OTHER-CUSTOMER',
            'created_by' => $this->user->id,
        ]);

        $this->getJson('/api/erp/invoice-payments?search=target-customer@example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice.customer.id', $targetCustomer->id);

        $this->getJson('/api/erp/invoice-payments?search=%23' . $targetCustomer->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice.customer.id', $targetCustomer->id);
    }

    public function test_raw_material_purchase_cycle_receives_stock_and_records_payment(): void
    {
        Sanctum::actingAs($this->user);
        $this->user->syncPermissions([
            'erp.raw-material-purchases.create',
            'erp.raw-material-payments.create',
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $supplier = $this->supplier();
        $material = RawMaterial::create([
            'company_id' => $this->company->id,
            'supplier_id' => $supplier->id,
            'name' => 'Steel Sheet',
            'code' => 'RM-STEEL',
            'unit' => 'kg',
            'cost' => 20,
            'stock_quantity' => 5,
            'reorder_level' => 2,
            'status' => 'active',
        ]);

        $invoiceId = $this->postJson('/api/erp/raw-material-purchases', [
            'supplier_id' => $supplier->id,
            'invoice_number' => 'RMP-TEST-1',
            'invoice_date' => now()->toDateString(),
            'items' => [[
                'raw_material_id' => $material->id,
                'quantity' => 10,
                'unit_cost' => 30,
                'discount' => 0,
                'tax' => 0,
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('total', '300.00')
            ->assertJsonPath('remaining_amount', '300.00')
            ->json('id');

        $this->assertSame('15.000', $material->fresh()->stock_quantity);
        $this->assertDatabaseHas('raw_material_movements', [
            'raw_material_id' => $material->id,
            'type' => 'in',
            'reference_id' => $invoiceId,
        ]);

        $this->postJson("/api/erp/raw-material-purchases/{$invoiceId}/payments", [
            'amount' => 100,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('amount', '100.00')
            ->assertJsonPath('creator.id', $this->user->id);

        $invoice = RawMaterialPurchaseInvoice::findOrFail($invoiceId);
        $this->assertSame('100.00', $invoice->paid_amount);
        $this->assertSame('200.00', $invoice->remaining_amount);
        $this->assertSame('partially_paid', $invoice->status);
    }

    public function test_invoice_return_restores_stock_and_updates_invoice_balance(): void
    {
        Sanctum::actingAs($this->user);
        $this->user->syncPermissions([
            'erp.invoice-returns.create',
            'erp.invoice-returns.delete',
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        [$invoice, $item, $product, $customer] = $this->invoiceWithItem();

        $returnId = $this->postJson("/api/erp/invoices/{$invoice->id}/returns", [
            'return_date' => now()->toDateString(),
            'reason' => 'Damaged item',
            'items' => [[
                'invoice_item_id' => $item->id,
                'quantity' => 1,
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('total', '100.00')
            ->json('id');

        $this->assertSame(9, $product->fresh()->stock_quantity);
        $invoice->refresh();
        $customer->refresh();
        $this->assertSame('100.00', $invoice->total);
        $this->assertSame('100.00', $invoice->remaining_amount);
        $this->assertSame('100.00', $customer->balance);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'in',
            'reference_type' => InvoiceReturn::class,
            'reference_id' => $returnId,
        ]);

        $this->deleteJson("/api/erp/invoice-returns/{$returnId}")
            ->assertOk();

        $this->assertSame(8, $product->fresh()->stock_quantity);
        $invoice->refresh();
        $customer->refresh();
        $this->assertSame('200.00', $invoice->total);
        $this->assertSame('200.00', $invoice->remaining_amount);
        $this->assertSame('200.00', $customer->balance);
    }

    public function test_salary_creation_applies_pending_employee_adjustments(): void
    {
        Sanctum::actingAs($this->user);
        $this->user->syncPermissions(['erp.salaries.create']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $employee = $this->employee();
        $month = now()->startOfMonth();

        $bonus = EmployeeAdjustment::create([
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'type' => 'bonus',
            'title' => 'Performance bonus',
            'amount' => 300,
            'adjustment_date' => $month->copy()->addDays(3)->toDateString(),
            'created_by' => $this->user->id,
        ]);
        $deduction = EmployeeAdjustment::create([
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'type' => 'deduction',
            'title' => 'Late deduction',
            'amount' => 75,
            'adjustment_date' => $month->copy()->addDays(5)->toDateString(),
            'created_by' => $this->user->id,
        ]);

        $salaryId = $this->postJson('/api/erp/salaries', [
            'employee_id' => $employee->id,
            'salary_month' => $month->toDateString(),
            'basic_salary' => 5000,
            'apply_adjustments' => true,
            'payment_status' => 'unpaid',
        ])
            ->assertCreated()
            ->assertJsonPath('bonuses', '300.00')
            ->assertJsonPath('deductions', '75.00')
            ->assertJsonPath('net_salary', '5225.00')
            ->json('id');

        $this->assertDatabaseHas('employee_adjustments', [
            'id' => $bonus->id,
            'applied_to_salary' => true,
            'salary_id' => $salaryId,
        ]);
        $this->assertDatabaseHas('employee_adjustments', [
            'id' => $deduction->id,
            'applied_to_salary' => true,
            'salary_id' => $salaryId,
        ]);
    }

    private function callCase(array $case)
    {
        [$uri, $payload] = $case['request']();

        return match ($case['method']) {
            'GET' => $this->getJson($uri),
            'POST' => $this->postJson($uri, $payload),
            'PUT' => $this->putJson($uri, $payload),
            'DELETE' => $this->deleteJson($uri, $payload),
        };
    }

    private function permissionCases(): array
    {
        $case = fn (string $method, string $permission, callable $request) => compact('method', 'permission', 'request');

        return [
            'categories.index' => $case('GET', 'erp.categories.view', fn () => ['/api/erp/categories', []]),
            'categories.store' => $case('POST', 'erp.categories.create', fn () => ['/api/erp/categories', $this->categoryPayload()]),
            'categories.show' => $case('GET', 'erp.categories.view', fn () => ['/api/erp/categories/' . $this->category()->id, []]),
            'categories.update' => $case('PUT', 'erp.categories.edit', fn () => ['/api/erp/categories/' . $this->category()->id, $this->categoryPayload('Updated Category')]),
            'categories.destroy' => $case('DELETE', 'erp.categories.delete', fn () => ['/api/erp/categories/' . $this->category()->id, []]),

            'products.index' => $case('GET', 'erp.products.view', fn () => ['/api/erp/products', []]),
            'products.store' => $case('POST', 'erp.products.create', fn () => ['/api/erp/products', $this->productPayload()]),
            'products.show' => $case('GET', 'erp.products.view', fn () => ['/api/erp/products/' . $this->product()->id, []]),
            'products.update' => $case('PUT', 'erp.products.edit', fn () => ['/api/erp/products/' . $this->product()->id, $this->productPayload('Updated Product')]),
            'products.destroy' => $case('DELETE', 'erp.products.delete', fn () => ['/api/erp/products/' . $this->product()->id, []]),

            'customers.index' => $case('GET', 'erp.customers.view', fn () => ['/api/erp/customers', []]),
            'customers.store' => $case('POST', 'erp.customers.create', fn () => ['/api/erp/customers', $this->customerPayload()]),
            'customers.show' => $case('GET', 'erp.customers.view', fn () => ['/api/erp/customers/' . $this->customer()->id, []]),
            'customers.update' => $case('PUT', 'erp.customers.edit', fn () => ['/api/erp/customers/' . $this->customer()->id, $this->customerPayload('Updated Customer')]),
            'customers.destroy' => $case('DELETE', 'erp.customers.delete', fn () => ['/api/erp/customers/' . $this->customer()->id, []]),
            'customers.invoices' => $case('GET', 'erp.customers.view', fn () => ['/api/erp/customers/' . $this->customer()->id . '/invoices', []]),

            'suppliers.index' => $case('GET', 'erp.suppliers.view', fn () => ['/api/erp/suppliers', []]),
            'suppliers.store' => $case('POST', 'erp.suppliers.create', fn () => ['/api/erp/suppliers', $this->supplierPayload()]),
            'suppliers.show' => $case('GET', 'erp.suppliers.view', fn () => ['/api/erp/suppliers/' . $this->supplier()->id, []]),
            'suppliers.update' => $case('PUT', 'erp.suppliers.edit', fn () => ['/api/erp/suppliers/' . $this->supplier()->id, $this->supplierPayload('Updated Supplier')]),
            'suppliers.destroy' => $case('DELETE', 'erp.suppliers.delete', fn () => ['/api/erp/suppliers/' . $this->supplier()->id, []]),

            'raw-materials.index' => $case('GET', 'erp.raw-materials.view', fn () => ['/api/erp/raw-materials', []]),
            'raw-materials.store' => $case('POST', 'erp.raw-materials.create', fn () => ['/api/erp/raw-materials', $this->rawMaterialPayload()]),
            'raw-materials.show' => $case('GET', 'erp.raw-materials.view', fn () => ['/api/erp/raw-materials/' . $this->rawMaterial()->id, []]),
            'raw-materials.update' => $case('PUT', 'erp.raw-materials.edit', fn () => ['/api/erp/raw-materials/' . $this->rawMaterial()->id, $this->rawMaterialPayload('Updated Material')]),
            'raw-materials.destroy' => $case('DELETE', 'erp.raw-materials.delete', fn () => ['/api/erp/raw-materials/' . $this->rawMaterial()->id, []]),

            'invoices.index' => $case('GET', 'erp.invoices.view', fn () => ['/api/erp/invoices', []]),
            'invoices.store' => $case('POST', 'erp.invoices.create', fn () => ['/api/erp/invoices', $this->invoicePayload()]),
            'invoices.show' => $case('GET', 'erp.invoices.view', fn () => ['/api/erp/invoices/' . $this->invoice()->id, []]),
            'invoices.update' => $case('PUT', 'erp.invoices.edit', fn () => ['/api/erp/invoices/' . $this->invoice()->id, $this->invoicePayload('INV-PERM-' . uniqid())]),
            'invoices.destroy' => $case('DELETE', 'erp.invoices.delete', fn () => ['/api/erp/invoices/' . $this->invoice()->id, []]),
            'invoices.print' => $case('GET', 'erp.invoices.view', fn () => ['/api/erp/invoices/' . $this->invoice()->id . '/print', []]),
            'invoices.payments' => $case('GET', 'erp.invoice-payments.view', fn () => ['/api/erp/invoices/' . $this->invoice()->id . '/payments', []]),
            'invoices.storePayment' => $case('POST', 'erp.invoice-payments.create', fn () => ['/api/erp/invoices/' . $this->invoice()->id . '/payments', $this->paymentPayload()]),
            'invoices.destroyPayment' => $case('DELETE', 'erp.invoice-payments.delete', fn () => $this->deletePaymentRequest()),
            'invoice-returns.index' => $case('GET', 'erp.invoice-returns.view', fn () => ['/api/erp/invoice-returns', []]),
            'invoice-returns.store' => $case('POST', 'erp.invoice-returns.create', fn () => $this->returnStoreRequest()),
            'invoice-returns.show' => $case('GET', 'erp.invoice-returns.view', fn () => ['/api/erp/invoice-returns/' . $this->invoiceReturn()->id, []]),
            'invoice-returns.destroy' => $case('DELETE', 'erp.invoice-returns.delete', fn () => ['/api/erp/invoice-returns/' . $this->invoiceReturn()->id, []]),

            'stock-movements.index' => $case('GET', 'erp.inventory.view', fn () => ['/api/erp/stock-movements', []]),
            'stock-movements.store' => $case('POST', 'erp.inventory.create', fn () => ['/api/erp/stock-movements', $this->stockMovementPayload()]),
            'inventory.low-stock' => $case('GET', 'erp.inventory.view', fn () => ['/api/erp/inventory/low-stock', []]),
            'operations.index' => $case('GET', 'erp.operations.view', fn () => ['/api/erp/operations', []]),
            'invoice-payments.index' => $case('GET', 'erp.invoice-payments.view', fn () => ['/api/erp/invoice-payments', []]),

            'expenses.index' => $case('GET', 'erp.expenses.view', fn () => ['/api/erp/expenses', []]),
            'expenses.store' => $case('POST', 'erp.expenses.create', fn () => ['/api/erp/expenses', $this->expensePayload()]),
            'expenses.show' => $case('GET', 'erp.expenses.view', fn () => ['/api/erp/expenses/' . $this->expense()->id, []]),
            'expenses.update' => $case('PUT', 'erp.expenses.edit', fn () => ['/api/erp/expenses/' . $this->expense()->id, $this->expensePayload('Updated Expense')]),
            'expenses.destroy' => $case('DELETE', 'erp.expenses.delete', fn () => ['/api/erp/expenses/' . $this->expense()->id, []]),

            'employees.index' => $case('GET', 'erp.employees.view', fn () => ['/api/erp/employees', []]),
            'employees.store' => $case('POST', 'erp.employees.create', fn () => ['/api/erp/employees', $this->employeePayload()]),
            'employees.show' => $case('GET', 'erp.employees.view', fn () => ['/api/erp/employees/' . $this->employee()->id, []]),
            'employees.update' => $case('PUT', 'erp.employees.edit', fn () => ['/api/erp/employees/' . $this->employee()->id, $this->employeePayload('Updated Employee')]),
            'employees.destroy' => $case('DELETE', 'erp.employees.delete', fn () => ['/api/erp/employees/' . $this->employee()->id, []]),

            'employee-adjustments.index' => $case('GET', 'erp.employee-adjustments.view', fn () => ['/api/erp/employee-adjustments', []]),
            'employee-adjustments.store' => $case('POST', 'erp.employee-adjustments.create', fn () => ['/api/erp/employee-adjustments', $this->employeeAdjustmentPayload()]),
            'employee-adjustments.summary' => $case('GET', 'erp.employee-adjustments.view', fn () => ['/api/erp/employee-adjustments/summary?employee_id=' . $this->employee()->id . '&salary_month=' . now()->startOfMonth()->toDateString(), []]),
            'employee-adjustments.show' => $case('GET', 'erp.employee-adjustments.view', fn () => ['/api/erp/employee-adjustments/' . $this->employeeAdjustment()->id, []]),
            'employee-adjustments.update' => $case('PUT', 'erp.employee-adjustments.edit', fn () => ['/api/erp/employee-adjustments/' . $this->employeeAdjustment()->id, $this->employeeAdjustmentPayload('Updated adjustment')]),
            'employee-adjustments.destroy' => $case('DELETE', 'erp.employee-adjustments.delete', fn () => ['/api/erp/employee-adjustments/' . $this->employeeAdjustment()->id, []]),

            'salaries.index' => $case('GET', 'erp.salaries.view', fn () => ['/api/erp/salaries', []]),
            'salaries.store' => $case('POST', 'erp.salaries.create', fn () => ['/api/erp/salaries', $this->salaryPayload()]),
            'salaries.show' => $case('GET', 'erp.salaries.view', fn () => ['/api/erp/salaries/' . $this->salary()->id, []]),
            'salaries.update' => $case('PUT', 'erp.salaries.edit', fn () => ['/api/erp/salaries/' . $this->salary()->id, $this->salaryPayload()]),
            'salaries.destroy' => $case('DELETE', 'erp.salaries.delete', fn () => ['/api/erp/salaries/' . $this->salary()->id, []]),

            'reports.summary' => $case('GET', 'erp.reports.view', fn () => ['/api/erp/reports/summary', []]),

            'roles.index' => $case('GET', 'erp.access.view', fn () => ['/api/roles', []]),
            'roles.show' => $case('GET', 'erp.access.view', fn () => ['/api/roles/' . $this->companyRole()->id, []]),
            'permissions.index' => $case('GET', 'erp.access.view', fn () => ['/api/permissions', []]),
            'users.index' => $case('GET', 'erp.access.view', fn () => ['/api/users', []]),
            'audit-logs.index' => $case('GET', 'erp.access.view', fn () => ['/api/audit-logs', []]),
            'roles.store' => $case('POST', 'erp.access.manage', fn () => ['/api/roles', $this->rolePayload()]),
            'roles.update' => $case('PUT', 'erp.access.manage', fn () => ['/api/roles/' . $this->companyRole()->id, $this->rolePayload('Updated Role')]),
            'roles.destroy' => $case('DELETE', 'erp.access.manage', fn () => ['/api/roles/' . $this->companyRole()->id, []]),
            'users.store' => $case('POST', 'erp.access.manage', fn () => ['/api/users', $this->userPayload()]),
            'users.update' => $case('PUT', 'erp.access.manage', fn () => ['/api/users/' . $this->managedUser()->id, ['name' => 'Updated User']]),
            'users.destroy' => $case('DELETE', 'erp.access.manage', fn () => ['/api/users/' . $this->managedUser()->id, []]),
            'users.assign-role' => $case('POST', 'erp.access.manage', fn () => ['/api/users/' . $this->managedUser()->id . '/assign-role', ['role_id' => $this->companyRole()->id]]),
        ];
    }

    private function categoryPayload(?string $name = null): array
    {
        return ['name' => $name ?? 'Category ' . uniqid(), 'status' => 'active'];
    }

    private function productPayload(?string $name = null): array
    {
        return [
            'product_category_id' => $this->category()->id,
            'name' => $name ?? 'Product ' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'price' => 100,
            'cost' => 60,
            'stock_quantity' => 50,
            'low_stock_threshold' => 5,
            'status' => 'active',
        ];
    }

    private function customerPayload(?string $name = null): array
    {
        return [
            'name' => $name ?? 'Customer ' . uniqid(),
            'phone' => '+201000000000',
            'email' => 'customer-' . uniqid() . '@example.com',
            'address' => 'Cairo',
            'balance' => 0,
            'status' => 'active',
        ];
    }

    private function supplierPayload(?string $name = null): array
    {
        return [
            'name' => $name ?? 'Supplier ' . uniqid(),
            'phone' => '+201000000000',
            'email' => 'supplier-' . uniqid() . '@example.com',
            'address' => 'Industrial zone',
            'notes' => 'Preferred supplier',
            'status' => 'active',
        ];
    }

    private function rawMaterialPayload(?string $name = null): array
    {
        return [
            'supplier_id' => $this->supplier()->id,
            'name' => $name ?? 'Raw Material ' . uniqid(),
            'code' => 'RM-' . uniqid(),
            'unit' => 'kg',
            'description' => 'Production input',
            'cost' => 25,
            'stock_quantity' => 100,
            'reorder_level' => 10,
            'status' => 'active',
        ];
    }

    private function invoicePayload(?string $number = null): array
    {
        $product = $this->product();

        return [
            'customer_id' => $this->customer()->id,
            'invoice_number' => $number ?? 'INV-PERM-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'paid_amount' => 0,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'unit_price' => 100,
                    'discount' => 0,
                    'tax' => 0,
                ],
            ],
        ];
    }

    private function paymentPayload(): array
    {
        return [
            'amount' => 10,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'reference_number' => 'PAY-' . uniqid(),
        ];
    }

    private function stockMovementPayload(): array
    {
        return [
            'product_id' => $this->product()->id,
            'type' => 'in',
            'quantity' => 5,
            'notes' => 'Permission test stock in',
        ];
    }

    private function expensePayload(?string $title = null): array
    {
        return [
            'title' => $title ?? 'Expense ' . uniqid(),
            'category' => 'Operations',
            'amount' => 250,
            'payment_method' => 'cash',
            'expense_date' => now()->toDateString(),
            'reference_number' => 'EXP-' . uniqid(),
            'notes' => 'Permission test expense',
        ];
    }

    private function employeePayload(?string $name = null): array
    {
        return [
            'name' => $name ?? 'Employee ' . uniqid(),
            'phone' => '+201000000000',
            'email' => 'employee-' . uniqid() . '@example.com',
            'address' => 'Cairo',
            'job_title' => 'Operator',
            'department' => 'Production',
            'hire_date' => now()->toDateString(),
            'salary' => 5000,
            'status' => 'active',
        ];
    }

    private function salaryPayload(): array
    {
        return [
            'employee_id' => $this->employee()->id,
            'salary_month' => now()->startOfMonth()->toDateString(),
            'basic_salary' => 5000,
            'bonuses' => 250,
            'deductions' => 50,
            'payment_status' => 'unpaid',
        ];
    }

    private function employeeAdjustmentPayload(?string $title = null): array
    {
        return [
            'employee_id' => $this->employee()->id,
            'type' => 'bonus',
            'title' => $title ?? 'Adjustment ' . uniqid(),
            'amount' => 150,
            'adjustment_date' => now()->toDateString(),
            'notes' => 'Permission test adjustment',
        ];
    }

    private function rolePayload(?string $name = null): array
    {
        return [
            'name' => $name ?? 'Role ' . uniqid(),
            'permissions' => ['erp.products.view'],
        ];
    }

    private function userPayload(): array
    {
        return [
            'name' => 'Managed User ' . uniqid(),
            'email' => 'managed-' . uniqid() . '@example.com',
            'phone' => '+201000000000',
            'password' => '12345678',
            'password_confirmation' => '12345678',
            'role_id' => $this->companyRole()->id,
        ];
    }

    private function category(): ProductCategory
    {
        return ProductCategory::create($this->categoryPayload());
    }

    private function product(): Product
    {
        return Product::create($this->productPayload());
    }

    private function customer(): Customer
    {
        return Customer::create($this->customerPayload());
    }

    private function supplier(): Supplier
    {
        return Supplier::create($this->supplierPayload());
    }

    private function rawMaterial(): RawMaterial
    {
        return RawMaterial::create($this->rawMaterialPayload());
    }

    private function invoice(): Invoice
    {
        return Invoice::create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer()->id,
            'invoice_number' => 'INV-FIX-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'subtotal' => 100,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 100,
            'paid_amount' => 0,
            'remaining_amount' => 100,
            'status' => 'unpaid',
            'created_by' => $this->user->id,
        ]);
    }

    private function invoiceForCustomer(Customer $customer, string $number): Invoice
    {
        return Invoice::create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'invoice_number' => $number,
            'invoice_date' => now()->toDateString(),
            'subtotal' => 100,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 100,
            'paid_amount' => 0,
            'remaining_amount' => 100,
            'status' => 'unpaid',
            'created_by' => $this->user->id,
        ]);
    }

    private function deletePaymentRequest(): array
    {
        $invoice = $this->invoice();
        $payment = InvoicePayment::create([
            'company_id' => $this->company->id,
            'invoice_id' => $invoice->id,
            'amount' => 10,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'created_by' => $this->user->id,
        ]);

        return ["/api/erp/invoices/{$invoice->id}/payments/{$payment->id}", []];
    }

    private function returnStoreRequest(): array
    {
        [$invoice, $item] = $this->invoiceWithItem();

        return ["/api/erp/invoices/{$invoice->id}/returns", [
            'return_date' => now()->toDateString(),
            'items' => [[
                'invoice_item_id' => $item->id,
                'quantity' => 1,
            ]],
        ]];
    }

    private function invoiceWithItem(): array
    {
        $customer = $this->customer();
        $product = $this->product();
        $product->update(['stock_quantity' => 8]);
        $customer->update(['balance' => 200]);

        $invoice = Invoice::create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-RET-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'subtotal' => 200,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 200,
            'paid_amount' => 0,
            'remaining_amount' => 200,
            'status' => 'unpaid',
            'created_by' => $this->user->id,
        ]);

        $item = InvoiceItem::create([
            'company_id' => $this->company->id,
            'invoice_id' => $invoice->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 2,
            'unit_price' => 100,
            'discount' => 0,
            'tax' => 0,
            'total' => 200,
        ]);

        return [$invoice, $item, $product, $customer];
    }

    private function invoiceReturn(): InvoiceReturn
    {
        [$invoice, $item] = $this->invoiceWithItem();

        $return = InvoiceReturn::create([
            'company_id' => $this->company->id,
            'invoice_id' => $invoice->id,
            'return_number' => 'RET-FIX-' . uniqid(),
            'return_date' => now()->toDateString(),
            'subtotal' => 100,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 100,
            'created_by' => $this->user->id,
        ]);

        $return->items()->create([
            'company_id' => $this->company->id,
            'invoice_item_id' => $item->id,
            'product_id' => $item->product_id,
            'product_name' => $item->product_name,
            'sku' => $item->sku,
            'quantity' => 1,
            'unit_price' => 100,
            'discount' => 0,
            'tax' => 0,
            'total' => 100,
        ]);

        return $return;
    }

    private function employee(): Employee
    {
        return Employee::create($this->employeePayload());
    }

    private function salary(): Salary
    {
        return Salary::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee()->id,
            'salary_month' => now()->startOfMonth()->toDateString(),
            'basic_salary' => 5000,
            'bonuses' => 250,
            'deductions' => 50,
            'net_salary' => 5200,
            'payment_status' => 'unpaid',
        ]);
    }

    private function employeeAdjustment(): EmployeeAdjustment
    {
        return EmployeeAdjustment::create($this->employeeAdjustmentPayload() + [
            'company_id' => $this->company->id,
            'created_by' => $this->user->id,
        ]);
    }

    private function expense(): Expense
    {
        return Expense::create($this->expensePayload() + ['company_id' => $this->company->id, 'created_by' => $this->user->id]);
    }

    private function managedUser(): User
    {
        return User::factory()->create([
            'company_id' => $this->company->id,
            'role' => 'employee',
            'is_active' => true,
        ]);
    }

    private function companyRole(): Role
    {
        $role = Role::create([
            'name' => 'Company Role ' . uniqid(),
            'guard_name' => 'web',
        ]);
        $role->setAttribute('company_id', $this->company->id);
        $role->save();

        return $role;
    }
}
