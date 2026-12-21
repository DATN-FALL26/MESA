@php
    $allTables = $tables->flatten();
    $tableStatusValue = fn ($table) => $table->status instanceof \App\Enums\TableStatus
        ? $table->status->value
        : (string) $table->status;
    $statusLabels = [
        'available' => 'Trống',
        'occupied' => 'Đang dùng',
        'reserved' => 'Đã đặt',
        'cleaning' => 'Cần dọn',
    ];
    // Quán không nhận đặt bàn: không hiện "Đã đặt" ở thống kê, chú thích và bộ lọc
    // (vẫn giữ nhãn ở trên để bàn cũ lỡ ở trạng thái này vẫn hiển thị được).
    $filterStatusLabels = array_diff_key($statusLabels, ['reserved' => true]);
    $statusDefinitions = [
        ['key' => 'available', 'label' => 'Trống', 'icon' => 'M5.25 6.75h13.5M5.25 12h13.5M5.25 17.25h13.5'],
        ['key' => 'occupied', 'label' => 'Đang dùng', 'icon' => 'M15.75 6.75a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.25a7.5 7.5 0 0 1 15 0'],
        ['key' => 'cleaning', 'label' => 'Cần dọn', 'icon' => 'M4.5 19.5h15m-13.5-3 7.5-12 7.5 12h-15Z'],
    ];
    $statusCounts = $allTables->countBy(fn ($table) => $tableStatusValue($table));
    $selectedTable = $allTables->first();
    $selectedTableStatus = $selectedTable ? $tableStatusValue($selectedTable) : null;
@endphp

@extends('layouts.auth')

@section('title', 'Quản lý bàn | MESA')
@section('heading', 'Quản lý sơ đồ bàn')

@section('content')
    <div class="mx-auto max-w-[1600px] space-y-6" data-table-manager>
        <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="mb-2 inline-flex items-center gap-2 rounded-full border border-emerald-100 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                    Vận hành nhà hàng
                </div>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">Quản lý sơ đồ bàn</h1>
                <p class="mt-1.5 text-sm text-slate-500">Theo dõi tình trạng bàn và khu vực phục vụ trong thời gian thực.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if (isset($branches) && $branches->count() > 1)
                    <form method="GET" action="{{ route('tables.index') }}" class="inline-flex items-center">
                        <select name="branch_id" onchange="this.form.submit()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 focus:border-emerald-600 focus:outline-none focus:ring-1 focus:ring-emerald-600">
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected($branch->id === $currentBranchId)>
                                    {{ $branch->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif
                <button type="button" data-refresh-tables class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:cursor-wait disabled:opacity-60">
                    <svg data-refresh-icon class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 12a8.25 8.25 0 0 1-14.09 5.84M3.75 12A8.25 8.25 0 0 1 17.84 6.16M3.75 16.5v-4.5h4.5m12-4.5v4.5h-4.5" /></svg>
                    Làm mới
                </button>
                <button type="button" data-add-table @disabled($areas->isEmpty()) class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-emerald-900/10 transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5.25v13.5m6.75-6.75H5.25" /></svg>
                    Thêm bàn
                </button>
            </div>
        </section>

        <section class="grid grid-cols-1 gap-3 sm:grid-cols-3" aria-label="Thống kê trạng thái bàn">
            @foreach ($statusDefinitions as $definition)
                @php
                    $statStyles = [
                        'available' => ['icon' => 'bg-emerald-100 text-emerald-900', 'value' => 'text-emerald-900'],
                        'occupied' => ['icon' => 'bg-slate-200 text-slate-900', 'value' => 'text-slate-900'],
                        'cleaning' => ['icon' => 'bg-amber-100 text-amber-900', 'value' => 'text-amber-900'],
                    ];
                    $statStyle = $statStyles[$definition['key']];
                @endphp
                <article class="rounded-2xl border border-slate-300 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-medium text-slate-500 sm:text-sm">{{ $definition['label'] }}</p>
                            <p data-status-count="{{ $definition['key'] }}" class="mt-2 text-2xl font-semibold tracking-tight {{ $statStyle['value'] }}">{{ $statusCounts->get($definition['key'], 0) }}</p>
                        </div>
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl {{ $statStyle['icon'] }}">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $definition['icon'] }}" /></svg>
                        </span>
                    </div>
                    <p class="mt-2 text-xs text-slate-500"><span data-status-summary="{{ $definition['key'] }}">{{ $statusCounts->get($definition['key'], 0) }}</span> bàn trong chi nhánh</p>
                </article>
            @endforeach
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-300 bg-white shadow-sm">
            <div class="border-b border-slate-200 p-4 sm:p-5">
                <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                    <div class="flex min-w-0 items-center gap-1 overflow-x-auto pb-1" role="tablist" aria-label="Lọc theo khu vực">
                        <button type="button" data-area-filter="all" aria-selected="true" class="shrink-0 rounded-lg bg-slate-900 px-3.5 py-2 text-sm font-semibold text-white transition">Tất cả khu vực</button>
                        @foreach ($areas as $area)
                            <button type="button" data-area-filter="{{ $area->id }}" aria-selected="false" class="shrink-0 rounded-lg px-3.5 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">
                                {{ $area->name }}
                            </button>
                        @endforeach
                        @if ($allTables->contains(fn ($table) => $table->area_id === null))
                            <button type="button" data-area-filter="unassigned" aria-selected="false" class="shrink-0 rounded-lg px-3.5 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">Khu vực chung</button>
                        @endif
                    </div>

                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <label class="relative block min-w-0 sm:w-64">
                            <span class="sr-only">Tìm bàn theo mã</span>
                            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.75" cy="10.75" r="6.75" /><path stroke-linecap="round" d="m16 16 4.25 4.25" /></svg>
                            <input type="search" data-table-search placeholder="Tìm mã bàn..." class="w-full rounded-xl border border-slate-300 bg-white py-2.5 pl-9 pr-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-500 focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10">
                        </label>
                        <select data-status-filter aria-label="Lọc theo trạng thái" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-medium text-slate-800 outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10">
                            <option value="all">Mọi trạng thái</option>
                            @foreach ($filterStatusLabels as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid gap-0 2xl:grid-cols-[minmax(0,1fr)_320px]">
                <div class="min-w-0 p-4 sm:p-5">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Danh sách bàn</h2>
                            <p class="mt-0.5 text-xs text-slate-500"><span data-visible-table-count>{{ $allTables->count() }}</span> / {{ $allTables->count() }} bàn hiển thị</p>
                        </div>
                        <div class="hidden items-center gap-3 text-[11px] text-slate-500 sm:flex">
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Trống</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-slate-500"></span>Đang dùng</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-500"></span>Cần dọn</span>
                        </div>
                    </div>

                    @forelse ($tables as $areaName => $areaTables)
                        @php
                            $sectionAreaId = $areaTables->first()?->area_id;
                        @endphp
                        <section data-area-section="{{ $sectionAreaId ?? 'unassigned' }}" class="mb-7 last:mb-0">
                            <div class="mb-3 flex items-center justify-between">
                                <h3 class="text-sm font-semibold text-slate-800">{{ $areaName }}</h3>
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-500">{{ $areaTables->count() }} bàn</span>
                            </div>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                                @foreach ($areaTables as $table)
                                    @include('tables.admin.partials.table-card', [
                                        'table' => $table,
                                        'selected' => $selectedTable?->id === $table->id,
                                        'openSession' => $openSessionsByTableId->get($table->id),
                                        'sessionDetail' => $tableSessionDetails->get($table->id),
                                    ])
                                @endforeach
                            </div>
                        </section>
                    @empty
                        <div class="rounded-2xl border border-dashed border-slate-200 px-5 py-12 text-center">
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 10.5V6.75A2.25 2.25 0 0 1 6.75 4.5h10.5a2.25 2.25 0 0 1 2.25 2.25v3.75M3.75 19.5v-6A2.25 2.25 0 0 1 6 11.25h12a2.25 2.25 0 0 1 2.25 2.25v6M3.75 15h16.5" /></svg>
                            </div>
                            <h3 class="mt-4 text-sm font-semibold text-slate-900">Chưa có bàn trong sơ đồ</h3>
                            <p class="mt-1 text-sm text-slate-500">Thêm khu vực và bàn để bắt đầu quản lý phục vụ.</p>
                            @if ($areas->isNotEmpty())
                                <button type="button" data-add-table class="mt-4 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800">Thêm bàn đầu tiên</button>
                            @else
                                <p class="mt-4 text-xs text-amber-700">Chi nhánh hiện tại chưa có khu vực bàn hoạt động.</p>
                            @endif
                        </div>
                    @endforelse

                    <div data-no-results class="hidden rounded-2xl border border-dashed border-slate-200 px-5 py-10 text-center">
                        <p class="text-sm font-semibold text-slate-700">Không tìm thấy bàn phù hợp</p>
                        <p class="mt-1 text-xs text-slate-500">Thử đổi khu vực, trạng thái hoặc từ khóa tìm kiếm.</p>
                    </div>
                </div>

                <aside class="border-t border-slate-200 bg-slate-100 p-4 sm:p-5 2xl:border-l 2xl:border-t-0" aria-label="Chi tiết bàn đang chọn">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Chi tiết bàn</h2>
                            <p class="mt-0.5 text-xs text-slate-500">Chọn một bàn để xem thông tin.</p>
                        </div>
                        <span class="rounded-lg bg-white p-2 text-slate-400 ring-1 ring-slate-200">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path stroke-linecap="round" stroke-linejoin="round" d="M12 11v5m0-8h.01" /></svg>
                        </span>
                    </div>

                    <div data-table-detail @class(['hidden' => !$selectedTable])>
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-medium text-slate-500">Mã bàn</p>
                                    <h3 data-detail-code class="mt-1 text-2xl font-semibold tracking-tight text-slate-950">{{ $selectedTable?->code ?? '—' }}</h3>
                                </div>
                                <span data-detail-status class="inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-semibold">
                                    <span data-detail-status-label>{{ $statusLabels[$selectedTableStatus] ?? 'Chưa chọn' }}</span>
                                </span>
                            </div>
                            @php $selectedDetail = $tableSessionDetails->get($selectedTable?->id ?? 0); @endphp
                            <div data-detail-session class="{{ $selectedDetail ? '' : 'hidden ' }}mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3">
                                <p class="text-sm font-semibold text-emerald-950">Phiên #<span data-detail-session-id>{{ $openSessionsByTableId->get($selectedTable?->id ?? 0)?->id }}</span></p>
                                <p class="mt-0.5 text-xs text-emerald-900">Mở lúc <span data-detail-opened-at>{{ $selectedDetail['opened_at'] ?? '—' }}</span></p>
                            </div>

                            {{-- Món đã gọi + tiền của phiên đang mở --}}
                            <div data-detail-order class="{{ $selectedDetail ? '' : 'hidden ' }}mt-4 border-t border-slate-200 pt-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-800">Món đã gọi</p>
                                <ul data-detail-items class="mt-2 space-y-1.5 text-sm"></ul>
                                <p data-detail-items-empty class="mt-2 text-xs text-slate-500">Chưa gọi món nào.</p>
                                <dl class="mt-3 space-y-1 rounded-lg bg-slate-50 px-3 py-2.5 text-sm">
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Tổng tiền</dt><dd data-detail-total class="font-semibold text-slate-900">0đ</dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Đã thanh toán</dt><dd data-detail-paid class="font-medium text-emerald-700">0đ</dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Còn phải thu</dt><dd data-detail-remaining class="font-semibold text-red-600">0đ</dd></div>
                                </dl>
                            </div>

                            <div class="mt-4 divide-y divide-slate-200 border-t border-slate-200">
                                <div data-detail-row-merge class="{{ $selectedDetail ? '' : 'hidden ' }}flex items-center justify-between gap-3 py-3 text-sm">
                                    <span class="text-slate-500">Ghép bàn</span>
                                    <span data-detail-merge class="text-right font-medium text-slate-800">Không ghép</span>
                                </div>
                                <div data-detail-row-customer class="{{ $selectedDetail ? '' : 'hidden ' }}flex items-start justify-between gap-3 py-3 text-sm">
                                    <span class="shrink-0 text-slate-500">Khách hàng</span>
                                    <span data-detail-customer class="text-right font-medium text-slate-800">—</span>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-3 text-sm">
                                    <span class="text-slate-500">Khu vực</span>
                                    <span data-detail-area class="text-right font-medium text-slate-800">{{ $selectedTable?->area?->name ?? '—' }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-3 text-sm">
                                    <span class="text-slate-500">Số chỗ ngồi</span>
                                    <span data-detail-seats class="font-medium text-slate-800">{{ $selectedTable?->seats ?? '—' }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-3 text-sm">
                                    <span class="text-slate-500">Trạng thái</span>
                                    <span data-detail-status-text class="font-medium text-slate-800">{{ $statusLabels[$selectedTableStatus] ?? '—' }}</span>
                                </div>
                                <div data-detail-row-employee class="{{ $selectedDetail ? '' : 'hidden ' }}flex items-center justify-between gap-3 py-3 text-sm">
                                    <span class="text-slate-500">Nhân viên phục vụ</span>
                                    <span data-detail-employee class="text-right font-medium text-slate-800">{{ $selectedDetail['employee'] ?? '—' }}</span>
                                </div>
                            </div>
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                <button type="button" data-edit-table class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Chỉnh sửa</button>
                            </div>
                        </div>
                    </div>

                    <div data-detail-empty @class(['hidden' => (bool) $selectedTable]) class="rounded-2xl border border-dashed border-slate-200 bg-white px-4 py-10 text-center">
                        <p class="text-sm font-medium text-slate-600">Chưa chọn bàn</p>
                        <p class="mt-1 text-xs text-slate-400">Thông tin sẽ hiển thị tại đây.</p>
                    </div>
                </aside>
            </div>
        </section>
    </div>

    @include('tables.admin.partials.table-form-modal')

    @push('scripts')
        <script>
            (() => {
                const manager = document.querySelector('[data-table-manager]');
                if (!manager) return;

                const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
                const cards = [...manager.querySelectorAll('[data-table-card]')];
                const areaFilters = [...manager.querySelectorAll('[data-area-filter]')];
                const searchInput = manager.querySelector('[data-table-search]');
                const statusFilter = manager.querySelector('[data-status-filter]');
                const detail = manager.querySelector('[data-table-detail]');
                const detailEmpty = manager.querySelector('[data-detail-empty]');
                const formModal = document.querySelector('[data-modal="table-form"]');
                const tableForm = formModal.querySelector('[data-table-form]');
                const statusLabels = {
                    available: 'Trống',
                    occupied: 'Đang dùng',
                    reserved: 'Đã đặt',
                    cleaning: 'Cần dọn',
                };
                const statusClasses = {
                    available: ['border-emerald-300', 'bg-emerald-100', 'text-emerald-900'],
                    occupied: ['border-slate-300', 'bg-slate-200', 'text-slate-900'],
                    reserved: ['border-sky-300', 'bg-sky-100', 'text-sky-900'],
                    cleaning: ['border-amber-300', 'bg-amber-100', 'text-amber-900'],
                };
                const dotClasses = {
                    available: 'bg-emerald-500',
                    occupied: 'bg-slate-500',
                    reserved: 'bg-sky-500',
                    cleaning: 'bg-amber-500',
                };
                let selectedCard = cards[0] || null;
                let activeArea = 'all';
                let isSaving = false;

                const showModal = (modal) => {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    document.body.classList.add('overflow-hidden');
                    modal.querySelector('input:not([type="hidden"]), select, button')?.focus();
                };

                const hideModal = (modal) => {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    document.body.classList.remove('overflow-hidden');
                };

                const setError = (element, message = '') => {
                    element.textContent = message;
                    element.classList.toggle('hidden', !message);
                };

                const statusBadgeClasses = (status) => statusClasses[status] || statusClasses.occupied;

                const updateCardStatus = (card, status, openSession = null) => {
                    card.dataset.status = status;
                    const badge = card.querySelector('[data-card-status]');
                    const dot = card.querySelector('[data-card-status-dot]');
                    const label = card.querySelector('[data-card-status-label]');
                    card.dataset.sessionId = openSession?.id || '';
                    card.dataset.sessionGuestCount = openSession?.guest_count || '';
                    card.dataset.sessionEmployee = openSession?.employee_name || '';
                    const sessionLine = card.querySelector('[data-card-session]');
                    sessionLine.classList.toggle('hidden', !openSession);
                    card.querySelector('[data-card-session-id]').textContent = openSession?.id || '';
                    card.querySelector('[data-card-session-guest-count]').textContent = openSession?.guest_count || '';
                    badge.classList.remove(...Object.values(statusClasses).flat());
                    badge.classList.add(...statusBadgeClasses(status));
                    dot.className = `h-1.5 w-1.5 rounded-full ${dotClasses[status] || 'bg-slate-500'}`;
                    label.textContent = statusLabels[status] || 'Không rõ';
                };

                const updateCounts = () => {
                    const counts = { available: 0, occupied: 0, cleaning: 0 };
                    cards.forEach((card) => {
                        if (Object.hasOwn(counts, card.dataset.status)) counts[card.dataset.status]++;
                    });
                    Object.entries(counts).forEach(([status, count]) => {
                        const countEl = manager.querySelector(`[data-status-count="${status}"]`);
                        const summaryEl = manager.querySelector(`[data-status-summary="${status}"]`);
                        if (countEl) countEl.textContent = count;
                        if (summaryEl) summaryEl.textContent = count;
                    });
                };

                const updateDetail = (card) => {
                    selectedCard = card;
                    cards.forEach((item) => {
                        const selected = item === card;
                        item.querySelector('[data-card-select]').setAttribute('aria-pressed', String(selected));
                        item.classList.toggle('border-emerald-600', selected);
                        item.classList.toggle('bg-emerald-50', selected);
                        item.classList.toggle('ring-2', selected);
                        item.classList.toggle('ring-emerald-200', selected);
                        if (!selected) {
                            item.classList.remove('border-emerald-600', 'bg-emerald-50', 'ring-2', 'ring-emerald-200');
                            item.classList.add('border-slate-300', 'bg-white');
                        } else {
                            item.classList.remove('border-slate-300', 'bg-white');
                        }
                    });

                    if (!card) {
                        detail.classList.add('hidden');
                        detailEmpty.classList.remove('hidden');
                        return;
                    }

                    detail.classList.remove('hidden');
                    detailEmpty.classList.add('hidden');
                    detail.querySelector('[data-detail-code]').textContent = card.dataset.code;
                    detail.querySelector('[data-detail-area]').textContent = card.dataset.areaName;
                    detail.querySelector('[data-detail-seats]').textContent = card.dataset.seats;
                    detail.querySelector('[data-detail-status-label]').textContent = statusLabels[card.dataset.status] || 'Không rõ';
                    detail.querySelector('[data-detail-status-text]').textContent = statusLabels[card.dataset.status] || 'Không rõ';
                    const badge = detail.querySelector('[data-detail-status]');
                    badge.className = `inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-semibold ${statusBadgeClasses(card.dataset.status).join(' ')}`;
                    // Phiên đang mở: món, tiền, ghép bàn, khách, nhân viên. Phiên vừa đóng (sau "Làm mới") thì ẩn phần này.
                    const hasOpenSession = Boolean(card.dataset.sessionId);
                    const info = hasOpenSession ? JSON.parse(card.dataset.sessionDetail || 'null') : null;
                    const money = (value) => `${Number(value || 0).toLocaleString('vi-VN')}đ`;
                    ['[data-detail-session]', '[data-detail-order]', '[data-detail-row-merge]', '[data-detail-row-customer]', '[data-detail-row-employee]']
                        .forEach((selector) => detail.querySelector(selector).classList.toggle('hidden', !hasOpenSession));
                    detail.querySelector('[data-detail-session-id]').textContent = card.dataset.sessionId;
                    detail.querySelector('[data-detail-opened-at]').textContent = info?.opened_at || '—';
                    detail.querySelector('[data-detail-employee]').textContent = info?.employee || card.dataset.sessionEmployee || '—';

                    const items = info?.items || [];
                    detail.querySelector('[data-detail-items]').replaceChildren(...items.map((entry) => {
                        const row = document.createElement('li');
                        row.className = 'flex items-start justify-between gap-3';
                        const name = document.createElement('span');
                        name.className = 'min-w-0 text-slate-700';
                        name.textContent = `${entry.quantity}x ${entry.name}`;
                        if (entry.is_pending) {
                            const tag = document.createElement('span');
                            tag.className = 'ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800';
                            tag.textContent = 'chưa gửi bếp';
                            name.append(tag);
                        }
                        const price = document.createElement('span');
                        price.className = 'shrink-0 font-medium text-slate-900';
                        price.textContent = money(entry.line_total);
                        row.append(name, price);
                        return row;
                    }));
                    detail.querySelector('[data-detail-items-empty]').classList.toggle('hidden', items.length > 0);
                    detail.querySelector('[data-detail-total]').textContent = money(info?.total);
                    detail.querySelector('[data-detail-paid]').textContent = money(info?.paid);
                    detail.querySelector('[data-detail-remaining]').textContent = money(info?.remaining);

                    const merged = info?.merged_codes || [];
                    detail.querySelector('[data-detail-merge]').textContent = merged.length > 1
                        ? `${merged.join(' + ')} (${info.merged_seats} chỗ)`
                        : 'Không ghép';

                    const guests = card.dataset.sessionGuestCount || info?.guest_count;
                    const customer = [info?.customer_name, info?.customer_phone].filter(Boolean).join(' · ');
                    detail.querySelector('[data-detail-customer]').textContent =
                        [guests ? `${guests} khách` : null, customer || null, info?.note ? `Ghi chú: ${info.note}` : null].filter(Boolean).join(' — ') || '—';
                };

                const applyFilters = () => {
                    const query = searchInput.value.trim().toLocaleLowerCase('vi');
                    const status = statusFilter.value;
                    let visible = 0;

                    cards.forEach((card) => {
                        const matchesArea = activeArea === 'all' || card.dataset.areaId === activeArea || (activeArea === 'unassigned' && !card.dataset.areaId);
                        const matchesQuery = card.dataset.code.toLocaleLowerCase('vi').includes(query);
                        const matchesStatus = status === 'all' || card.dataset.status === status;
                        const isVisible = matchesArea && matchesQuery && matchesStatus;
                        card.classList.toggle('hidden', !isVisible);
                        if (isVisible) visible++;
                    });

                    manager.querySelector('[data-visible-table-count]').textContent = visible;
                    manager.querySelector('[data-no-results]').classList.toggle('hidden', cards.length === 0 || visible > 0);
                    manager.querySelectorAll('[data-area-section]').forEach((section) => {
                        const hasVisibleCards = [...section.querySelectorAll('[data-table-card]')].some((card) => !card.classList.contains('hidden'));
                        section.classList.toggle('hidden', !hasVisibleCards);
                    });
                };

                const openFormForTable = (card = null) => {
                    tableForm.reset();
                    setError(formModal.querySelector('[data-form-error]'));
                    tableForm.elements.namedItem('id').value = card?.dataset.tableId || '';
                    tableForm.elements.namedItem('branch_id').value = @js($currentBranchId);
                    tableForm.elements.namedItem('code').value = card?.dataset.code || '';
                    tableForm.elements.namedItem('area_id').value = card?.dataset.areaId || areaFilters.find((button) => button.dataset.areaFilter !== 'all')?.dataset.areaFilter || '';
                    tableForm.elements.namedItem('seats').value = card?.dataset.seats || 4;
                    tableForm.elements.namedItem('status').value = card?.dataset.status || 'available';
                    formModal.querySelector('[data-form-title]').textContent = card ? `Chỉnh sửa bàn ${card.dataset.code}` : 'Thêm bàn mới';
                    formModal.querySelector('[data-active-session-warning]').classList.toggle('hidden', !card?.dataset.sessionId);
                    const deleteButton = formModal.querySelector('[data-delete-table]');
                    deleteButton.classList.toggle('hidden', !card);
                    deleteButton.disabled = ['occupied', 'reserved'].includes(card?.dataset.status);
                    formModal.querySelector('[data-save-label]').textContent = 'Lưu bàn';
                    showModal(formModal);
                };

                const readJson = async (response) => {
                    const responseText = await response.text();
                    let payload;
                    try {
                        payload = responseText ? JSON.parse(responseText) : {};
                    } catch {
                        throw new Error(`Máy chủ trả về phản hồi không hợp lệ (HTTP ${response.status}).`);
                    }

                    if (!response.ok) {
                        const validationMessage = payload.errors ? Object.values(payload.errors).flat().join(' ') : '';
                        throw new Error(validationMessage || payload.message || `Yêu cầu không thành công (HTTP ${response.status}).`);
                    }
                    return payload;
                };

                areaFilters.forEach((button) => button.addEventListener('click', () => {
                    activeArea = button.dataset.areaFilter;
                    areaFilters.forEach((item) => {
                        const active = item === button;
                        item.setAttribute('aria-selected', String(active));
                        item.className = `shrink-0 rounded-lg px-3.5 py-2 text-sm transition ${
                            active
                                ? 'bg-slate-900 font-semibold text-white'
                                : 'font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                        }`;
                    });
                    applyFilters();
                }));

                searchInput.addEventListener('input', applyFilters);
                statusFilter.addEventListener('change', applyFilters);
                cards.forEach((card) => {
                    card.querySelector('[data-card-select]').addEventListener('click', () => updateDetail(card));
                });

                manager.querySelectorAll('[data-add-table]').forEach((button) => button.addEventListener('click', () => openFormForTable()));
                manager.querySelector('[data-edit-table]')?.addEventListener('click', () => {
                    if (selectedCard) openFormForTable(selectedCard);
                });

                manager.querySelector('[data-refresh-tables]').addEventListener('click', async (event) => {
                    const button = event.currentTarget;
                    button.disabled = true;
                    button.querySelector('[data-refresh-icon]').classList.add('animate-spin');
                    try {
                        const response = await fetch(@json(route('api.tables.status')), { headers: { Accept: 'application/json' } });
                        const result = await readJson(response);
                        result.data.forEach((table) => {
                            const card = cards.find((item) => item.dataset.tableId === String(table.id));
                            if (card) {
                                updateCardStatus(
                                    card,
                                    typeof table.status === 'object' ? table.status.value : table.status,
                                    table.open_session,
                                );
                            }
                        });
                        updateCounts();
                        if (selectedCard) updateDetail(selectedCard);
                        applyFilters();
                    } catch (error) {
                        window.toast?.error(error.message, 'Không thể làm mới');
                    } finally {
                        button.disabled = false;
                        button.querySelector('[data-refresh-icon]').classList.remove('animate-spin');
                    }
                });

                tableForm.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    if (isSaving) return;
                    isSaving = true;
                    const saveButton = formModal.querySelector('[data-save-table]');
                    saveButton.disabled = true;
                    formModal.querySelector('[data-save-label]').textContent = 'Đang lưu...';
                    setError(formModal.querySelector('[data-form-error]'));
                    const formData = new FormData(tableForm);
                    const id = formData.get('id');
                    const payload = {
                        branch_id: Number(formData.get('branch_id')),
                        area_id: Number(formData.get('area_id')),
                        code: formData.get('code').trim(),
                        seats: Number(formData.get('seats')),
                        status: formData.get('status'),
                    };
                    try {
                        const response = await fetch(id ? `/api/tables/${id}` : @json(route('api.tables.store')), {
                            method: id ? 'PUT' : 'POST',
                            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                            body: JSON.stringify(payload),
                        });
                        await readJson(response);
                        window.location.reload();
                    } catch (error) {
                        setError(formModal.querySelector('[data-form-error]'), error.message);
                    } finally {
                        isSaving = false;
                        saveButton.disabled = false;
                        formModal.querySelector('[data-save-label]').textContent = 'Lưu bàn';
                    }
                });

                formModal.querySelector('[data-delete-table]').addEventListener('click', async () => {
                    if (!selectedCard || ['occupied', 'reserved'].includes(selectedCard.dataset.status)) return;
                    if (!window.confirm(`Bạn có chắc muốn xóa bàn ${selectedCard.dataset.code}?`)) return;
                    try {
                        const response = await fetch(`/api/tables/${selectedCard.dataset.tableId}`, {
                            method: 'DELETE',
                            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                        });
                        await readJson(response);
                        window.location.reload();
                    } catch (error) {
                        setError(formModal.querySelector('[data-form-error]'), error.message);
                    }
                });

                document.querySelectorAll('[data-modal-close]').forEach((button) => button.addEventListener('click', () => {
                    hideModal(button.closest('[data-modal]'));
                }));
                formModal.addEventListener('click', (event) => {
                    if (event.target === formModal) hideModal(formModal);
                });
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape') hideModal(formModal);
                });

                updateDetail(selectedCard);
                updateCounts();
                applyFilters();
            })();
        </script>
    @endpush
@endsection
