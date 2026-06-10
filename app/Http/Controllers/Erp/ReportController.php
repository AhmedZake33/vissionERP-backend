<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function summary(Request $request)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->endOfMonth()->toDateString());

        $invoiceQuery = Invoice::whereBetween('invoice_date', [$from, $to]);

        return response()->json([
            'period' => ['from' => $from, 'to' => $to],
            'totals' => [
                'sales' => (float) (clone $invoiceQuery)->sum('total'),
                'invoices' => (clone $invoiceQuery)->count(),
                'customers' => Customer::count(),
                'products' => Product::count(),
                'employees' => Employee::count(),
            ],
            'monthly_revenue' => Invoice::query()
                ->selectRaw("DATE_FORMAT(invoice_date, '%Y-%m') as month, SUM(total) as revenue")
                ->groupBy('month')
                ->orderBy('month')
                ->get(),
            'best_selling_products' => InvoiceItem::query()
                ->select('product_id', 'product_name', 'sku')
                ->selectRaw('SUM(quantity) as sold_quantity, SUM(total) as sales_total')
                ->groupBy('product_id', 'product_name', 'sku')
                ->orderByDesc('sold_quantity')
                ->limit(10)
                ->get(),
            'low_stock_products' => Product::query()
                ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
                ->orderBy('stock_quantity')
                ->limit(10)
                ->get(),
            'invoice_statuses' => Invoice::query()
                ->select('status', DB::raw('COUNT(*) as count'), DB::raw('SUM(total) as total'))
                ->groupBy('status')
                ->get(),
        ]);
    }
}
