@extends('layouts.auth')

@section('title', 'Tổng quan Dashboard Kinh doanh')

@section('content')
<div class="space-y-4">
    {{-- Thanh tiêu đề & bộ lọc --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-bold text-slate-900">Tổng Quan Kinh Doanh</h2>
            <p class="text-xs text-slate-500">Số liệu hoạt động trực tuyến theo chi nhánh và ngày chọn.</p>
        </div>

        <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="filter" value="{{ $filter }}">

            <input type="date"
                   name="date"
                   value="{{ $selectedDate }}"
                   class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700 shadow-2xs focus:border-indigo-500 focus:outline-none">

            <select name="branch_id"
                    onchange="this.form.submit()"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700 shadow-2xs focus:border-indigo-500 focus:outline-none">
                @foreach($branches as $b)
                    @php
                        $bId = is_object($b) ? $b->id : $b['id'];
                        $bName = is_object($b) ? $b->name : $b['name'];
                    @endphp
                    <option value="{{ $bId }}" {{ (int)$branchId === (int)$bId ? 'selected' : '' }}>
                        {{ $bName }}
                    </option>
                @endforeach
            </select>

            <button type="submit"
                    class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white shadow-2xs hover:bg-indigo-700">
                Lọc
            </button>

            <button type="button"
                    onclick="openDayDetailModal('{{ $selectedDate }}')"
                    class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-medium text-indigo-700 hover:bg-indigo-100">
                Xem chi tiết ngày
            </button>

            <a href="{{ route('admin.dashboard', ['branch_id' => $branchId, 'filter' => $filter, 'date' => $selectedDate]) }}"
               class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50">
                Làm mới
            </a>
        </form>
    </div>

    {{-- 4 thẻ KPI chính --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">
                Doanh thu ({{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }})
            </div>
            <div class="mt-1 text-2xl font-bold text-slate-900">
                {{ number_format($doanhThu, 0, ',', '.') }} đ
            </div>
            <div class="mt-1 text-xs text-emerald-700">
                Tổng đơn hợp lệ: {{ number_format($tongDon) }} đơn
            </div>
        </div>

        <div class="rounded-xl border border-blue-200 bg-blue-50/60 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-blue-700">
                Bát phở đã bán
            </div>
            <div class="mt-1 text-2xl font-bold text-slate-900">
                {{ number_format($soBatPhoDaBan) }} bát phở
            </div>
            <div class="mt-1 text-xs text-blue-700">
                Tính trong ngày {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}
            </div>
        </div>

        <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">
                Món ăn bán chạy
            </div>
            <div class="mt-1 truncate text-lg font-bold text-slate-900" title="{{ $monBanChay->dish->name ?? 'Chưa có dữ liệu' }}">
                {{ $monBanChay->dish->name ?? 'Chưa có dữ liệu' }}
            </div>
            <div class="mt-1 text-xs text-amber-700">
                Đã bán: {{ number_format($monBanChay->total_qty ?? 0) }} phần
            </div>
        </div>

        <div class="rounded-xl border border-rose-200 bg-rose-50/60 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-rose-700">
                Ít được lên món
            </div>
            <div class="mt-1 truncate text-lg font-bold text-slate-900" title="{{ $monItOrder->dish->name ?? 'Chưa có dữ liệu' }}">
                {{ $monItOrder->dish->name ?? 'Chưa có dữ liệu' }}
            </div>
            <div class="mt-1 text-xs text-rose-700">
                Chỉ đạt: {{ number_format($monItOrder->total_qty ?? 0) }} phần
            </div>
        </div>
    </div>

    {{-- Biểu đồ doanh thu & Cơ cấu phương thức thanh toán --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs lg:col-span-8">
            <div class="mb-3 flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Biểu Đồ Tăng Trưởng Doanh Thu</h3>
                    <p class="text-xs text-slate-500">Mốc thời gian quanh ngày {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}</p>
                </div>
                <form method="GET" action="{{ route('admin.dashboard') }}">
                    <input type="hidden" name="branch_id" value="{{ $branchId }}">
                    <input type="hidden" name="date" value="{{ $selectedDate }}">
                    <select name="filter"
                            onchange="this.form.submit()"
                            class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs text-slate-700 focus:border-indigo-500 focus:outline-none">
                        <option value="week" {{ $filter === 'week' ? 'selected' : '' }}>Theo Tuần</option>
                        <option value="month" {{ $filter === 'month' ? 'selected' : '' }}>Theo Tháng</option>
                        <option value="year" {{ $filter === 'year' ? 'selected' : '' }}>Theo Năm</option>
                    </select>
                </form>
            </div>
            <div class="h-64">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <div class="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-4 shadow-2xs lg:col-span-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Cơ Cấu Phương Thức Thanh Toán</h3>
                <p class="text-xs text-slate-500">Tiền mặt so với chuyển khoản / QR</p>
            </div>
            <div class="mx-auto my-2 h-44 w-44">
                <canvas id="paymentChart"></canvas>
            </div>
            <div class="space-y-1.5 border-t border-slate-100 pt-2.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-600">Tiền mặt</span>
                    <strong class="font-semibold text-slate-900">{{ number_format($paymentStats['cash'] ?? 0, 0, ',', '.') }} đ</strong>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-600">Chuyển khoản / QR</span>
                    <strong class="font-semibold text-indigo-600">{{ number_format($paymentStats['transfer'] ?? 0, 0, ',', '.') }} đ</strong>
                </div>
            </div>
        </div>
    </div>

    {{-- Khối theo giờ: Giờ đông khách / Giờ ít khách + Top món giờ cao điểm + Lượng đơn theo giờ --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div class="flex flex-col justify-between gap-3 lg:col-span-3">
            <div class="flex-1 rounded-xl border border-amber-200 bg-amber-50/50 p-4">
                <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Giờ đông khách</div>
                <div class="mt-1.5 text-lg font-bold text-slate-900">{{ $gioBanChay ?? 'Chưa có dữ liệu' }}</div>
                <div class="mt-1 text-xs text-amber-700">{{ number_format($gioDongKhachDon) }} đơn trong kỳ</div>
            </div>

            <div class="flex-1 rounded-xl border border-sky-200 bg-sky-50/50 p-4">
                <div class="text-[11px] font-bold uppercase tracking-wider text-sky-700">Giờ ít khách</div>
                <div class="mt-1.5 text-lg font-bold text-slate-900">{{ $gioItKhach ?? 'Chưa có dữ liệu' }}</div>
                <div class="mt-1 text-xs text-sky-700">{{ number_format($gioItKhachDon) }} đơn trong kỳ</div>
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs lg:col-span-4">
            <h3 class="text-sm font-bold text-slate-900">Món Bán Chạy Giờ Đông Khách</h3>
            <p class="mb-3 text-xs text-slate-500">Khung giờ {{ $gioBanChay ?? 'chưa xác định' }}</p>

            @if(isset($topMonGioDongKhach) && $topMonGioDongKhach->isNotEmpty())
                <div class="space-y-2">
                    @foreach($topMonGioDongKhach as $idx => $dish)
                        <div class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50/70 px-3 py-2 text-xs">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber-100 text-[11px] font-bold text-amber-700">
                                    {{ $idx + 1 }}
                                </span>
                                <span class="truncate font-medium text-slate-800">{{ $dish->name }}</span>
                            </div>
                            <span class="ml-2 shrink-0 font-semibold text-slate-700">{{ number_format($dish->total_qty) }} phần</span>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="py-8 text-center text-xs text-slate-400">Chưa có dữ liệu món trong giờ cao điểm.</div>
            @endif
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs lg:col-span-5">
            <h3 class="text-sm font-bold text-slate-900">Lượng Đơn Theo Giờ</h3>
            <p class="mb-3 text-xs text-slate-500">Phân bổ đơn hàng trong ngày {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}</p>
            <div class="h-52">
                <canvas id="hourlyOrdersChart"></canvas>
            </div>
        </div>
    </div>

    {{-- So sánh giữa các chi nhánh --}}
    @if(isset($branchComparison) && $branchComparison->isNotEmpty())
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs">
        <div class="mb-3">
            <h3 class="text-sm font-bold text-slate-900">So Sánh Giữa Các Chi Nhánh</h3>
            <p class="text-xs text-slate-500">Dữ liệu ngày {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                        <th class="px-3 py-2 font-semibold">Chi nhánh</th>
                        <th class="px-3 py-2 text-right font-semibold">Số đơn</th>
                        <th class="px-3 py-2 text-right font-semibold">Bát phở bán ra</th>
                        <th class="px-3 py-2 text-right font-semibold">Doanh thu</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($branchComparison as $bRow)
                        <tr class="{{ $bRow->is_current ? 'bg-indigo-50/60 font-semibold text-slate-900' : 'text-slate-700 hover:bg-slate-50' }}">
                            <td class="px-3 py-2">
                                {{ $bRow->name }}
                                @if($bRow->is_current)
                                    <span class="ml-1.5 inline-block rounded-full bg-indigo-600 px-2 py-0.5 text-[10px] font-medium text-white">Đang xem</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-right">{{ number_format($bRow->orders_count) }}</td>
                            <td class="px-3 py-2 text-right">{{ number_format($bRow->pho_count) }}</td>
                            <td class="px-3 py-2 text-right">{{ number_format($bRow->revenue, 0, ',', '.') }} đ</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- Đơn hàng gần đây --}}
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs">
        <h3 class="text-sm font-bold text-slate-900">Đơn Hàng Gần Đây</h3>
        <p class="mb-3 text-xs text-slate-500">Chi tiết món, thời gian và thanh toán — bấm vào từng đơn để xem đầy đủ</p>

        <div class="space-y-2">
            @forelse($donHangs as $don)
                @php
                    $code = $don->order_code ?? $don->code ?? ('#' . $don->id);
                    $amount = $don->total_amount ?? $don->grand_total ?? $don->final_amount ?? $don->amount ?? $don->total ?? 0;
                @endphp
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2.5 text-xs hover:bg-slate-50">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-slate-900">Đơn {{ $code }}</span>
                            @if(isset($don->status))
                                <span class="rounded border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] text-slate-700">{{ $don->status }}</span>
                            @endif
                            @if(isset($don->created_at))
                                <span class="text-slate-400">{{ $don->created_at }}</span>
                            @endif
                        </div>
                        @if(!empty($don->items_summary))
                            <div class="mt-1 truncate text-[11px] text-slate-500">
                                Món: {{ $don->items_summary }}
                            </div>
                        @endif
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <strong class="font-bold text-indigo-600">{{ number_format($amount, 0, ',', '.') }} đ</strong>
                        <button type="button"
                                onclick="openOrderDetailModal({{ $don->id }})"
                                class="font-medium text-indigo-600 hover:underline">
                            Chi tiết →
                        </button>
                    </div>
                </div>
            @empty
                <div class="text-xs text-slate-500">Chưa có đơn hàng nào.</div>
            @endforelse
        </div>
    </div>
</div>

{{-- Modal Chi Tiết Đơn Hàng --}}
<div id="orderDetailModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4">
    <div class="w-full max-w-md rounded-xl border border-slate-200 bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h4 id="orderDetailTitle" class="text-sm font-bold text-slate-900">Chi tiết đơn hàng</h4>
            <button type="button" onclick="closeModal('orderDetailModal')" class="text-slate-400 hover:text-slate-700">✕</button>
        </div>
        <div id="orderDetailBody" class="p-4 text-xs text-slate-700">
            <div class="text-slate-500">Đang tải...</div>
        </div>
    </div>
</div>

{{-- Modal Chi Tiết Ngày --}}
<div id="dayDetailModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4">
    <div class="flex max-h-[85vh] w-full max-w-2xl flex-col rounded-xl border border-slate-200 bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h4 id="dayDetailTitle" class="text-sm font-bold text-slate-900">Chi tiết ngày</h4>
            <button type="button" onclick="closeModal('dayDetailModal')" class="text-slate-400 hover:text-slate-700">✕</button>
        </div>
        <div id="dayDetailBody" class="overflow-y-auto p-4 text-xs text-slate-700">
            <div class="text-slate-500">Đang tải dữ liệu ngày...</div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const formatVnd = (n) => new Intl.NumberFormat('vi-VN').format(Number(n || 0)) + ' đ';

    function openModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('hidden');
        el.classList.add('flex');
    }

    function closeModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.add('hidden');
        el.classList.remove('flex');
    }

    document.addEventListener('click', (e) => {
        if (e.target.id === 'orderDetailModal') closeModal('orderDetailModal');
        if (e.target.id === 'dayDetailModal') closeModal('dayDetailModal');
    });

    const revCtx = document.getElementById('revenueChart');
    if (revCtx) {
        new Chart(revCtx, {
            type: 'line',
            data: {
                labels: @json($chartLabels),
                datasets: [{
                    label: 'Doanh thu (VNĐ)',
                    data: @json($chartData),
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.12)',
                    fill: true,
                    tension: 0.35
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } }
            }
        });
    }

    const payCtx = document.getElementById('paymentChart');
    if (payCtx) {
        new Chart(payCtx, {
            type: 'doughnut',
            data: {
                labels: ['Tiền mặt', 'Chuyển khoản / QR'],
                datasets: [{
                    data: [{{ (float) ($paymentStats['cash'] ?? 0) }}, {{ (float) ($paymentStats['transfer'] ?? 0) }}],
                    backgroundColor: ['#10b981', '#4f46e5']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: { legend: { display: false } }
            }
        });
    }

    const hourlyCtx = document.getElementById('hourlyOrdersChart');
    if (hourlyCtx) {
        new Chart(hourlyCtx, {
            type: 'bar',
            data: {
                labels: @json($hourlyOrderLabels),
                datasets: [{
                    label: 'Số đơn',
                    data: @json($hourlyOrderData),
                    backgroundColor: '#f59e0b',
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                },
                plugins: { legend: { display: false } }
            }
        });
    }

    async function openOrderDetailModal(orderId) {
        const bodyEl = document.getElementById('orderDetailBody');
        const titleEl = document.getElementById('orderDetailTitle');
        bodyEl.innerHTML = '<div class="text-slate-500">Đang tải...</div>';
        openModal('orderDetailModal');

        try {
            const url = `{{ url('/admin/dashboard/orders') }}/${orderId}?branch_id={{ $branchId }}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();

            if (!res.ok) {
                bodyEl.innerHTML = `<div class="text-rose-600">${data.message || 'Không tải được chi tiết đơn.'}</div>`;
                return;
            }

            titleEl.textContent = `Chi tiết đơn ${data.code}`;
            const itemsHtml = (data.items || []).map(item => `
                <tr class="border-t border-slate-100">
                    <td class="py-1.5">${item.name}</td>
                    <td class="py-1.5 text-center">${item.quantity}</td>
                    <td class="py-1.5 text-right">${formatVnd(item.unit_price)}</td>
                </tr>
            `).join('') || '<tr><td colspan="3" class="py-2 text-center text-slate-400">Không có món</td></tr>';

            bodyEl.innerHTML = `
                <div class="mb-3 space-y-1 text-xs">
                    <div><span class="text-slate-500">Trạng thái:</span> <strong>${data.status || '-'}</strong></div>
                    <div><span class="text-slate-500">Thanh toán:</span> <strong>${data.payment_method || 'Chưa rõ'}</strong></div>
                    <div><span class="text-slate-500">Thời gian:</span> <span>${data.created_at || '-'}</span></div>
                </div>
                <table class="mb-3 w-full border-collapse text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 text-slate-500">
                            <th class="pb-1">Món</th>
                            <th class="pb-1 text-center">SL</th>
                            <th class="pb-1 text-right">Đơn giá</th>
                        </tr>
                    </thead>
                    <tbody>${itemsHtml}</tbody>
                </table>
                <div class="text-right text-sm font-bold text-indigo-600">Tổng cộng: ${formatVnd(data.total_amount)}</div>
            `;
        } catch (err) {
            bodyEl.innerHTML = '<div class="text-rose-600">Lỗi kết nối khi tải đơn hàng.</div>';
        }
    }

    async function openDayDetailModal(dateStr) {
        const bodyEl = document.getElementById('dayDetailBody');
        const titleEl = document.getElementById('dayDetailTitle');
        titleEl.textContent = `Chi tiết ngày ${dateStr}`;
        bodyEl.innerHTML = '<div class="text-slate-500">Đang tải dữ liệu ngày...</div>';
        openModal('dayDetailModal');

        try {
            const url = `{{ route('admin.dashboard.day-detail') }}?branch_id={{ $branchId }}&date=${encodeURIComponent(dateStr)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();

            if (!res.ok) {
                bodyEl.innerHTML = `<div class="text-rose-600">${data.message || 'Không tải được dữ liệu ngày.'}</div>`;
                return;
            }

            const hourlyHtml = (data.hourly || []).map(h => `
                <tr class="border-t border-slate-100">
                    <td class="px-2 py-1.5">${h.hour_label}</td>
                    <td class="px-2 py-1.5 text-right">${h.orders_count}</td>
                    <td class="px-2 py-1.5 text-right">${formatVnd(h.revenue)}</td>
                </tr>
            `).join('') || '<tr><td colspan="3" class="px-2 py-2 text-center text-slate-400">Chưa có giao dịch theo giờ</td></tr>';

            const dishHtml = (data.top_dishes || []).map(d => `
                <li class="flex items-center justify-between px-2.5 py-1.5 text-xs">
                    <span class="truncate">${d.name}</span>
                    <span class="ml-2 rounded-full bg-indigo-100 px-2 py-0.5 font-semibold text-indigo-700">${d.qty}</span>
                </li>
            `).join('') || '<li class="px-2.5 py-2 text-xs text-slate-400">Chưa có món bán ra</li>';

            bodyEl.innerHTML = `
                <div class="mb-4 grid grid-cols-2 gap-3">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <div class="text-[11px] text-slate-500">Tổng doanh thu ngày</div>
                        <div class="mt-0.5 text-sm font-bold text-emerald-600">${formatVnd(data.revenue)}</div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <div class="text-[11px] text-slate-500">Tổng đơn hợp lệ</div>
                        <div class="mt-0.5 text-sm font-bold text-slate-900">${data.orders_count} đơn</div>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
                    <div class="md:col-span-7">
                        <h5 class="mb-2 text-xs font-bold text-slate-800">Phân bổ theo khung giờ</h5>
                        <div class="overflow-hidden rounded-lg border border-slate-200">
                            <table class="w-full border-collapse text-left text-xs">
                                <thead class="bg-slate-50 text-slate-600">
                                    <tr>
                                        <th class="px-2 py-1.5 font-semibold">Khung giờ</th>
                                        <th class="px-2 py-1.5 text-right font-semibold">Số đơn</th>
                                        <th class="px-2 py-1.5 text-right font-semibold">Doanh thu</th>
                                    </tr>
                                </thead>
                                <tbody>${hourlyHtml}</tbody>
                            </table>
                        </div>
                    </div>
                    <div class="md:col-span-5">
                        <h5 class="mb-2 text-xs font-bold text-slate-800">Top món bán trong ngày</h5>
                        <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200">${dishHtml}</ul>
                    </div>
                </div>
            `;
        } catch (err) {
            bodyEl.innerHTML = '<div class="text-rose-600">Lỗi kết nối khi tải chi tiết ngày.</div>';
        }
    }
</script>
@endpush
