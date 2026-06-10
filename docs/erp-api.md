# VisionERP Backend API

Base URL: `/api`

Authentication uses Laravel Sanctum bearer tokens.

## Auth

### Register

`POST /register`

```json
{
  "name": "Sales User",
  "email": "sales@example.com",
  "password": "password123",
  "password_confirmation": "password123",
  "role": "sales"
}
```

### Login

`POST /login`

```json
{
  "email": "sales@example.com",
  "password": "password123"
}
```

Response:

```json
{
  "user": { "id": 1, "name": "Sales User", "email": "sales@example.com", "role": "sales" },
  "token": "1|plain-text-token",
  "permissions": ["erp.products.view", "erp.invoices.create"],
  "roles": ["sales"]
}
```

Use `Authorization: Bearer <token>` for all `/erp/*` endpoints.

## Common List Parameters

Most list endpoints support:

`search`, `status`, `from`, `to`, `sort_by`, `sort_dir=asc|desc`, `page`, `per_page`.

Responses use Laravel pagination:

```json
{
  "current_page": 1,
  "data": [],
  "per_page": 15,
  "total": 0
}
```

## ERP Endpoints

### Product Categories

`GET /erp/categories`
`POST /erp/categories`
`GET /erp/categories/{id}`
`PUT /erp/categories/{id}`
`DELETE /erp/categories/{id}`

Create body:

```json
{
  "name": "Raw Materials",
  "description": "Factory input materials",
  "status": "active"
}
```

### Products

`GET /erp/products?search=steel&low_stock=1`
`POST /erp/products`
`GET /erp/products/{id}`
`PUT /erp/products/{id}`
`DELETE /erp/products/{id}`

Create body:

```json
{
  "product_category_id": 1,
  "name": "Steel Sheet",
  "sku": "STL-001",
  "price": 150.00,
  "cost": 100.00,
  "stock_quantity": 500,
  "low_stock_threshold": 20,
  "status": "active"
}
```

### Customers

`GET /erp/customers`
`POST /erp/customers`
`GET /erp/customers/{id}`
`PUT /erp/customers/{id}`
`DELETE /erp/customers/{id}`
`GET /erp/customers/{id}/invoices`

Create body:

```json
{
  "name": "ABC Trading",
  "phone": "+201000000000",
  "email": "buyer@example.com",
  "address": "Cairo",
  "balance": 0,
  "status": "active"
}
```

### Sales Invoices

`GET /erp/invoices?status=partially_paid&from=2026-06-01&to=2026-06-30`
`POST /erp/invoices`
`GET /erp/invoices/{id}`
`PUT /erp/invoices/{id}`
`DELETE /erp/invoices/{id}`
`GET /erp/invoices/{id}/print`

Create body:

```json
{
  "customer_id": 1,
  "invoice_date": "2026-06-10",
  "paid_amount": 200,
  "items": [
    {
      "product_id": 1,
      "quantity": 2,
      "unit_price": 150,
      "discount": 10,
      "tax": 5
    }
  ]
}
```

Response:

```json
{
  "id": 1,
  "invoice_number": "INV-20260610-0001",
  "subtotal": "300.00",
  "discount_total": "10.00",
  "tax_total": "5.00",
  "total": "295.00",
  "paid_amount": "200.00",
  "remaining_amount": "95.00",
  "status": "partially_paid",
  "customer": { "id": 1, "name": "ABC Trading" },
  "items": []
}
```

Creating or updating invoices automatically updates product stock and customer balance.

### Inventory

`GET /erp/stock-movements`
`POST /erp/stock-movements`
`GET /erp/inventory/low-stock`

Stock body:

```json
{
  "product_id": 1,
  "type": "in",
  "quantity": 100,
  "notes": "Supplier delivery"
}
```

`type` can be `in`, `out`, or `adjustment`. For `adjustment`, `quantity` is the final stock quantity.

### Employees

`GET /erp/employees`
`POST /erp/employees`
`GET /erp/employees/{id}`
`PUT /erp/employees/{id}`
`DELETE /erp/employees/{id}`

Create body:

```json
{
  "name": "Ahmed Ali",
  "phone": "+201011111111",
  "email": "ahmed@example.com",
  "address": "Giza",
  "job_title": "Machine Operator",
  "department": "Production",
  "hire_date": "2026-01-15",
  "salary": 9000,
  "status": "active"
}
```

### Salaries

`GET /erp/salaries?employee_id=1&payment_status=unpaid`
`POST /erp/salaries`
`GET /erp/salaries/{id}`
`PUT /erp/salaries/{id}`
`DELETE /erp/salaries/{id}`

Create body:

```json
{
  "employee_id": 1,
  "salary_month": "2026-06-01",
  "basic_salary": 9000,
  "bonuses": 500,
  "deductions": 250,
  "payment_status": "paid",
  "payment_date": "2026-06-30"
}
```

### Reports

`GET /erp/reports/summary?from=2026-06-01&to=2026-06-30`

Response:

```json
{
  "period": { "from": "2026-06-01", "to": "2026-06-30" },
  "totals": {
    "sales": 120000,
    "invoices": 44,
    "customers": 18,
    "products": 91,
    "employees": 23
  },
  "monthly_revenue": [],
  "best_selling_products": [],
  "low_stock_products": [],
  "invoice_statuses": []
}
```

## Permissions

Seeder: `Database\\Seeders\\ErpRolesAndPermissionsSeeder`

Roles:

- `admin`: all ERP permissions.
- `manager`: all ERP permissions.
- `accountant`: invoices, salaries, customers view, reports.
- `sales`: products view, customers, invoices create/view, reports.
- `employee`: products/categories/customers/inventory view.

Permission naming format: `erp.{module}.{action}`, for example `erp.products.view`.
