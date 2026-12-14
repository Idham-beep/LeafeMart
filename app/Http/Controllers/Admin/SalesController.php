<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;

class SalesController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'Unauthorized');

        // Only completed orders count as sales
        $orders = Order::with('items.product.category')->where('status', 'completed')->get();

        // Dates are based on when the order was placed, in Malaysia time
        $tz = 'Asia/Kuala_Lumpur';
        $now = now($tz);
        $byDay = $orders->groupBy(fn ($o) => $o->created_at->copy()->timezone($tz)->format('Y-m-d'));
        $byMonth = $orders->groupBy(fn ($o) => $o->created_at->copy()->timezone($tz)->format('Y-m'));

        $totals = [
            'Today' => $byDay->get($now->format('Y-m-d'), collect())->sum('total'),
            'This month' => $byMonth->get($now->format('Y-m'), collect())->sum('total'),
            'All time' => $orders->sum('total'),
        ];

        // daily = last 30 days, monthly = last 12 months, yearly = last 5 years
        $period = in_array(request('period'), ['monthly', 'yearly']) ? request('period') : 'daily';

        [$count, $unit, $key, $label] = match ($period) {
            'monthly' => [12, 'month', 'Y-m', 'M Y'],
            'yearly' => [5, 'year', 'Y', 'Y'],
            default => [30, 'day', 'Y-m-d', 'd M'],
        };

        $grouped = $orders->groupBy(fn ($o) => $o->created_at->copy()->timezone($tz)->format($key));
        $current = $now->copy()->startOf($unit);

        $trend = collect(range($count - 1, 0))->mapWithKeys(function ($i) use ($current, $unit, $key, $label, $grouped) {
            $date = $current->copy()->sub($unit, $i);

            return [$date->format($label) => (float) $grouped->get($date->format($key), collect())->sum('total')];
        });

        // The other charts cover the same range as the trend
        $start = $current->copy()->sub($unit, $count - 1);
        $periodOrders = $orders->filter(fn ($o) => $o->created_at->gte($start));

        $byCategory = $periodOrders->flatMap->items
            ->groupBy(fn ($item) => $item->product?->category?->name ?? 'Other')
            ->map(fn ($items) => round($items->sum(fn ($i) => $i->quantity * $i->unit_price), 2))
            ->sortDesc();

        $averageOrder = $periodOrders->avg('total') ?? 0;

        $topProducts = $periodOrders->flatMap->items
            ->groupBy('product_id')
            ->map(fn ($items) => [
                'name' => $items->first()->product?->name ?? 'Deleted product',
                'quantity' => $items->sum('quantity'),
                'revenue' => $items->sum(fn ($item) => $item->quantity * $item->unit_price),
            ])
            ->sortByDesc('quantity')
            ->take(5);

        $orderCount = $periodOrders->count();

        $lowStock = Product::with('variations')->get()
            ->filter(fn ($product) => $product->total_stock <= 5)
            ->sortBy(fn ($product) => $product->total_stock);

        return view('admin.sales', compact('totals', 'period', 'trend', 'byCategory', 'averageOrder', 'topProducts', 'orderCount', 'lowStock'));
    }

    public function export()
    {
        abort_unless(auth()->user()?->isAdmin(), 403, 'Unauthorized');

        $dates = request()->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);

        $tz = 'Asia/Kuala_Lumpur';
        $from = \Carbon\Carbon::parse($dates['from'], $tz)->startOfDay()->utc();
        $to = \Carbon\Carbon::parse($dates['to'], $tz)->endOfDay()->utc();

        $orders = Order::where('status', 'completed')
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

        return response()->streamDownload(function () use ($orders, $tz) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Order ID', 'Date', 'Time', 'Total (RM)']);

            foreach ($orders as $order) {
                fputcsv($file, [$order->id, $order->created_at->copy()->timezone($tz)->format('Y-m-d'), $order->created_at->copy()->timezone($tz)->format('H:i'), number_format($order->total, 2, '.', '')]);
            }

            fputcsv($file, ['', '', 'TOTAL', number_format($orders->sum('total'), 2, '.', '')]);
            fclose($file);
        }, "sales_{$dates['from']}_to_{$dates['to']}.csv", ['Content-Type' => 'text/csv']);
    }
}
