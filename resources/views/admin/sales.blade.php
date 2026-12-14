@extends('layouts.app')

@section('title', 'Sales Dashboard')

@section('content')
<div class="page-header">
    <h1 class="page-title">Sales Dashboard</h1>
    <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary">Back to Dashboard</a>
</div>

<form method="GET" action="{{ route('admin.sales.export') }}" class="card" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 20px;">
    <strong>Sales report:</strong>
    <label>From <input type="date" name="from" required></label>
    <label>To <input type="date" name="to" required></label>
    <button type="submit" class="btn btn-primary">Download CSV</button>
</form>

@if($lowStock->isNotEmpty())
<div class="card" style="margin-bottom: 20px; border-left: 5px solid #EF4444;">
    <h3 style="color: #EF4444; margin-bottom: 10px;">Low stock (5 or fewer)</h3>
    @foreach($lowStock as $product)
    <div>{{ $product->name }}: <strong>{{ $product->total_stock }}</strong> left</div>
    @endforeach
</div>
@endif

<div class="grid grid-3" style="margin-bottom: 30px;">
    @foreach($totals as $label => $amount)
    <div class="card">
        <div style="color: var(--gray-400);">{{ $label }}</div>
        <div style="font-size: 30px; font-weight: 700; color: var(--primary-dark);">RM {{ number_format($amount, 2) }}</div>
    </div>
    @endforeach
</div>

<div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 20px;">
    @foreach(['daily' => 'Daily', 'monthly' => 'Monthly', 'yearly' => 'Yearly'] as $value => $text)
    <a href="{{ route('admin.sales', ['period' => $value]) }}" class="btn {{ $period === $value ? 'btn-primary' : 'btn-secondary' }}">{{ $text }}</a>
    @endforeach
    <span>{{ $orderCount }} completed order(s), average RM {{ number_format($averageOrder, 2) }}</span>
</div>

<div class="card" style="margin-bottom: 30px;">
    <h3 style="color: var(--primary-dark); margin-bottom: 20px;">{{ ucfirst($period) }} sales (RM)</h3>
    <div style="position: relative; height: 280px;"><canvas id="trendChart"></canvas></div>
</div>

<div class="grid grid-2" style="margin-bottom: 30px;">
    <div class="card" style="min-width: 0;">
        <h3 style="color: var(--primary-dark); margin-bottom: 20px;">Product sales by category (RM)</h3>
        <div style="position: relative; height: 260px;"><canvas id="categoryChart"></canvas></div>
    </div>
    <div class="card" style="min-width: 0;">
        <h3 style="color: var(--primary-dark); margin-bottom: 20px;">Top products (units)</h3>
        <div style="position: relative; height: 260px;"><canvas id="productChart"></canvas></div>
    </div>
</div>

<div class="card" style="overflow-x: auto;">
    <h3 style="color: var(--primary-dark); margin-bottom: 20px;">Top 5 products</h3>
    <table class="table">
        <thead>
            <tr><th>Product</th><th>Units sold</th><th>Product sales</th></tr>
        </thead>
        <tbody>
            @forelse($topProducts as $product)
            <tr>
                <td>{{ $product['name'] }}</td>
                <td>{{ $product['quantity'] }}</td>
                <td>RM {{ number_format($product['revenue'], 2) }}</td>
            </tr>
            @empty
            <tr><td colspan="3">No sales in this period. Mark an order as Completed to see it here.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>
<script>
    function drawChart(id, type, labels, data) {
        const colors = type === 'doughnut'
            ? ['#4A90D9', '#1E3A5F', '#10B981', '#F59E0B', '#A855F7', '#EF4444']
            : '#4A90D9';

        new Chart(document.getElementById(id), {
            type: type,
            data: { labels: labels, datasets: [{ data: data, backgroundColor: colors, borderColor: type === 'line' ? '#4A90D9' : '#fff' }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: type === 'doughnut', position: 'bottom' } } }
        });
    }

    drawChart('trendChart', 'bar', @json($trend->keys()), @json($trend->values()));
    drawChart('categoryChart', 'doughnut', @json($byCategory->keys()), @json($byCategory->values()));
    drawChart('productChart', 'bar', @json($topProducts->pluck('name')->values()), @json($topProducts->pluck('quantity')->values()));
</script>
@endsection
