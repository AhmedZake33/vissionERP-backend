# VisionERP API

Base URL: `/api`

Authentication uses Laravel Sanctum bearer tokens. Login tokens expire after 12 hours.

## Authentication

- `POST /login`
- `POST /logout`
- `GET /me`
- `POST /forgot-password`
- `POST /reset-password`
- `POST /change-password`

## Super Admin

- `GET /super-admin/statistics`
- `GET|POST /super-admin/companies`
- `GET|PUT|DELETE /super-admin/companies/{company}`
- `PATCH /super-admin/companies/{company}/status`

Creating a company also creates its Company Owner account in the same transaction.

## Company Access

- `GET|POST /roles`
- `GET|PUT|DELETE /roles/{role}`
- `GET /permissions`
- `GET|POST /users`
- `PUT|DELETE /users/{user}`
- `POST /users/{user}/assign-role`
- `GET /audit-logs`

## ERP Resources

All routes below are prefixed with `/erp` and automatically scoped to the authenticated user's `company_id`.

- `/categories`
- `/products`
- `/customers`
- `/invoices`
- `/stock-movements`
- `/inventory/low-stock`
- `/employees`
- `/salaries`
- `/reports/summary`

List endpoints support `page`, `per_page`, `search`, sorting and resource-specific filters.

## Tenant Security

- Every business record has a mandatory `company_id`.
- Eloquent global scopes isolate company data.
- Validation rules restrict referenced IDs to the authenticated company.
- Cross-company route model binding returns `404`.
- Suspended, inactive or expired companies are blocked by middleware.
- Super Admin routes require the `super_admin` user type.
- Create, update and delete operations are written to `audit_logs`.
