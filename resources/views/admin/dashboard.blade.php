@extends('layouts.auth')

@section('heading', $title ?? 'Tổng quan Dashboard Kinh doanh')

@section('content')
@php
    $recentItemsByOrder = collect();
    if (
        \Illuminate\Support\Facades\Schema::hasTable('order_items') &&
        \Illuminate\Support\Facades\Schema::hasColumn('order_items', 'order_id') &&
        !empty($donHangs)
    ) {
        $orderIds = collect($donHangs)->pluck('id')->filter()->values()->all();
        if (!empty($orderIds)) {
            $q = \Illuminate\Support\Facades\DB::table('order_items')
                ->whereIn('order_items.order_id', $orderIds);

            $qtyCol = \Illuminate\Support\Facades\Schema::hasColumn('order_items', 'quantity')
                ? 'order_items.quantity'
                : '1';

            if (\Illuminate\Support\Facades\Schema::hasTable('menu_items') && \Illuminate\Support\Facades\Schema::hasColumn('order_items', 'menu_item_id')) {
                $q->leftJoin('menu_items', 'order_items.menu_item_id', '=', 'menu_items.id');
                $rows = $q->select(
                    'order_items.order_id',
                    \Illuminate\Support\Facades\DB::raw("COALESCE(menu_items.name, CONCAT('Món #', order_items.menu_item_id)) as item_name"),
                    \Illuminate\Support\Facades\DB::raw($qtyCol . ' as qty')
                )->get();
            } else {
                $rows = $q->select(
                    'order_items.order_id',
                    \Illuminate\Support\Facades\DB::raw("'Món ăn' as item_name"),
                    \Illuminate\Support\Facades\DB::raw($qtyCol . ' as qty')
                )->get();
            }

            $recentItemsByOrder = $rows->groupBy('order_id');
        }
    }
@endphp

<div class="space-y-6">
    {{-- Header & Bộ lọc chi nhánh --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Tổng Quan Kinh Doanh</h2>
            <p class="text-sm text-slate-500 dark:text-slate-400">Số liệu hoạt động trực tuyến theo thời gian thực tại chi nhánh.</p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button onclick="window.location.reload();" type="button" class="inline-flex items-center gap-1.5 rounded-xl bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm border border-slate-300 hover:bg-slate-50 dark:bg-slate-800 dark:border-slate-700 dark:text-slate-200">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.992 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" /></svg>
                Làm mới
            </button>

            <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-center gap-3">
                <input type="hidden" name="filter" value="{{ $filter ?? 'week' }}">
                <select name="branch_id" onchange="this.form.submit()"
                        class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm focus:border-indigo-500 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                    @foreach($branches ?? [] as $branch)
                        @php
                            $bId = data_get($branch, 'id', 1);
                            $bName = data_get($branch, 'name', 'Chi nhánh');
                        @endphp
                        <option value="{{ $bId }}" {{ (isset($branchId) && $branchId == $bId) ? 'selected' : '' }}>
                            {{ $bName }}
                        </option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    {{-- Tầng 1: 4 Ô Thống Kê --}}
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/70 p-6 shadow-sm dark:border-emerald-800/60 dark:bg-emerald-950/30">
            <span class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Doanh thu · {{ $periodLabel ?? 'Tuần này' }}</span>
            <h3 class="mt-3 text-2xl font-extrabold text-emerald-950 dark:text-white">{{ number_format((float) ($doanhThu ?? 0), 0, ',', '.') }} đ</h3>
            <p class="mt-1 text-xs font-medium text-emerald-700/80 dark:text-emerald-300/70">Dữ liệu từ quầy thu ngân</p>
        </div>

        <div class="rounded-2xl border border-indigo-200/80 bg-indigo-50/70 p-6 shadow-sm dark:border-indigo-800/60 dark:bg-indigo-950/30">
            <span class="text-xs font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400">Bát phở đã bán · {{ $periodLabel ?? 'Tuần này' }}</span>
            <h3 class="mt-3 text-2xl font-extrabold text-indigo-950 dark:text-white">{{ number_format((int) ($soBatPhoDaBan ?? 0), 0, ',', '.') }} bát phở</h3>
            <p class="mt-1 text-xs font-medium text-indigo-700/80 dark:text-indigo-300/70">Các món phở bán ra {{ mb_strtolower($periodLabel ?? 'Tuần này') }}</p>
        </div>

        <div class="rounded-2xl border border-amber-200/80 bg-amber-50/70 p-6 shadow-sm dark:border-amber-800/60 dark:bg-amber-950/30">
            <span class="text-xs font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">Món ăn bán chạy · {{ $periodLabel ?? 'Tuần này' }}</span>
            <h3 class="mt-3 text-xl font-extrabold text-amber-950 dark:text-white truncate">
                {{ data_get($monBanChay, 'dish.name', 'Chưa có dữ liệu') }}
            </h3>
            <p class="mt-1 text-xs font-semibold text-amber-700 dark:text-amber-400">
                Đã bán: {{ data_get($monBanChay, 'total_qty', 0) }} phần
            </p>
        </div>

        <div class="rounded-2xl border border-rose-200/80 bg-rose-50/70 p-6 shadow-sm dark:border-rose-800/60 dark:bg-rose-950/30">
            <span class="text-xs font-bold uppercase tracking-wider text-rose-700 dark:text-rose-400">Ít được lên món · {{ $periodLabel ?? 'Tuần này' }}</span>
            <h3 class="mt-3 text-xl font-extrabold text-rose-950 dark:text-white truncate">
                {{ data_get($monItOrder, 'dish.name', 'Chưa có dữ liệu') }}
            </h3>
            <p class="mt-1 text-xs font-semibold text-rose-700 dark:text-rose-400">
                Chỉ đạt: {{ data_get($monItOrder, 'total_qty', 0) }} phần
            </p>
        </div>
    </div>

    {{-- Tầng 2: Biểu đồ doanh thu & Cơ cấu thanh toán --}}
    @php
        $cashVal = (float) data_get($paymentStats ?? [], 'cash', 0);
        $transferVal = (float) data_get($paymentStats ?? [], 'transfer', 0);
        $revenueHeadingMap = [
            'day' => 'Biểu Đồ Doanh Thu Theo Giờ Hôm Nay',
            'week' => 'Biểu Đồ Tăng Trưởng Doanh Thu Theo Tuần',
            'month' => 'Biểu Đồ Tăng Trưởng Doanh Thu Theo Tháng',
            'year' => 'Biểu Đồ Tăng Trưởng Doanh Thu Theo Năm',
        ];
        $revenueDescMap = [
            'day' => 'Tiền đã thu theo từng giờ trong ca bán 6h–12h',
            'week' => 'Các ngày trong tuần (Thứ 2 - Chủ Nhật)',
            'month' => 'Các tuần trong tháng hiện tại',
            'year' => 'Các tháng trong năm hiện tại',
        ];
        $currentFilterKey = $filter ?? 'week';
        $revenueHeading = $revenueHeadingMap[$currentFilterKey] ?? 'Biểu Đồ Tăng Trưởng Doanh Thu Theo Tuần';
        $revenueDesc = $revenueDescMap[$currentFilterKey] ?? 'Các ngày trong tuần (Thứ 2 - Chủ Nhật)';
    @endphp
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between mb-4">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white mb-1">{{ $revenueHeading }}</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $revenueDesc }}</p>
                </div>

                <form method="GET" action="{{ route('admin.dashboard') }}" class="shrink-0">
                    <input type="hidden" name="branch_id" value="{{ $branchId ?? 1 }}">
                    <select name="filter" onchange="this.form.submit()"
                            class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm focus:border-indigo-500 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                        <option value="day" {{ (($filter ?? 'week') == 'day') ? 'selected' : '' }}>Theo Ngày</option>
                        <option value="week" {{ (($filter ?? 'week') == 'week') ? 'selected' : '' }}>Theo Tuần</option>
                        <option value="month" {{ (($filter ?? 'week') == 'month') ? 'selected' : '' }}>Theo Tháng</option>
                        <option value="year" {{ (($filter ?? 'week') == 'year') ? 'selected' : '' }}>Theo Năm</option>
                    </select>
                </form>
            </div>
            <div class="relative h-72 w-full">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 flex flex-col justify-between">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Cơ Cấu Phương Thức Thanh Toán</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Tiền đã thu thành công · {{ $periodLabel ?? 'Tuần này' }}</p>
            </div>

            <div class="relative h-52 w-full my-3">
                <canvas id="paymentChart"></canvas>
            </div>

            <div class="space-y-2 border-t border-slate-100 pt-3 text-xs dark:border-slate-800">
                <div class="flex items-center justify-between">
                    <span class="font-medium text-slate-600 dark:text-slate-300">Tiền mặt</span>
                    <span class="font-bold text-slate-900 dark:text-white">{{ number_format($cashVal, 0, ',', '.') }} đ</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="font-medium text-slate-600 dark:text-slate-300">Chuyển khoản / QR</span>
                    <span class="font-bold text-indigo-600 dark:text-indigo-400">{{ number_format($transferVal, 0, ',', '.') }} đ</span>
                </div>
            </div>
        </div>
    </div>


    {{-- Tầng 2b: Giờ cao điểm --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Giờ Cao Điểm · {{ $periodLabel ?? 'Tuần này' }}</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Số đơn (cột) và tiền đã thu (đường) theo từng giờ trong ca bán 6h–12h</p>
            </div>
            @if (!empty($peakHour))
                <span class="inline-flex items-center gap-1.5 rounded-full bg-orange-50 px-3 py-1 text-xs font-bold text-orange-700 ring-1 ring-orange-200 dark:bg-orange-950/40 dark:text-orange-300 dark:ring-orange-800">
                    Cao điểm: {{ $peakHour['label'] }} · {{ $peakHour['orders'] }} đơn · {{ number_format($peakHour['revenue'], 0, ',', '.') }} đ
                </span>
            @else
                <span class="text-xs text-slate-400">Chưa có dữ liệu trong khoảng này</span>
            @endif
        </div>
        <div class="relative h-64 w-full">
            <canvas id="hourlyChart"></canvas>
        </div>
    </section>

    {{-- Tầng 2c: Top món bán chạy nhất / bán ít nhất --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        @foreach ([
            ['title' => 'Top 5 Món Bán Chạy Nhất', 'items' => $topItems ?? collect(), 'tone' => 'amber', 'empty' => 'Chưa có món nào được bán trong khoảng này.'],
            ['title' => 'Top 5 Món Bán Ít Nhất', 'items' => $leastItems ?? collect(), 'tone' => 'rose', 'empty' => 'Chưa có dữ liệu món.'],
        ] as $rankBox)
            <section class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ $rankBox['title'] }}</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ $periodLabel ?? 'Tuần này' }} · số phần, doanh thu và % đóng góp doanh thu</p>
                <ol class="mt-4 space-y-2">
                    @forelse ($rankBox['items'] as $rank => $rankItem)
                        <li class="flex items-center gap-3 rounded-xl bg-slate-50 px-3.5 py-2.5 dark:bg-slate-800/60">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-extrabold {{ $rankBox['tone'] === 'amber' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800' }}">{{ $rank + 1 }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-slate-800 dark:text-white">{{ $rankItem['name'] }}</p>
                                <div class="mt-1 h-1.5 w-full rounded-full bg-slate-200 dark:bg-slate-700">
                                    <div class="h-1.5 rounded-full {{ $rankBox['tone'] === 'amber' ? 'bg-amber-500' : 'bg-rose-400' }}" style="width: {{ min(100, $rankItem['percent']) }}%"></div>
                                </div>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-sm font-bold text-slate-900 dark:text-white">{{ $rankItem['qty'] }} phần</p>
                                <p class="text-[11px] text-slate-500">{{ number_format($rankItem['revenue'], 0, ',', '.') }} đ · {{ $rankItem['percent'] }}%</p>
                            </div>
                        </li>
                    @empty
                        <li class="py-4 text-center text-sm text-slate-500">{{ $rankBox['empty'] }}</li>
                    @endforelse
                </ol>
            </section>
        @endforeach
    </div>

    {{-- Tầng 2d: So sánh hiệu suất chi nhánh (biểu đồ cột + bảng đối chiếu) --}}
    @if (($branchComparison ?? collect())->count() >= 2)
        @php
            // Màu riêng cho từng chi nhánh: cột, chữ số liệu.
            $branchColors = [
                ['bar' => 'bg-gradient-to-b from-indigo-500 to-indigo-600', 'text' => 'text-indigo-600 dark:text-indigo-400'],
                ['bar' => 'bg-gradient-to-b from-emerald-500 to-emerald-600', 'text' => 'text-emerald-600 dark:text-emerald-400'],
                ['bar' => 'bg-gradient-to-b from-amber-400 to-amber-500', 'text' => 'text-amber-600 dark:text-amber-400'],
                ['bar' => 'bg-gradient-to-b from-rose-500 to-rose-600', 'text' => 'text-rose-600 dark:text-rose-400'],
            ];
            $colorOf = fn (int $index): array => $branchColors[$index % count($branchColors)];

            $formatMoney = fn ($value): string => number_format((float) $value, 0, ',', '.').' đ';
            $formatAxis = function (float $value, bool $money): string {
                if (! $money) {
                    return number_format($value, 0, ',', '.');
                }
                if ($value >= 1000000) {
                    return rtrim(rtrim(number_format($value / 1000000, 1, '.', ''), '0'), '.').'tr';
                }

                return $value >= 1000 ? round($value / 1000).'k' : (string) round($value);
            };

            $compareMetrics = [
                'revenue' => [
                    'tab' => 'Doanh thu đã thu',
                    'title' => 'Doanh thu đã thu (đ)',
                    'money' => true,
                    'value' => fn (array $b) => (float) $b['revenue'],
                    'label' => fn (array $b) => $formatMoney($b['revenue']),
                ],
                'bowls' => [
                    'tab' => 'Số bát phở đã bán',
                    'title' => 'Số bát phở đã bán (bát)',
                    'money' => false,
                    'value' => fn (array $b) => (int) $b['bowls'],
                    'label' => fn (array $b) => number_format((int) $b['bowls'], 0, ',', '.').' bát',
                ],
                'top_item' => [
                    'tab' => 'Món bán chạy',
                    'title' => 'Món bán chạy nhất (phần)',
                    'money' => false,
                    'value' => fn (array $b) => (int) $b['top_item_qty'],
                    'label' => fn (array $b) => $b['top_item_name']
                        ? $b['top_item_name'].' · '.$b['top_item_qty'].' phần'
                        : 'Chưa có',
                ],
            ];

            $leader = $branchComparison->sortByDesc('revenue')->first();
            $codes = $branchComparison->map(fn (array $b) => \Illuminate\Support\Str::before($b['short_name'], ' ('))->join(' / ');
            $branchNames = $branchComparison->pluck('name')->join(' và ');
        @endphp
        <section class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900" data-branch-compare>
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">So Sánh Hiệu Suất Chi Nhánh (Biểu Đồ Cột) · {{ $periodLabel ?? 'Tuần này' }}</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Đối chiếu trực tiếp giữa {{ $branchNames }}</p>
                </div>
                <div class="inline-flex flex-wrap gap-1 rounded-xl border border-slate-200 bg-slate-50 p-1 dark:border-slate-700 dark:bg-slate-800" role="tablist">
                    @foreach ($compareMetrics as $metricKey => $metric)
                        <button type="button" role="tab" data-compare-tab="{{ $metricKey }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $loop->first ? 'bg-white text-indigo-600 shadow-sm dark:bg-slate-900 dark:text-indigo-400' : 'text-slate-600 hover:text-slate-900 dark:text-slate-300' }}">
                            {{ $metric['tab'] }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-2">
                {{-- Biểu đồ cột --}}
                <div class="rounded-2xl border border-slate-200 bg-slate-50/60 p-5 dark:border-slate-700 dark:bg-slate-800/40">
                    @foreach ($compareMetrics as $metricKey => $metric)
                        @php
                            $values = $branchComparison->map($metric['value']);
                            $axisMax = max(1, (float) $values->max() * 1.2);
                        @endphp
                        <div data-compare-panel="{{ $metricKey }}" @class(['hidden' => ! $loop->first])>
                            <div class="flex items-center justify-between gap-3 text-xs">
                                <span class="font-bold text-slate-700 dark:text-slate-200">Chỉ số: {{ $metric['title'] }}</span>
                                <span class="text-slate-400">Bấm cột để chọn chi nhánh</span>
                            </div>

                            <div class="relative mt-6 h-56 pl-10">
                                {{-- Đường kẻ ngang + nhãn trục --}}
                                @foreach ([1, 0.75, 0.5, 0.25] as $step)
                                    <div class="absolute left-10 right-0 border-t border-dashed border-slate-200 dark:border-slate-700" style="bottom: {{ $step * 100 }}%">
                                        <span class="absolute -left-10 -top-2 w-9 text-right text-[10px] font-semibold text-slate-400">{{ $formatAxis($axisMax * $step, $metric['money']) }}</span>
                                    </div>
                                @endforeach
                                <div class="absolute bottom-0 left-10 right-0 border-t border-slate-300 dark:border-slate-600"></div>

                                <div class="relative flex h-full items-end justify-around gap-4">
                                    @foreach ($branchComparison as $index => $compareBranch)
                                        @php
                                            $value = $metric['value']($compareBranch);
                                            $isSelected = (int) $compareBranch['id'] === (int) ($branchId ?? 0);
                                        @endphp
                                        <a href="{{ route('admin.dashboard', ['branch_id' => $compareBranch['id'], 'filter' => $filter ?? 'week']) }}"
                                           title="Xem dashboard {{ $compareBranch['name'] }}"
                                           class="group flex h-full w-full max-w-[6rem] flex-col items-center justify-end">
                                            <span class="mb-1.5 text-center text-xs font-bold leading-tight {{ $colorOf($index)['text'] }}">{{ $metric['label']($compareBranch) }}</span>
                                            <span class="block w-full rounded-t-lg transition group-hover:opacity-85 {{ $colorOf($index)['bar'] }} {{ $isSelected ? 'ring-2 ring-offset-2 ring-slate-400 dark:ring-offset-slate-900' : '' }}"
                                                  style="height: {{ max(1, $value / $axisMax * 100) }}%"></span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>

                            <div class="mt-2 flex justify-around gap-4 pl-10">
                                @foreach ($branchComparison as $compareBranch)
                                    <span class="w-full max-w-[6rem] text-center text-xs font-semibold text-slate-700 dark:text-slate-200">{{ $compareBranch['short_name'] }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Chi nhánh dẫn đầu + bảng đối chiếu --}}
                <div class="rounded-2xl border border-slate-200 p-5 dark:border-slate-700">
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-800/60 dark:bg-emerald-950/30">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">🏆 Chi nhánh dẫn đầu kỳ này</p>
                        <p class="mt-1 text-base font-extrabold text-slate-900 dark:text-white">{{ $leader['name'] }}</p>
                        <p class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">
                            Dẫn đầu với <strong>{{ $formatMoney($leader['revenue']) }}</strong>
                            · <strong>{{ number_format((int) $leader['bowls'], 0, ',', '.') }} bát phở</strong>
                            ({{ number_format((int) $leader['orders'], 0, ',', '.') }} đơn)
                        </p>
                    </div>

                    @php
                        $compareRows = [
                            ['label' => 'Doanh thu', 'value' => fn (array $b) => $formatMoney($b['revenue']), 'colored' => true],
                            ['label' => 'Số bát phở', 'value' => fn (array $b) => number_format((int) $b['bowls'], 0, ',', '.').' bát', 'colored' => true],
                            ['label' => 'Món bán chạy', 'value' => fn (array $b) => $b['top_item_name'] ? $b['top_item_name'].' ('.$b['top_item_qty'].')' : '—', 'colored' => true],
                            ['label' => 'Giờ cao điểm', 'value' => fn (array $b) => $b['peak'], 'colored' => false],
                        ];
                    @endphp
                    <dl class="mt-3 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        @foreach ($compareRows as $compareRow)
                            <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                                <dt class="text-slate-600 dark:text-slate-300">{{ $compareRow['label'] }}{{ $compareRow['colored'] ? ' '.$codes : '' }}</dt>
                                <dd class="text-right font-bold">
                                    @foreach ($branchComparison as $index => $compareBranch)
                                        @if (! $loop->first)
                                            <span class="font-normal text-slate-400">{{ $compareRow['colored'] ? 'vs' : '/' }}</span>
                                        @endif
                                        <span class="{{ $compareRow['colored'] ? $colorOf($index)['text'] : 'text-slate-900 dark:text-white' }}">{{ $compareRow['value']($compareBranch) }}</span>
                                    @endforeach
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </section>
        <script>
            (() => {
                const root = document.currentScript.previousElementSibling;
                const activeClasses = ['bg-white', 'text-indigo-600', 'shadow-sm', 'dark:bg-slate-900', 'dark:text-indigo-400'];
                const idleClasses = ['text-slate-600', 'hover:text-slate-900', 'dark:text-slate-300'];

                root.querySelectorAll('[data-compare-tab]').forEach((tab) => {
                    tab.addEventListener('click', () => {
                        root.querySelectorAll('[data-compare-tab]').forEach((other) => {
                            const isActive = other === tab;
                            other.setAttribute('aria-selected', isActive ? 'true' : 'false');
                            other.classList.remove(...(isActive ? idleClasses : activeClasses));
                            other.classList.add(...(isActive ? activeClasses : idleClasses));
                        });
                        root.querySelectorAll('[data-compare-panel]').forEach((panel) => {
                            panel.classList.toggle('hidden', panel.dataset.comparePanel !== tab.dataset.compareTab);
                        });
                    });
                });
            })();
        </script>
    @endif

    {{-- Tầng 3: Đơn hàng gần đây & Chi tiết đơn (full-width) --}}
    <section class="w-full rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Đơn Hàng Gần Đây</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Chi tiết món, thời gian và thanh toán — bấm vào từng đơn để xem đầy đủ</p>
            </div>
        </div>

        <div class="space-y-3">
            @forelse($donHangs ?? [] as $dh)
                @php
                    $dhId = data_get($dh, 'id', '');
                    $dhCode = data_get($dh, 'order_code') ?: data_get($dh, 'code') ?: ('#' . $dhId);
                    $dhAmount = (float) (data_get($dh, 'total_amount') ?? data_get($dh, 'grand_total') ?? data_get($dh, 'amount') ?? 0);
                    $dhStatus = data_get($dh, 'status', '');
                    $dhPayment = data_get($dh, 'payment_method', '');
                    $dhCreated = data_get($dh, 'created_at', '');
                    $dhItems = $recentItemsByOrder->get($dhId, collect());
                @endphp
                <button type="button"
                        onclick="openOrderDetail({{ $dhId }})"
                        class="w-full text-left flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between p-4 rounded-xl bg-slate-50 hover:bg-indigo-50/60 dark:bg-slate-800/50 dark:hover:bg-slate-800 border border-slate-100 hover:border-indigo-200 dark:border-slate-800 transition">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-sm text-slate-800 dark:text-white">Đơn {{ $dhCode }}</span>
                            <span class="rounded-md bg-white px-2 py-0.5 text-[11px] font-medium text-slate-600 border border-slate-200 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300">
                                {{ $dhStatus !== '' ? $dhStatus : 'Đã ghi nhận' }}
                            </span>
                            @if($dhPayment !== '')
                                <span class="text-[11px] text-slate-500 dark:text-slate-400">• TT: {{ $dhPayment }}</span>
                            @endif
                            @if($dhCreated !== '')
                                <span class="text-[11px] text-slate-400">• {{ $dhCreated }}</span>
                            @endif
                        </div>

                        @if($dhItems->isNotEmpty())
                            <div class="mt-1.5 text-xs text-slate-600 dark:text-slate-300">
                                <span class="font-medium text-slate-500 dark:text-slate-400">Món:</span>
                                @foreach($dhItems as $idx => $rowItem)
                                    <span>{{ $rowItem->item_name }} (x{{ (int) $rowItem->qty }})</span>{{ !$loop->last ? ', ' : '' }}
                                @endforeach
                            </div>
                        @else
                            <div class="mt-1 text-xs text-slate-400">Bấm để xem chi tiết món của đơn hàng</div>
                        @endif
                    </div>

                    <div class="flex items-center gap-3 shrink-0">
                        <span class="font-bold text-sm text-indigo-600 dark:text-indigo-400">{{ number_format($dhAmount, 0, ',', '.') }} đ</span>
                        <span class="text-xs font-semibold text-slate-400">Chi tiết →</span>
                    </div>
                </button>
            @empty
                <p class="text-sm text-slate-500 py-4 text-center">Chưa có giao dịch đơn hàng nào.</p>
            @endforelse
        </div>
    </section>
</div>

{{-- Modal Chi Tiết Đơn Hàng --}}
<div id="orderDetailModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4" onclick="if(event.target === this) closeOrderDetail()">
    <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl dark:border-slate-700 dark:bg-slate-900">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3 dark:border-slate-800">
            <div>
                <h4 id="odTitle" class="text-base font-bold text-slate-900 dark:text-white">Chi tiết đơn hàng</h4>
                <p id="odMeta" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5"></p>
            </div>
            <button type="button" onclick="closeOrderDetail()" class="rounded-lg px-2.5 py-1 text-xs font-semibold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800">Đóng</button>
        </div>

        <div id="odBody" class="mt-4 max-h-72 overflow-y-auto space-y-2 text-sm">
            <p class="text-slate-500 text-center py-4">Đang tải dữ liệu...</p>
        </div>

        <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 dark:border-slate-800">
            <span class="text-xs font-semibold uppercase text-slate-500">Tổng tiền</span>
            <span id="odTotal" class="text-base font-extrabold text-indigo-600 dark:text-indigo-400">0 đ</span>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    function formatVnd(num) {
        return Number(num || 0).toLocaleString('vi-VN') + ' đ';
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text ?? '';
        return div.innerHTML;
    }

    function closeOrderDetail() {
        const modal = document.getElementById('orderDetailModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function openOrderDetail(orderId) {
        if (!orderId) return;
        const modal = document.getElementById('orderDetailModal');
        const titleEl = document.getElementById('odTitle');
        const metaEl = document.getElementById('odMeta');
        const bodyEl = document.getElementById('odBody');
        const totalEl = document.getElementById('odTotal');

        titleEl.textContent = 'Đơn #' + orderId;
        metaEl.textContent = '';
        totalEl.textContent = '0 đ';
        bodyEl.innerHTML = '<p class="text-slate-500 text-center py-4">Đang tải chi tiết đơn hàng...</p>';
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        const url = "{{ route('admin.dashboard.order-detail', ['id' => '__ID__']) }}".replace('__ID__', orderId);

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(res => {
                if (!res.ok) throw new Error('Không thể tải chi tiết đơn');
                return res.json();
            })
            .then(data => {
                titleEl.textContent = 'Chi tiết Đơn ' + (data.code || ('#' + data.id));
                const metaParts = [];
                if (data.status) metaParts.push('Trạng thái: ' + data.status);
                if (data.branch_name) metaParts.push('Chi nhánh: ' + data.branch_name);
                if (data.payment_method) metaParts.push('TT: ' + data.payment_method);
                if (data.created_at) metaParts.push(data.created_at);
                metaEl.textContent = metaParts.join(' • ');

                totalEl.textContent = formatVnd(data.total_amount);

                const items = Array.isArray(data.items) ? data.items : [];
                if (items.length === 0) {
                    bodyEl.innerHTML = '<p class="text-slate-500 text-center py-4">Không có dòng món chi tiết cho đơn này.</p>';
                    return;
                }

                bodyEl.innerHTML = items.map(it => {
                    const qty = Number(it.quantity || 1);
                    const price = Number(it.unit_price || 0);
                    const lineTotal = qty * price;
                    return `
                        <div class="flex items-center justify-between rounded-xl bg-slate-50 dark:bg-slate-800/60 px-3.5 py-2.5 border border-slate-100 dark:border-slate-800">
                            <div>
                                <div class="font-semibold text-slate-800 dark:text-white">${escapeHtml(it.name)}</div>
                                <div class="text-xs text-slate-500">SL: ${qty} × ${formatVnd(price)}</div>
                            </div>
                            <span class="font-bold text-xs text-slate-700 dark:text-slate-200">${formatVnd(lineTotal)}</span>
                        </div>
                    `;
                }).join('');
            })
            .catch(() => {
                bodyEl.innerHTML = '<p class="text-rose-500 text-center py-4">Lỗi khi tải chi tiết đơn hàng.</p>';
            });
    }

    document.addEventListener("DOMContentLoaded", function () {
        const ctx = document.getElementById('revenueChart');
        if (ctx) {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: @json($chartLabels ?? []),
                    datasets: [{
                        label: 'Doanh thu (VNĐ)',
                        data: @json($chartData ?? []),
                        borderColor: '#6366f1',
                        backgroundColor: 'rgba(99, 102, 241, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.3
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, grid: { color: 'rgba(148, 163, 184, 0.1)' } },
                        x: { grid: { display: false } }
                    }
                }
            });
        }

        const paymentCtx = document.getElementById('paymentChart');
        if (paymentCtx) {
            const cashData = @json((float) data_get($paymentStats ?? [], 'cash', 0));
            const transferData = @json((float) data_get($paymentStats ?? [], 'transfer', 0));
            const hasPaymentData = (cashData + transferData) > 0;

            new Chart(paymentCtx, {
                type: 'doughnut',
                data: {
                    labels: hasPaymentData ? ['Tiền mặt', 'Chuyển khoản / QR'] : ['Chưa có dữ liệu'],
                    datasets: [{
                        data: hasPaymentData ? [cashData, transferData] : [1],
                        backgroundColor: hasPaymentData ? ['#10b981', '#6366f1'] : ['#cbd5e1'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '65%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                font: { size: 11 }
                            }
                        }
                    }
                }
            });
        }

        const hourlyCtx = document.getElementById('hourlyChart');
        if (hourlyCtx) {
            const hourlyRows = @json($hourly ?? []);
            const peakHour = @json(data_get($peakHour ?? null, 'hour'));
            new Chart(hourlyCtx, {
                data: {
                    labels: hourlyRows.map(row => row.label),
                    datasets: [
                        {
                            type: 'bar',
                            label: 'Số đơn',
                            data: hourlyRows.map(row => row.orders),
                            backgroundColor: hourlyRows.map(row => row.hour === peakHour ? '#f97316' : 'rgba(99, 102, 241, 0.55)'),
                            borderRadius: 6,
                            yAxisID: 'y'
                        },
                        {
                            type: 'line',
                            label: 'Tiền đã thu (VNĐ)',
                            data: hourlyRows.map(row => row.revenue),
                            borderColor: '#10b981',
                            backgroundColor: '#10b981',
                            tension: 0.3,
                            yAxisID: 'y1'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: 'Số đơn' }, grid: { color: 'rgba(148, 163, 184, 0.1)' } },
                        y1: { beginAtZero: true, position: 'right', grid: { display: false } },
                        x: { grid: { display: false } }
                    }
                }
            });
        }

    });
</script>
@endpush
@endsection
