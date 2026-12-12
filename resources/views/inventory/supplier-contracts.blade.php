@extends('layouts.auth')

@section('title', 'Hợp đồng Nhà cung cấp - MESA Operations')
@section('heading', 'Hợp đồng Nhà cung cấp')

@section('content')
    <div class="space-y-6" id="contracts-app">
        <!-- HEADER & TOOLBAR -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-5 rounded-xl border border-slate-200">
            <div>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight">Hợp đồng Ký kết Nhà cung cấp</h1>
                <p class="text-xs text-slate-500 mt-1">Cam kết bình ổn giá, tiêu chuẩn chất lượng (ATVSTP/COA), sản lượng đặt mua và điều khoản phạt vi phạm</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('inventory.suppliers') }}" class="inline-flex items-center gap-2 px-3.5 py-2 border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold rounded-lg transition-colors">
                    <span>Danh bạ NCC</span>
                </a>
                <button
                    type="button"
                    onclick="openContractModal()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-2xs"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    <span>Tạo hợp đồng mới</span>
                </button>
            </div>
        </div>

        <!-- EXPIRING CONTRACT ALERTS -->
        <div id="expiring-contracts-banner" class="hidden rounded-xl border border-amber-200 bg-amber-50/80 p-4 text-xs text-amber-900">
            <div class="flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                </div>
                <div class="flex-1 space-y-1">
                    <div class="flex items-center justify-between">
                        <h4 class="font-bold text-amber-950 text-sm">Cảnh báo Hợp đồng sắp hết hạn / đã quá hạn</h4>
                        <span id="expiring-contracts-count" class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-200 text-amber-900">0</span>
                    </div>
                    <div id="expiring-contracts-list" class="space-y-1 max-h-32 overflow-y-auto pr-1"></div>
                </div>
            </div>
        </div>

        <!-- FILTERS -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 bg-white p-4 rounded-xl border border-slate-200">
            <div class="md:col-span-2 relative">
                <input
                    type="text"
                    id="filter-search"
                    placeholder="Tìm theo số hợp đồng, tiêu đề hoặc tên nhà cung cấp..."
                    class="w-full pl-9 pr-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                    onkeyup="if(event.key === 'Enter') applyFilters()"
                >
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                </svg>
            </div>
            <select id="filter-status" onchange="applyFilters()" class="px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-emerald-600">
                <option value="">-- Tất cả trạng thái --</option>
                <option value="draft">Bản nháp</option>
                <option value="active">Đang hiệu lực</option>
                <option value="suspended">Tạm ngưng</option>
                <option value="expired">Hết hạn</option>
                <option value="terminated">Đã thanh lý / Hủy</option>
            </select>
            <div class="flex items-center gap-2">
                <select id="filter-policy" onchange="applyFilters()" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-emerald-600">
                    <option value="">-- Chính sách giá --</option>
                    <option value="fixed">Giá cố định</option>
                    <option value="tolerance">Biên độ dao động (%)</option>
                    <option value="ceiling">Giá trần tối đa</option>
                </select>
                <button type="button" onclick="resetFilters()" class="px-3 py-2 text-xs text-slate-600 hover:text-slate-900 border border-slate-300 rounded-lg hover:bg-slate-50 shrink-0">Làm mới</button>
            </div>
        </div>

        <!-- TABLE -->
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-2xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider font-semibold">
                            <th class="py-3 px-4">Số HĐ / Tiêu đề</th>
                            <th class="py-3 px-4">Nhà cung cấp</th>
                            <th class="py-3 px-4">Phạm vi</th>
                            <th class="py-3 px-4">Thời hạn</th>
                            <th class="py-3 px-4">Chính sách giá</th>
                            <th class="py-3 px-4 text-center">Số NVL / PO</th>
                            <th class="py-3 px-4 text-center">Trạng thái</th>
                            <th class="py-3 px-4 text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody id="contracts-tbody" class="divide-y divide-slate-100 text-slate-700">
                        <tr>
                            <td colspan="8" class="py-12 text-center text-slate-400">Đang tải danh sách hợp đồng...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between px-4 py-3 bg-slate-50 border-t border-slate-200 text-xs text-slate-600">
                <div id="pagination-info">Hiển thị 0 / 0 hợp đồng</div>
                <div class="flex items-center gap-2">
                    <button id="btn-prev" onclick="changePage(-1)" disabled class="px-3 py-1.5 border border-slate-300 rounded-md bg-white disabled:opacity-40 hover:bg-slate-100">Trước</button>
                    <span id="page-display" class="px-2 font-semibold text-slate-800">1</span>
                    <button id="btn-next" onclick="changePage(1)" disabled class="px-3 py-1.5 border border-slate-300 rounded-md bg-white disabled:opacity-40 hover:bg-slate-100">Sau</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: CREATE / EDIT CONTRACT -->
    <div id="contract-modal" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-[1px] overflow-y-auto p-4">
        <div class="mx-auto max-w-5xl bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden my-6">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-slate-50">
                <div>
                    <h3 id="contract-modal-title" class="text-base font-bold text-slate-900">Tạo hợp đồng nhà cung cấp</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Thiết lập điều khoản bình ổn giá, chất lượng và số lượng cam kết</p>
                </div>
                <button type="button" onclick="closeContractModal()" class="text-slate-400 hover:text-slate-700 p-1">✕</button>
            </div>
            <form id="contract-form" onsubmit="submitContract(event)" class="p-6 space-y-6">
                <input type="hidden" id="contract-id">
                <div id="contract-form-error" class="hidden rounded-lg border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs text-rose-700"></div>

                <!-- THÔNG TIN CHUNG -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Số hợp đồng <span class="font-normal text-slate-400">(để trống tự sinh)</span></label>
                        <input type="text" id="f-contract-no" placeholder="VD: HD-2026-0001" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nhà cung cấp <span class="text-rose-500">*</span></label>
                        <select id="f-supplier-id" required class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                            <option value="">-- Chọn nhà cung cấp --</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Phạm vi áp dụng</label>
                        <select id="f-branch-id" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                            <option value="">Toàn chuỗi chi nhánh</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tiêu đề hợp đồng <span class="text-rose-500">*</span></label>
                        <input type="text" id="f-title" required placeholder="VD: Hợp đồng cung ứng thịt bò tươi bình ổn giá năm 2026" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Ngày ký kết</label>
                        <input type="date" id="f-signed-date" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Ngày bắt đầu <span class="text-rose-500">*</span></label>
                        <input type="date" id="f-start-date" required class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Ngày kết thúc <span class="text-rose-500">*</span></label>
                        <input type="date" id="f-end-date" required class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Chính sách bình ổn giá <span class="text-rose-500">*</span></label>
                        <select id="f-price-policy" required class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                            <option value="fixed">Giá cố định (Khóa giá)</option>
                            <option value="tolerance">Biên độ dao động (%)</option>
                            <option value="ceiling">Giá trần tối đa</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Biên độ giá mặc định (%)</label>
                        <input type="number" step="0.01" min="0" max="100" id="f-tolerance-pct" value="0" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Thời gian giao hàng (ngày)</label>
                        <input type="number" min="0" id="f-lead-time" value="1" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Cảnh báo trước khi hết hạn (ngày)</label>
                        <input type="number" min="1" id="f-notice-days" value="30" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Điều khoản thanh toán</label>
                        <input type="text" id="f-payment-terms" placeholder="VD: Công nợ 30 ngày, chuyển khoản" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Lịch giao hàng cam kết</label>
                        <input type="text" id="f-delivery-schedule" placeholder="VD: T2-T4-T6 trước 6h00 sáng" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">File bản ký (PDF/Ảnh/DOC)</label>
                        <input type="file" id="f-file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="w-full text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200">
                    </div>
                </div>

                <!-- ĐIỀU KHOẢN CAM KẾT -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2 border-t border-slate-100">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Cam kết chất lượng & ATVSTP</label>
                        <textarea id="f-quality-terms" rows="2" placeholder="VD: Đảm bảo ATVSTP, COA từng lô, nhiệt độ bảo quản <= 4°C, đổi trả trong 4 giờ nếu lỗi..." class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Cam kết số lượng & dự phòng</label>
                        <textarea id="f-quantity-terms" rows="2" placeholder="VD: Đảm bảo cung ứng tối thiểu 100% đơn đặt trước 17h, báo trước 48h nếu thiếu nguồn..." class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Điều khoản phạt vi phạm SLA</label>
                        <textarea id="f-penalty-terms" rows="2" placeholder="VD: Phạt 5% giá trị lô hàng nếu giao trễ > 2h hoặc sai lệch giá vượt biên độ..." class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300"></textarea>
                    </div>
                </div>

                <!-- DANH MỤC NGUYÊN VẬT LIỆU CAM KẾT -->
                <div class="pt-2 border-t border-slate-200 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h4 class="text-sm font-bold text-slate-900">Danh mục Nguyên vật liệu cam kết</h4>
                            <p class="text-[11px] text-slate-500">Khai báo đơn giá bình ổn, biên độ %, Min/Max mỗi đơn, sản lượng cam kết và tiêu chuẩn chất lượng riêng</p>
                        </div>
                        <button type="button" onclick="addItemRow()" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200">+ Thêm dòng NVL</button>
                    </div>
                    <div class="overflow-x-auto border border-slate-200 rounded-xl">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                                <tr>
                                    <th class="py-2 px-2 min-w-[180px]">Nguyên vật liệu *</th>
                                    <th class="py-2 px-2 w-28">Giá cam kết *</th>
                                    <th class="py-2 px-2 w-20">Biên độ %</th>
                                    <th class="py-2 px-2 w-24">Min / đơn</th>
                                    <th class="py-2 px-2 w-24">Max / đơn</th>
                                    <th class="py-2 px-2 w-28">Cam kết kỳ</th>
                                    <th class="py-2 px-2 min-w-[180px]">Tiêu chuẩn chất lượng / Xuất xứ</th>
                                    <th class="py-2 px-2 w-10"></th>
                                </tr>
                            </thead>
                            <tbody id="contract-items-body" class="divide-y divide-slate-100"></tbody>
                        </table>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-200">
                    <button type="button" onclick="closeContractModal()" class="px-4 py-2 text-xs font-semibold text-slate-600 border border-slate-300 rounded-lg hover:bg-slate-50">Hủy</button>
                    <button type="submit" id="btn-save-contract" class="px-5 py-2 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg">Lưu hợp đồng</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: DETAIL & COMPLIANCE -->
    <div id="detail-modal" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-[1px] overflow-y-auto p-4">
        <div class="mx-auto max-w-5xl bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden my-6">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-slate-50">
                <div>
                    <h3 id="detail-title" class="text-base font-bold text-slate-900">Chi tiết hợp đồng</h3>
                    <p id="detail-subtitle" class="text-xs text-slate-500 mt-0.5"></p>
                </div>
                <button type="button" onclick="closeDetailModal()" class="text-slate-400 hover:text-slate-700 p-1">✕</button>
            </div>
            <div id="detail-content" class="p-6 space-y-5 text-xs"></div>
        </div>
    </div>

    @php
        $ingredientOptions = $ingredients->map(fn ($i) => [
            'id' => $i->id,
            'name' => $i->name,
            'sku' => $i->sku,
            'base_uom' => $i->base_uom,
        ])->values();
    @endphp
    <script>
        const INGREDIENTS = @json($ingredientOptions);
        const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        let currentPage = 1;
        let lastPage = 1;

        function fmtMoney(v) {
            if (v === null || v === undefined || v === '') return '-';
            return new Intl.NumberFormat('vi-VN').format(Math.round(Number(v))) + ' đ';
        }

        function esc(str) {
            return String(str ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
        }

        async function apiFetch(url, options = {}) {
            const headers = { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, ...(options.headers || {}) };
            const res = await fetch(url, { ...options, headers, credentials: 'same-origin' });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = json.message || Object.values(json.errors || {})[0]?.[0] || 'Có lỗi xảy ra.';
                throw new Error(msg);
            }
            return json;
        }

        async function loadExpiringBanner() {
            try {
                const json = await apiFetch('/api/v1/inventory/supplier-contracts/expiring?days=30');
                const items = json.data || [];
                const banner = document.getElementById('expiring-contracts-banner');
                const list = document.getElementById('expiring-contracts-list');
                const count = document.getElementById('expiring-contracts-count');
                if (!items.length) {
                    banner.classList.add('hidden');
                    return;
                }
                count.textContent = items.length + ' hợp đồng';
                list.innerHTML = items.map(c => {
                    const days = c.days_until_expiration;
                    const label = days < 0 ? `Quá hạn ${Math.abs(days)} ngày` : `Còn ${days} ngày`;
                    return `<div class="flex items-center justify-between bg-white/70 border border-amber-200 rounded-lg px-3 py-1.5">
                        <span><strong>${esc(c.contract_no)}</strong> — ${esc(c.supplier?.name)} (${esc(c.title)})</span>
                        <span class="font-semibold ${days < 0 ? 'text-rose-700' : 'text-amber-800'}">${label} · Hết hạn: ${esc(c.end_date)}</span>
                    </div>`;
                }).join('');
                banner.classList.remove('hidden');
            } catch (_) {}
        }

        async function loadContracts(page = 1) {
            currentPage = page;
            const params = new URLSearchParams({
                page: String(page),
                per_page: '15',
                search: document.getElementById('filter-search').value.trim(),
                status: document.getElementById('filter-status').value,
                price_lock_policy: document.getElementById('filter-policy').value,
            });
            const tbody = document.getElementById('contracts-tbody');
            try {
                const json = await apiFetch('/api/v1/inventory/supplier-contracts?' + params.toString());
                const rows = json.data || [];
                const meta = json.meta || {};
                lastPage = meta.last_page || 1;
                document.getElementById('pagination-info').textContent = `Hiển thị ${rows.length} / ${meta.total || 0} hợp đồng`;
                document.getElementById('page-display').textContent = String(currentPage);
                document.getElementById('btn-prev').disabled = currentPage <= 1;
                document.getElementById('btn-next').disabled = currentPage >= lastPage;

                if (!rows.length) {
                    tbody.innerHTML = '<tr><td colspan="8" class="py-12 text-center text-slate-400">Chưa có hợp đồng nhà cung cấp nào.</td></tr>';
                    return;
                }

                tbody.innerHTML = rows.map(c => {
                    const actions = [];
                    actions.push(`<button onclick="viewContract(${c.id})" class="px-2 py-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-50 rounded">Xem & Đối chiếu</button>`);
                    if (c.status !== 'terminated') {
                        actions.push(`<button onclick="editContract(${c.id})" class="px-2 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 rounded">Sửa</button>`);
                    }
                    if (c.status === 'draft' || c.status === 'suspended') {
                        actions.push(`<button onclick="changeStatus(${c.id}, 'activate')" class="px-2 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-50 rounded">Kích hoạt</button>`);
                    }
                    if (c.status === 'active') {
                        actions.push(`<button onclick="changeStatus(${c.id}, 'suspend')" class="px-2 py-1 text-[11px] font-semibold text-amber-700 hover:bg-amber-50 rounded">Tạm ngưng</button>`);
                    }
                    if (c.status !== 'terminated' && (c.purchase_orders_count || 0) === 0 && c.status === 'draft') {
                        actions.push(`<button onclick="deleteContract(${c.id})" class="px-2 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 rounded">Xóa</button>`);
                    }
                    return `<tr class="hover:bg-slate-50/70">
                        <td class="py-3 px-4">
                            <div class="font-bold text-slate-900">${esc(c.contract_no)}</div>
                            <div class="text-[11px] text-slate-500">${esc(c.title)}</div>
                        </td>
                        <td class="py-3 px-4 font-medium">${esc(c.supplier?.name || '-')}</td>
                        <td class="py-3 px-4 text-slate-600">${esc(c.branch?.name || 'Toàn chuỗi')}</td>
                        <td class="py-3 px-4">
                            <div>${esc(c.start_date)} → ${esc(c.end_date)}</div>
                            ${c.is_expiring_soon ? `<span class="text-[10px] font-semibold text-amber-700">Sắp hết hạn (${c.days_until_expiration} ngày)</span>` : ''}
                        </td>
                        <td class="py-3 px-4">${esc(c.price_lock_policy_label)}</td>
                        <td class="py-3 px-4 text-center">
                            <span class="px-2 py-0.5 rounded bg-slate-100 font-semibold">${c.items_count ?? 0} NVL</span>
                            <span class="ml-1 px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">${c.purchase_orders_count ?? 0} PO</span>
                        </td>
                        <td class="py-3 px-4 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full border text-[11px] font-semibold ${esc(c.status_badge_class)}">${esc(c.status_label)}</span>
                        </td>
                        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">${actions.join('')}</td>
                    </tr>`;
                }).join('');
            } catch (e) {
                tbody.innerHTML = `<tr><td colspan="8" class="py-8 text-center text-rose-600">${esc(e.message)}</td></tr>`;
            }
        }

        function applyFilters() { loadContracts(1); }
        function resetFilters() {
            document.getElementById('filter-search').value = '';
            document.getElementById('filter-status').value = '';
            document.getElementById('filter-policy').value = '';
            loadContracts(1);
        }
        function changePage(delta) {
            const next = currentPage + delta;
            if (next >= 1 && next <= lastPage) loadContracts(next);
        }

        function addItemRow(data = {}) {
            const tbody = document.getElementById('contract-items-body');
            const options = INGREDIENTS.map(i =>
                `<option value="${i.id}" ${Number(data.ingredient_id) === Number(i.id) ? 'selected' : ''}>${esc(i.name)} (${esc(i.base_uom)})</option>`
            ).join('');
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="p-2">
                    <select class="item-ingredient w-full px-2 py-1.5 text-xs rounded border border-slate-300" required>
                        <option value="">-- Chọn NVL --</option>${options}
                    </select>
                </td>
                <td class="p-2"><input type="number" step="0.01" min="0" class="item-price w-full px-2 py-1.5 text-xs rounded border border-slate-300" value="${esc(data.unit_price ?? '')}" placeholder="0" required></td>
                <td class="p-2"><input type="number" step="0.01" min="0" max="100" class="item-tolerance w-full px-2 py-1.5 text-xs rounded border border-slate-300" value="${esc(data.price_tolerance_pct ?? '0')}"></td>
                <td class="p-2"><input type="number" step="0.001" min="0" class="item-min-qty w-full px-2 py-1.5 text-xs rounded border border-slate-300" value="${esc(data.min_order_qty ?? '')}" placeholder="-"></td>
                <td class="p-2"><input type="number" step="0.001" min="0" class="item-max-qty w-full px-2 py-1.5 text-xs rounded border border-slate-300" value="${esc(data.max_order_qty ?? '')}" placeholder="-"></td>
                <td class="p-2"><input type="number" step="0.001" min="0" class="item-committed w-full px-2 py-1.5 text-xs rounded border border-slate-300" value="${esc(data.committed_qty ?? '')}" placeholder="-"></td>
                <td class="p-2"><input type="text" class="item-quality w-full px-2 py-1.5 text-xs rounded border border-slate-300" value="${esc(data.quality_standard ?? '')}" placeholder="VD: Tươi <=4°C, có COA"></td>
                <td class="p-2 text-center"><button type="button" onclick="this.closest('tr').remove()" class="text-rose-500 hover:text-rose-700 font-bold">✕</button></td>
            `;
            tbody.appendChild(tr);
        }

        function openContractModal(contract = null) {
            document.getElementById('contract-form').reset();
            document.getElementById('contract-form-error').classList.add('hidden');
            document.getElementById('contract-items-body').innerHTML = '';
            document.getElementById('contract-id').value = contract?.id || '';
            document.getElementById('contract-modal-title').textContent = contract ? `Cập nhật hợp đồng ${contract.contract_no}` : 'Tạo hợp đồng nhà cung cấp';

            if (contract) {
                document.getElementById('f-contract-no').value = contract.contract_no || '';
                document.getElementById('f-supplier-id').value = contract.supplier_id || '';
                document.getElementById('f-branch-id').value = contract.branch_id || '';
                document.getElementById('f-title').value = contract.title || '';
                document.getElementById('f-signed-date').value = contract.signed_date || '';
                document.getElementById('f-start-date').value = contract.start_date || '';
                document.getElementById('f-end-date').value = contract.end_date || '';
                document.getElementById('f-price-policy').value = contract.price_lock_policy || 'fixed';
                document.getElementById('f-tolerance-pct').value = contract.default_price_tolerance_pct ?? 0;
                document.getElementById('f-lead-time').value = contract.delivery_lead_time_days ?? 1;
                document.getElementById('f-notice-days').value = contract.renewal_notice_days ?? 30;
                document.getElementById('f-payment-terms').value = contract.payment_terms || '';
                document.getElementById('f-delivery-schedule').value = contract.delivery_schedule || '';
                document.getElementById('f-quality-terms').value = contract.quality_terms || '';
                document.getElementById('f-quantity-terms').value = contract.quantity_terms || '';
                document.getElementById('f-penalty-terms').value = contract.penalty_terms || '';
                (contract.items || []).forEach(it => addItemRow(it));
            } else {
                const today = new Date().toISOString().slice(0, 10);
                const nextYear = new Date(Date.now() + 365 * 86400000).toISOString().slice(0, 10);
                document.getElementById('f-start-date').value = today;
                document.getElementById('f-end-date').value = nextYear;
                addItemRow();
            }
            document.getElementById('contract-modal').classList.remove('hidden');
        }

        function closeContractModal() {
            document.getElementById('contract-modal').classList.add('hidden');
        }

        async function editContract(id) {
            const json = await apiFetch('/api/v1/inventory/supplier-contracts/' + id);
            openContractModal(json.data);
        }

        async function submitContract(e) {
            e.preventDefault();
            const errBox = document.getElementById('contract-form-error');
            errBox.classList.add('hidden');

            const items = Array.from(document.querySelectorAll('#contract-items-body tr')).map(tr => ({
                ingredient_id: tr.querySelector('.item-ingredient').value,
                unit_price: tr.querySelector('.item-price').value,
                price_tolerance_pct: tr.querySelector('.item-tolerance').value || 0,
                min_order_qty: tr.querySelector('.item-min-qty').value,
                max_order_qty: tr.querySelector('.item-max-qty').value,
                committed_qty: tr.querySelector('.item-committed').value,
                quality_standard: tr.querySelector('.item-quality').value,
            })).filter(i => i.ingredient_id !== '');

            const fd = new FormData();
            const id = document.getElementById('contract-id').value;
            const cNo = document.getElementById('f-contract-no').value.trim();
            if (cNo) fd.append('contract_no', cNo);
            fd.append('supplier_id', document.getElementById('f-supplier-id').value);
            fd.append('branch_id', document.getElementById('f-branch-id').value);
            fd.append('title', document.getElementById('f-title').value.trim());
            fd.append('signed_date', document.getElementById('f-signed-date').value);
            fd.append('start_date', document.getElementById('f-start-date').value);
            fd.append('end_date', document.getElementById('f-end-date').value);
            fd.append('price_lock_policy', document.getElementById('f-price-policy').value);
            fd.append('default_price_tolerance_pct', document.getElementById('f-tolerance-pct').value || '0');
            fd.append('delivery_lead_time_days', document.getElementById('f-lead-time').value || '1');
            fd.append('renewal_notice_days', document.getElementById('f-notice-days').value || '30');
            fd.append('payment_terms', document.getElementById('f-payment-terms').value);
            fd.append('delivery_schedule', document.getElementById('f-delivery-schedule').value);
            fd.append('quality_terms', document.getElementById('f-quality-terms').value);
            fd.append('quantity_terms', document.getElementById('f-quantity-terms').value);
            fd.append('penalty_terms', document.getElementById('f-penalty-terms').value);
            fd.append('items', JSON.stringify(items));

            const fileInput = document.getElementById('f-file');
            if (fileInput.files.length > 0) {
                fd.append('file', fileInput.files[0]);
            }

            try {
                const url = id ? `/api/v1/inventory/supplier-contracts/${id}` : '/api/v1/inventory/supplier-contracts';
                await apiFetch(url, { method: 'POST', body: fd });
                closeContractModal();
                loadContracts(currentPage);
                loadExpiringBanner();
            } catch (err) {
                errBox.textContent = err.message;
                errBox.classList.remove('hidden');
            }
        }

        async function viewContract(id) {
            const json = await apiFetch('/api/v1/inventory/supplier-contracts/' + id);
            const c = json.data;
            const comp = json.compliance || { total_pos: 0, total_po_amount: 0, price_violation_count: 0, items: [] };
            document.getElementById('detail-title').textContent = `${c.contract_no} — ${c.title}`;
            document.getElementById('detail-subtitle').textContent = `${c.supplier?.name || ''} | ${c.start_date} → ${c.end_date} | ${c.price_lock_policy_label}`;

            const compRows = (comp.items || []).map(it => `
                <tr class="border-t border-slate-100">
                    <td class="py-2 px-3 font-medium">${esc(it.ingredient_name)}</td>
                    <td class="py-2 px-3 text-right">${fmtMoney(it.agreed_price)}/${esc(it.unit)}</td>
                    <td class="py-2 px-3 text-right">${it.allowed_max_price !== null ? fmtMoney(it.allowed_max_price) : '-'}</td>
                    <td class="py-2 px-3 text-right">${it.avg_po_price !== null ? fmtMoney(it.avg_po_price) : '-'}</td>
                    <td class="py-2 px-3 text-right">${it.received_qty} / ${it.committed_qty ?? '-'} ${it.fulfillment_pct !== null ? `<span class="text-slate-400">(${it.fulfillment_pct}%)</span>` : ''}</td>
                    <td class="py-2 px-3 text-center">${it.price_violations > 0 ? `<span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 font-semibold">${it.price_violations} vượt giá</span>` : '<span class="text-emerald-600 font-semibold">Đạt</span>'}</td>
                </tr>
            `).join('');

            document.getElementById('detail-content').innerHTML = `
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-slate-500">Tổng PO liên kết</div>
                        <div class="text-lg font-bold text-slate-900 mt-0.5">${comp.total_pos} đơn</div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-slate-500">Tổng giá trị đặt theo HĐ</div>
                        <div class="text-lg font-bold text-indigo-700 mt-0.5">${fmtMoney(comp.total_po_amount)}</div>
                    </div>
                    <div class="p-3 rounded-xl ${comp.price_violation_count > 0 ? 'bg-rose-50 border-rose-200' : 'bg-emerald-50 border-emerald-200'} border">
                        <div class="text-slate-600">Cảnh báo vượt giá cam kết</div>
                        <div class="text-lg font-bold ${comp.price_violation_count > 0 ? 'text-rose-700' : 'text-emerald-700'} mt-0.5">${comp.price_violation_count} dòng</div>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="p-3 rounded-xl border border-slate-200">
                        <div class="font-bold text-slate-800 mb-1">Cam kết chất lượng & ATVSTP</div>
                        <p class="text-slate-600 whitespace-pre-line">${esc(c.quality_terms || 'Chưa ghi chú')}</p>
                    </div>
                    <div class="p-3 rounded-xl border border-slate-200">
                        <div class="font-bold text-slate-800 mb-1">Cam kết số lượng & giao hàng</div>
                        <p class="text-slate-600 whitespace-pre-line">${esc(c.quantity_terms || 'Chưa ghi chú')}</p>
                        <div class="mt-2 text-[11px] text-slate-500">Lịch: ${esc(c.delivery_schedule || '-')} · Lead time: ${c.delivery_lead_time_days} ngày</div>
                    </div>
                    <div class="p-3 rounded-xl border border-slate-200">
                        <div class="font-bold text-slate-800 mb-1">Điều khoản phạt & thanh toán</div>
                        <p class="text-slate-600 whitespace-pre-line">${esc(c.penalty_terms || 'Chưa ghi chú')}</p>
                        <div class="mt-2 text-[11px] text-slate-500">Thanh toán: ${esc(c.payment_terms || '-')}</div>
                    </div>
                </div>
                ${c.file_url ? `<div><a href="${esc(c.file_url)}" target="_blank" class="inline-flex items-center gap-1.5 text-indigo-700 font-semibold hover:underline">📎 Tải/xem bản hợp đồng đã ký: ${esc(c.file_name)}</a></div>` : ''}
                <div class="border border-slate-200 rounded-xl overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600">
                            <tr>
                                <th class="py-2 px-3">Nguyên vật liệu</th>
                                <th class="py-2 px-3 text-right">Giá cam kết</th>
                                <th class="py-2 px-3 text-right">Giá trần cho phép</th>
                                <th class="py-2 px-3 text-right">Giá TB trên PO</th>
                                <th class="py-2 px-3 text-right">Đã nhận / Cam kết</th>
                                <th class="py-2 px-3 text-center">Tuân thủ giá</th>
                            </tr>
                        </thead>
                        <tbody>${compRows}</tbody>
                    </table>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    ${c.status !== 'terminated' ? `<button onclick="terminateContract(${c.id})" class="px-3 py-1.5 text-xs font-semibold text-rose-700 border border-rose-200 bg-rose-50 hover:bg-rose-100 rounded-lg">Thanh lý / Hủy HĐ</button>` : ''}
                    <button onclick="closeDetailModal()" class="px-4 py-1.5 text-xs font-semibold bg-slate-800 text-white rounded-lg">Đóng</button>
                </div>
            `;
            document.getElementById('detail-modal').classList.remove('hidden');
        }

        function closeDetailModal() {
            document.getElementById('detail-modal').classList.add('hidden');
        }

        async function changeStatus(id, action) {
            const label = action === 'activate' ? 'kích hoạt' : 'tạm ngưng';
            if (!confirm(`Bạn chắc chắn muốn ${label} hợp đồng này?`)) return;
            try {
                await apiFetch(`/api/v1/inventory/supplier-contracts/${id}/${action}`, { method: 'POST' });
                loadContracts(currentPage);
                loadExpiringBanner();
            } catch (err) {
                alert(err.message);
            }
        }

        async function terminateContract(id) {
            const reason = prompt('Nhập lý do thanh lý / hủy hợp đồng (không bắt buộc):');
            if (reason === null) return;
            try {
                await apiFetch(`/api/v1/inventory/supplier-contracts/${id}/terminate`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ reason }),
                });
                closeDetailModal();
                loadContracts(currentPage);
                loadExpiringBanner();
            } catch (err) {
                alert(err.message);
            }
        }

        async function deleteContract(id) {
            if (!confirm('Xóa vĩnh viễn hợp đồng bản nháp này?')) return;
            try {
                await apiFetch(`/api/v1/inventory/supplier-contracts/${id}`, { method: 'DELETE' });
                loadContracts(currentPage);
            } catch (err) {
                alert(err.message);
            }
        }

        loadExpiringBanner();
        loadContracts(1);
    </script>
@endsection
