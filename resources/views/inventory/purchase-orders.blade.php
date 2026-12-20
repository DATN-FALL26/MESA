@extends('layouts.auth')

@section('title', 'Đơn nhập hàng (PO) - MESA Operations')
@section('heading', 'Quản lý Đơn nhập hàng (Purchase Orders)')

@section('content')
    <div class="space-y-6" id="po-app">
        <!-- HEADER & TOOLBAR -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-5 rounded-xl border border-slate-200">
            <div>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight">Quản lý Đơn nhập hàng (Purchase Orders)</h1>
                <p class="text-xs text-slate-500 mt-1">Lập kế hoạch mua hàng từ nhà cung cấp, quy trình phê duyệt ngân sách và kiểm nhận hàng vào kho</p>
            </div>
            <div class="flex items-center gap-3">
                <button 
                    type="button" 
                    onclick="openCreatePoModal()" 
                    class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-2xs"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    <span>Lập đơn nhập hàng mới</span>
                </button>
            </div>
        </div>

        <!-- METRIC CARDS -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-4 rounded-xl border border-slate-200 flex items-center justify-between">
                <div>
                    <span class="text-xs font-medium text-slate-500">Tổng số đơn PO</span>
                    <h3 class="text-xl font-bold text-slate-800 mt-1" id="stat-total-po">0</h3>
                </div>
                <div class="w-10 h-10 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z" />
                    </svg>
                </div>
            </div>
            <div class="bg-white p-4 rounded-xl border border-slate-200 flex items-center justify-between">
                <div>
                    <span class="text-xs font-medium text-amber-600">Chờ phê duyệt</span>
                    <h3 class="text-xl font-bold text-amber-700 mt-1" id="stat-pending-po">0</h3>
                </div>
                <div class="w-10 h-10 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
            </div>
            <div class="bg-white p-4 rounded-xl border border-slate-200 flex items-center justify-between">
                <div>
                    <span class="text-xs font-medium text-blue-600">Đã duyệt chờ nhập</span>
                    <h3 class="text-xl font-bold text-blue-700 mt-1" id="stat-approved-po">0</h3>
                </div>
                <div class="w-10 h-10 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.948c0-.621-.504-1.125-1.125-1.125H2.25c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75" />
                    </svg>
                </div>
            </div>
            <div class="bg-white p-4 rounded-xl border border-slate-200 flex items-center justify-between">
                <div>
                    <span class="text-xs font-medium text-emerald-600">Đã nhận hàng</span>
                    <h3 class="text-xl font-bold text-emerald-700 mt-1" id="stat-received-po">0</h3>
                </div>
                <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
            </div>
        </div>

        <!-- SEARCH & FILTERS -->
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-3 bg-white p-4 rounded-xl border border-slate-200">
            <div class="relative">
                <input 
                    type="text" 
                    id="filter-po-search" 
                    placeholder="Tìm theo số PO, ghi chú..." 
                    class="w-full pl-9 pr-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-indigo-600 focus:ring-1 focus:ring-indigo-600"
                    onkeyup="if(event.key === 'Enter') applyPoFilter()"
                >
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                </svg>
            </div>
            <div>
                <select 
                    id="filter-po-branch" 
                    class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-indigo-600"
                    onchange="onFilterBranchChange(); applyPoFilter();"
                >
                    <option value="">-- Tất cả cơ sở / chi nhánh --</option>
                    @if (isset($branches))
                        @foreach ($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    @endif
                </select>
            </div>
            <div>
                <select 
                    id="filter-po-warehouse" 
                    class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-indigo-600"
                    onchange="applyPoFilter()"
                >
                    <option value="">-- Tất cả kho nhận --</option>
                    @if (isset($warehouses))
                        @foreach ($warehouses as $wh)
                            <option value="{{ $wh->id }}" data-branch="{{ $wh->branch_id }}">{{ $wh->name }} ({{ $wh->branch?->name }})</option>
                        @endforeach
                    @endif
                </select>
            </div>
            <div>
                <select 
                    id="filter-po-status" 
                    class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-indigo-600"
                    onchange="applyPoFilter()"
                >
                    <option value="">-- Tất cả trạng thái --</option>
                    <option value="draft">Bản nháp (Draft)</option>
                    <option value="pending_approval">Chờ duyệt (Pending)</option>
                    <option value="approved">Đã duyệt (Approved)</option>
                    <option value="received">Đã nhận hàng (Received)</option>
                    <option value="cancelled">Đã hủy (Cancelled)</option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button 
                    type="button" 
                    onclick="applyPoFilter()" 
                    class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-medium rounded-lg transition-colors"
                >
                    Lọc dữ liệu
                </button>
                <button 
                    type="button" 
                    onclick="resetPoFilter()" 
                    class="px-3 py-2 text-xs text-slate-600 hover:text-slate-900 border border-slate-300 rounded-lg hover:bg-slate-50 transition-colors shrink-0"
                    title="Đặt lại bộ lọc"
                >
                    Làm mới
                </button>
            </div>
        </div>

        <!-- TABLE CONTAINER -->
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-2xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider font-semibold">
                            <th class="py-3 px-4">Mã đơn (PO No)</th>
                            <th class="py-3 px-4">Nhà cung cấp</th>
                            <th class="py-3 px-4">Cơ sở & Kho nhận</th>
                            <th class="py-3 px-4 text-center">Trạng thái</th>
                            <th class="py-3 px-4 text-right">Tổng tiền dự kiến</th>
                            <th class="py-3 px-4">Người tạo & Ngày lập</th>
                            <th class="py-3 px-4 text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody id="po-table-body" class="divide-y divide-slate-100 text-slate-700">
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400">
                                <div class="inline-flex items-center gap-2">
                                    <svg class="w-4 h-4 animate-spin text-indigo-600" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                    </svg>
                                    <span>Đang tải danh sách đơn đặt hàng...</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- PAGINATION -->
            <div class="flex items-center justify-between px-4 py-3 bg-slate-50 border-t border-slate-200 text-xs text-slate-600">
                <div id="po-pagination-info">Hiển thị 0 / 0 đơn hàng</div>
                <div class="flex items-center gap-2">
                    <button id="btn-po-prev" onclick="changePoPage(-1)" disabled class="px-3 py-1.5 border border-slate-300 rounded-md bg-white disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100">Trước</button>
                    <span id="po-page-display" class="px-2 font-semibold text-slate-800">1</span>
                    <button id="btn-po-next" onclick="changePoPage(1)" disabled class="px-3 py-1.5 border border-slate-300 rounded-md bg-white disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100">Sau</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL 1: TẠO ĐƠN NHẬP HÀNG MỚI (CREATE PO MODAL) -->
    <div id="modal-create-po" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-3xl rounded-2xl shadow-xl border border-slate-200 overflow-hidden my-8">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Lập Đơn Đặt Hàng Nhà Cung Cấp (PO)</h3>
                    <p class="text-xs text-slate-500">Tạo bản nháp đơn hàng để trình duyệt ngân sách</p>
                </div>
                <button type="button" onclick="closeCreatePoModal()" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form id="form-create-po" onsubmit="submitCreatePo(event)" class="p-6 space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nhà cung cấp <span class="text-rose-500">*</span></label>
                        <select id="po-supplier-id" required onchange="refreshPoContract()" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-indigo-600">
                            <option value="">-- Chọn nhà cung cấp --</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Cơ sở / Chi nhánh <span class="text-rose-500">*</span></label>
                        <select id="po-branch-id" required onchange="onPoCreateBranchChange(); refreshPoContract()" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-indigo-600">
                            <option value="">-- Chọn chi nhánh --</option>
                            @if (isset($branches))
                                @foreach ($branches as $b)
                                    <option value="{{ $b->id }}">{{ $b->name }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kho nhận hàng <span class="text-rose-500">*</span></label>
                        <select id="po-warehouse-id" required class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-indigo-600">
                            <option value="">-- Chọn kho nhận --</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Ghi chú đơn đặt hàng</label>
                    <input type="text" id="po-note" placeholder="Ví dụ: Nhập định kỳ đầu tuần hoặc chuẩn bị sự kiện..." class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:border-indigo-600">
                </div>

                <!-- DANH SÁCH MẶT HÀNG -->
                <div class="pt-2">
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-xs font-bold text-slate-900 uppercase tracking-wider">Danh sách nguyên vật liệu đặt mua</label>
                        <button type="button" onclick="addPoItemRow()" class="inline-flex items-center gap-1 text-xs text-indigo-600 hover:text-indigo-800 font-semibold">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span>Thêm mặt hàng</span>
                        </button>
                    </div>

                    <div class="border border-slate-200 rounded-xl overflow-hidden">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                                <tr>
                                    <th class="py-2.5 px-3 text-left font-semibold">Nguyên vật liệu</th>
                                    <th class="py-2.5 px-3 text-right font-semibold w-28">Số lượng</th>
                                    <th class="py-2.5 px-3 text-right font-semibold w-36">Đơn giá dự kiến (VND)</th>
                                    <th class="py-2.5 px-3 text-right font-semibold w-36">Thành tiền</th>
                                    <th class="py-2.5 px-2 text-center w-10"></th>
                                </tr>
                            </thead>
                            <tbody id="po-items-table-body" class="divide-y divide-slate-100">
                                <!-- Dòng mặt hàng sinh động -->
                            </tbody>
                            <tfoot class="bg-slate-50/70 border-t border-slate-200">
                                <tr>
                                    <td colspan="3" class="py-2.5 px-3 font-bold text-right text-slate-700">Tổng giá trị đơn hàng:</td>
                                    <td class="py-2.5 px-3 font-bold text-right text-indigo-700" id="po-create-total-display">0 đ</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                    <button type="button" onclick="closeCreatePoModal()" class="px-4 py-2 border border-slate-300 rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-50">Hủy</button>
                    <button type="submit" id="btn-submit-create-po" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold shadow-xs">Lưu Bản Nháp</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: XEM CHI TIẾT ĐƠN HÀNG & QUÁ TRÌNH DUYỆT NHẬP HÀNG (DETAIL MODAL) -->
    <div id="modal-detail-po" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-4xl rounded-2xl shadow-xl border border-slate-200 overflow-hidden my-6 flex flex-col max-h-[90vh]">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/70 shrink-0">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span id="detail-po-no" class="font-bold text-sm text-indigo-700 bg-indigo-50 border border-indigo-200 px-2.5 py-1 rounded-md">PO</span>
                    <span id="detail-po-status-badge"></span>
                    <span id="detail-po-rejected-badge" class="hidden"></span>
                    <span id="detail-po-created-at" class="text-[11px] text-slate-500"></span>
                </div>
                <button type="button" onclick="closeDetailPoModal()" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-6 space-y-5 overflow-y-auto flex-1">
                <!-- TIẾN TRÌNH DUYỆT NHẬP HÀNG (4 BƯỚC) -->
                <div class="bg-slate-50/80 border border-slate-200 rounded-xl p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Tiến trình duyệt nhập hàng</h4>
                            <span id="detail-po-round-badge" class="hidden px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200"></span>
                        </div>
                        <span id="detail-po-process-summary" class="text-[11px] font-medium text-slate-500"></span>
                    </div>
                    <div id="detail-po-process-steps" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <!-- Render 4 bước tiến trình -->
                    </div>
                    <div id="detail-po-qc-banner" class="hidden mt-3"></div>
                </div>

                <!-- THÔNG TIN CHUNG -->
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 p-4 bg-slate-50 rounded-xl text-xs border border-slate-100">
                    <div>
                        <span class="text-slate-400 block">Nhà cung cấp:</span>
                        <strong id="detail-po-supplier" class="text-slate-800 font-semibold block mt-0.5">-</strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block">Cơ sở / Chi nhánh:</span>
                        <strong id="detail-po-branch" class="text-slate-800 font-semibold block mt-0.5">-</strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block">Kho nhận:</span>
                        <strong id="detail-po-warehouse" class="text-slate-800 font-semibold block mt-0.5">-</strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block">Người lập:</span>
                        <strong id="detail-po-creator" class="text-slate-800 font-semibold block mt-0.5">-</strong>
                        <span id="detail-po-creator-time" class="text-[10px] text-slate-400 block"></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block">Người duyệt:</span>
                        <strong id="detail-po-approver" class="text-slate-800 font-semibold block mt-0.5">-</strong>
                        <span id="detail-po-approver-time" class="text-[10px] text-slate-400 block"></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block">Thủ kho nhận:</span>
                        <strong id="detail-po-receiver" class="text-slate-800 font-semibold block mt-0.5">-</strong>
                        <span id="detail-po-receiver-time" class="text-[10px] text-slate-400 block"></span>
                    </div>
                </div>

                <!-- GHI CHÚ & PHẢN HỒI DUYỆT -->
                <div id="detail-po-notes-box" class="hidden space-y-2"></div>

                <!-- NHẬT KÝ CHI TIẾT QUÁ TRÌNH XỬ LÝ -->
                <div class="border border-slate-200 rounded-xl p-4 bg-white">
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Nhật ký chi tiết quá trình xử lý</h4>
                        <span id="detail-po-timeline-count" class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">0 mốc</span>
                    </div>
                    <div id="detail-po-timeline" class="space-y-3">
                        <!-- Render timeline chi tiết -->
                    </div>
                </div>

                <!-- DANH SÁCH NGUYÊN VẬT LIỆU -->
                <div>
                    <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2">Chi tiết nguyên vật liệu đặt &amp; thực nhận</h4>
                    <div class="border border-slate-200 rounded-xl overflow-hidden">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                                <tr>
                                    <th class="py-2.5 px-3 text-left font-semibold">Nguyên vật liệu</th>
                                    <th class="py-2.5 px-3 text-right font-semibold">Đơn vị</th>
                                    <th class="py-2.5 px-3 text-right font-semibold">SL đặt</th>
                                    <th class="py-2.5 px-3 text-right font-semibold">SL nhận NCC</th>
                                    <th class="py-2.5 px-3 text-right font-semibold">Hao hụt</th>
                                    <th class="py-2.5 px-3 text-right font-semibold">Thực nhập kho</th>
                                    <th class="py-2.5 px-3 text-right font-semibold">Đơn giá</th>
                                    <th class="py-2.5 px-3 text-right font-semibold">Thành tiền</th>
                                    <th class="py-2.5 px-3 text-left font-semibold">Số lô / HSD</th>
                                </tr>
                            </thead>
                            <tbody id="detail-po-items-body" class="divide-y divide-slate-100">
                            </tbody>
                            <tfoot class="bg-slate-50/70 border-t border-slate-200">
                                <tr id="detail-po-loss-summary-row" class="hidden bg-amber-50/60 border-b border-amber-100">
                                    <td colspan="4" class="py-2 px-3 text-right font-semibold text-amber-800">Tổng hao hụt / Thực nhập kho:</td>
                                    <td class="py-2 px-3 text-right font-bold text-amber-700" id="detail-po-total-loss">0</td>
                                    <td class="py-2 px-3 text-right font-bold text-emerald-700" id="detail-po-total-net">0</td>
                                    <td class="py-2 px-3 text-right text-[11px] text-amber-700">Giá trị hao hụt:</td>
                                    <td class="py-2 px-3 text-right font-bold text-amber-700" id="detail-po-total-loss-value">0 đ</td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td colspan="7" class="py-2.5 px-3 font-bold text-right text-slate-700">Tổng giá trị đặt hàng:</td>
                                    <td class="py-2.5 px-3 font-bold text-right text-indigo-700" id="detail-po-total">0 đ</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- LÔ HÀNG ĐÃ TẠO KHI NHẬP KHO -->
                <div id="detail-po-batches-section" class="hidden">
                    <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-2">Lô hàng đã ghi nhận vào kho</h4>
                    <div class="border border-emerald-200 rounded-xl overflow-hidden">
                        <table class="w-full text-xs">
                            <thead class="bg-emerald-50/70 text-emerald-800 border-b border-emerald-200">
                                <tr>
                                    <th class="py-2 px-3 text-left font-semibold">Mã lô</th>
                                    <th class="py-2 px-3 text-left font-semibold">Nguyên vật liệu</th>
                                    <th class="py-2 px-3 text-right font-semibold">SL nhập</th>
                                    <th class="py-2 px-3 text-right font-semibold">Tồn hiện tại</th>
                                    <th class="py-2 px-3 text-left font-semibold">Hạn sử dụng</th>
                                    <th class="py-2 px-3 text-center font-semibold">Chất lượng</th>
                                </tr>
                            </thead>
                            <tbody id="detail-po-batches-body" class="divide-y divide-emerald-100 bg-white"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 shrink-0">
                <div id="detail-po-actions" class="flex flex-wrap items-center gap-2"></div>
                <button type="button" onclick="closeDetailPoModal()" class="px-4 py-2 border border-slate-300 bg-white rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-100">Đóng</button>
            </div>
        </div>
    </div>

    <!-- MODAL 3: XÁC NHẬN NHẬP KHO (RECEIVE GOODS MODAL) -->
    <div id="modal-receive-po" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-6xl rounded-2xl shadow-xl border border-slate-200 overflow-hidden my-8">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-emerald-50/50">
                <div>
                    <h3 class="text-sm font-bold text-emerald-950">Kiểm Nhận Hàng, Hao Hụt, Hạn Sử Dụng &amp; Ghi Sổ Kho</h3>
                    <p class="text-xs text-emerald-700" id="receive-po-subheading">Xác nhận số lượng nhận, hao hụt sơ chế dự kiến, số lô và hạn dùng để hệ thống theo dõi tồn kho chính xác</p>
                </div>
                <button type="button" onclick="closeReceivePoModal()" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form id="form-receive-po" onsubmit="submitReceivePo(event)" class="p-6 space-y-4">
                <input type="hidden" id="receive-po-id">

                <div class="border border-slate-200 rounded-xl overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                            <tr>
                                <th class="py-2.5 px-3 text-left font-semibold min-w-[180px]">Nguyên vật liệu</th>
                                <th class="py-2.5 px-3 text-right font-semibold w-20">SL Đặt</th>
                                <th class="py-2.5 px-3 text-right font-semibold w-28">SL Nhận *</th>
                                <th class="py-2.5 px-3 text-right font-semibold w-32">Hao hụt sơ chế</th>
                                <th class="py-2.5 px-3 text-right font-semibold w-28">Thực nhập kho</th>
                                <th class="py-2.5 px-3 text-right font-semibold w-32">Đơn giá (VND)</th>
                                <th class="py-2.5 px-3 text-left font-semibold w-32">Số lô (Tùy chọn)</th>
                                <th class="py-2.5 px-3 text-left font-semibold w-36">Hạn sử dụng (HSD) *</th>
                            </tr>
                        </thead>
                        <tbody id="receive-po-items-body" class="divide-y divide-slate-100">
                        </tbody>
                    </table>
                </div>

                <div class="p-3 bg-amber-50 border border-amber-200 rounded-lg text-[11px] text-amber-800 space-y-1">
                    <p class="font-semibold">Lưu ý nghiệp vụ Hao hụt &amp; Lô hàng:</p>
                    <p>Ví dụ: Nhập <strong>5 kg</strong> từ NCC nhưng hao hụt sơ chế dự kiến <strong>0.5 kg</strong> (10%) → Hệ thống chỉ cộng <strong>4.5 kg</strong> vào tồn kho &amp; lô hàng (`stock_batches`) và tự động quy đổi đơn giá vốn theo lượng thực dùng.</p>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                    <button type="button" onclick="closeReceivePoModal()" class="px-4 py-2 border border-slate-300 rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-50">Hủy bỏ</button>
                    <button type="submit" id="btn-submit-receive-po" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-xs">Xác Nhận Nhập Kho</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 4: XÁC NHẬN HÀNH ĐỘNG DUYỆT / TỪ CHỐI / HỦY / GỬI DUYỆT -->
    <div id="modal-po-action-confirm" class="fixed inset-0 z-[60] hidden overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" onclick="if (event.target === this) closePoActionModal()">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-xl border border-slate-200 overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 bg-slate-50/80">
                <div>
                    <h3 id="po-action-modal-title" class="text-sm font-bold text-slate-900">Xác nhận thao tác</h3>
                    <p id="po-action-modal-subtitle" class="text-[11px] text-slate-500 mt-0.5"></p>
                </div>
                <button type="button" onclick="closePoActionModal()" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <form id="form-po-action-confirm" onsubmit="handlePoActionConfirmSubmit(event)" class="p-5 space-y-3">
                <p id="po-action-modal-desc" class="text-xs text-slate-600 leading-relaxed"></p>
                <div id="po-action-note-group" class="hidden">
                    <label for="po-action-note-input" class="block text-xs font-semibold text-slate-700 mb-1">
                        <span id="po-action-note-label">Ghi chú / Lý do</span>
                        <span id="po-action-note-required" class="hidden text-rose-600">*</span>
                    </label>
                    <textarea id="po-action-note-input" rows="3" maxlength="500" placeholder="Nhập lý do chi tiết (tối thiểu 5 ký tự)..." class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"></textarea>
                    <p id="po-action-note-error" class="hidden text-[11px] text-rose-600 mt-1 font-medium"></p>
                </div>
                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" onclick="closePoActionModal()" class="px-3.5 py-2 border border-slate-300 bg-white rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-50">Đóng</button>
                    <button type="submit" id="po-action-confirm-btn" class="px-4 py-2 rounded-lg text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 shadow-2xs">Xác nhận</button>
                </div>
            </form>
        </div>
    </div>

    <!-- JAVASCRIPT APP LOGIC -->
    @php
        $poAuth = [
            'userId' => auth()->id(),
            'isAdmin' => auth()->user()?->hasRole(\App\Helpers\ConstantHelper::ROLE_ADMIN) ?? false,
            'canCreate' => auth()->user()?->hasPermission(\App\Helpers\ConstantHelper::PERM_PURCHASE_CREATE) ?? false,
            'canApprove' => auth()->user()?->hasPermission(\App\Helpers\ConstantHelper::PERM_INVENTORY_APPROVE) ?? false,
            'canReceive' => auth()->user()?->hasPermission(\App\Helpers\ConstantHelper::PERM_INVENTORY_RECEIVE_ISSUE) ?? false,
        ];
    @endphp
    <script>
        let currentPoPage = 1;
        let activeIngredientsList = [];
        let activeSuppliersList = [];
        let currentViewingPo = null;
        let pendingPoAction = null;

        const serverBranches = @json($branches ?? []);
        const serverWarehouses = @json($warehouses ?? []);
        const PO_AUTH = @json($poAuth);

        function onFilterBranchChange() {
            const branchId = document.getElementById('filter-po-branch').value;
            const whSelect = document.getElementById('filter-po-warehouse');
            whSelect.innerHTML = '<option value="">-- Tất cả kho nhận --</option>';

            const filteredWhs = branchId 
                ? serverWarehouses.filter(w => String(w.branch_id) === String(branchId))
                : serverWarehouses;

            filteredWhs.forEach(w => {
                whSelect.innerHTML += `<option value="${w.id}">${w.name} (${w.branch?.name || ''})</option>`;
            });
        }

        function onPoCreateBranchChange() {
            const branchId = document.getElementById('po-branch-id').value;
            const whSelect = document.getElementById('po-warehouse-id');
            whSelect.innerHTML = '<option value="">-- Chọn kho nhận --</option>';

            if (!branchId) return;

            const filteredWhs = serverWarehouses.filter(w => String(w.branch_id) === String(branchId));
            filteredWhs.forEach(w => {
                whSelect.innerHTML += `<option value="${w.id}">${w.name}</option>`;
            });

            if (filteredWhs.length === 1) {
                whSelect.value = filteredWhs[0].id;
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            loadMasterData();
            loadPurchaseOrders();
        });

        // 1. TẢI MASTER DATA CHO DROPDOWNS
        async function loadMasterData() {
            try {
                // Tải nguyên liệu active
                const resIng = await fetch('/api/v1/inventory/ingredients/active');
                if (resIng.ok) {
                    const data = await resIng.json();
                    activeIngredientsList = data.data || [];
                }

                // Tải nhà cung cấp active
                const resSup = await fetch('/api/v1/inventory/suppliers/active');
                if (resSup.ok) {
                    const data = await resSup.json();
                    activeSuppliersList = data.data || [];
                    populateSupplierDropdown();
                }
            } catch (err) {
                console.error('Lỗi tải master data:', err);
            }
        }

        function populateSupplierDropdown() {
            const select = document.getElementById('po-supplier-id');
            select.innerHTML = '<option value="">-- Chọn nhà cung cấp --</option>';
            activeSuppliersList.forEach(sup => {
                select.innerHTML += `<option value="${sup.id}">${sup.name} (${sup.phone || 'Chưa có SĐT'})</option>`;
            });
        }

        // 2. TẢI DANH SÁCH PURCHASE ORDERS
        async function loadPurchaseOrders(page = 1) {
            currentPoPage = page;
            const search = document.getElementById('filter-po-search').value.trim();
            const status = document.getElementById('filter-po-status').value;
            const branchId = document.getElementById('filter-po-branch')?.value;
            const warehouseId = document.getElementById('filter-po-warehouse')?.value;

            const params = new URLSearchParams({
                page: currentPoPage,
                per_page: 15
            });
            if (search) params.append('search', search);
            if (status) params.append('status', status);
            if (branchId) params.append('branch_id', branchId);
            if (warehouseId) params.append('warehouse_id', warehouseId);

            const tbody = document.getElementById('po-table-body');
            tbody.innerHTML = `
                <tr>
                    <td colspan="7" class="py-12 text-center text-slate-400">
                        <div class="inline-flex items-center gap-2">
                            <svg class="w-4 h-4 animate-spin text-indigo-600" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <span>Đang làm mới dữ liệu đơn đặt hàng...</span>
                        </div>
                    </td>
                </tr>
            `;

            try {
                const res = await fetch(`/api/v1/inventory/purchase-orders?${params.toString()}`);
                if (!res.ok) throw new Error('Không thể tải dữ liệu PO');

                const json = await res.json();
                const orders = json.data || [];
                const meta = json.meta || {};

                renderPoTable(orders);
                updatePagination(meta);
                updateStats(orders);
            } catch (err) {
                console.error(err);
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="py-8 text-center text-rose-500 font-medium">
                            Đã xảy ra lỗi khi tải danh sách PO. Vui lòng thử lại!
                        </td>
                    </tr>
                `;
            }
        }

        function isSelfCreatedPo(po) {
            return PO_AUTH.userId !== null && po.created_by !== undefined && Number(po.created_by) === Number(PO_AUTH.userId);
        }

        function canUserApprovePo(po) {
            if (!PO_AUTH.canApprove) return false;
            if (PO_AUTH.isAdmin) return true;
            return !isSelfCreatedPo(po);
        }

        function getMiniProgressHtml(status) {
            const stepsMap = {
                draft: 1,
                pending_approval: 2,
                approved: 3,
                received: 4,
                cancelled: 0,
            };
            const done = stepsMap[status] ?? 0;
            if (status === 'cancelled') {
                return `<div class="mt-1 text-[10px] text-rose-500 font-medium">Đã dừng quy trình</div>`;
            }
            const dots = [1, 2, 3, 4].map(i => {
                const cls = i <= done
                    ? (done === 4 ? 'bg-emerald-500' : 'bg-indigo-500')
                    : 'bg-slate-200';
                return `<span class="w-3 h-1 rounded-full ${cls}"></span>`;
            }).join('');
            return `<div class="flex items-center gap-1 mt-1.5" title="Tiến độ ${done}/4 bước">${dots}<span class="text-[10px] text-slate-400 font-medium ml-0.5">${done}/4</span></div>`;
        }

        function renderPoTable(orders) {
            const tbody = document.getElementById('po-table-body');
            if (orders.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="py-12 text-center text-slate-400">
                            Không tìm thấy đơn nhập hàng nào phù hợp bộ lọc.
                        </td>
                    </tr>
                `;
                return;
            }

            tbody.innerHTML = orders.map(po => {
                const statusBadge = getStatusBadge(po.status, po.status_label) + getMiniProgressHtml(po.status);
                const returnedBadge = (po.status === 'draft' && po.approval_status === 'rejected')
                    ? `<div class="mt-1"><span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">Bị trả lại</span></div>`
                    : '';

                const totalFormatted = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(po.total_amount || 0);

                let actionButtons = `
                    <button onclick="viewPoDetail(${po.id})" class="px-2.5 py-1 text-slate-600 hover:text-indigo-600 font-medium hover:bg-slate-100 rounded-md transition-colors" title="Xem chi tiết & quá trình duyệt nhập hàng">
                        Chi tiết
                    </button>
                `;

                if (po.status === 'draft' && PO_AUTH.canCreate) {
                    actionButtons += `
                        <button onclick="submitPo(${po.id}, false, '${escapeHtml(po.po_no)}')" class="px-2.5 py-1 text-indigo-600 hover:text-indigo-800 font-semibold hover:bg-indigo-50 rounded-md transition-colors" title="Gửi duyệt">
                            Gửi duyệt
                        </button>
                        <button onclick="cancelPo(${po.id}, false, '${escapeHtml(po.po_no)}')" class="px-2 py-1 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors" title="Hủy đơn">
                            Hủy
                        </button>
                    `;
                } else if (po.status === 'pending_approval' && PO_AUTH.canApprove) {
                    if (canUserApprovePo(po)) {
                        actionButtons += `
                            <button onclick="approvePo(${po.id}, null, false, '${escapeHtml(po.po_no)}')" class="px-2.5 py-1 text-emerald-600 hover:text-emerald-800 font-semibold hover:bg-emerald-50 rounded-md transition-colors" title="Phê duyệt">
                                Duyệt
                            </button>
                        `;
                    } else {
                        actionButtons += `
                            <button type="button" disabled class="px-2.5 py-1 text-slate-400 bg-slate-100 rounded-md cursor-not-allowed text-[11px]" title="Không thể tự duyệt đơn do chính mình lập (nguyên tắc Maker–Checker)">
                                Chờ cấp khác
                            </button>
                        `;
                    }
                    actionButtons += `
                        <button onclick="rejectPo(${po.id}, null, false, '${escapeHtml(po.po_no)}')" class="px-2.5 py-1 text-amber-600 hover:text-amber-800 hover:bg-amber-50 rounded-md transition-colors" title="Từ chối / Trả lại sửa">
                            Trả lại
                        </button>
                    `;
                } else if (po.status === 'approved' && PO_AUTH.canReceive) {
                    actionButtons += `
                        <button onclick="openReceivePoModal(${po.id})" class="px-3 py-1 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-md shadow-2xs transition-colors" title="Nhập hàng về kho">
                            Nhận hàng
                        </button>
                    `;
                }

                return `
                    <tr class="hover:bg-slate-50/80 transition-colors">
                        <td class="py-3 px-4">
                            <button type="button" onclick="viewPoDetail(${po.id})" class="font-bold text-indigo-600 hover:text-indigo-800 hover:underline text-left" title="Xem chi tiết quá trình duyệt nhập hàng">
                                ${escapeHtml(po.po_no)}
                            </button>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-medium text-slate-800">${escapeHtml(po.supplier_name || 'Chưa chỉ định')}</div>
                            <div class="text-[10px] text-slate-400">NCC #${po.supplier_id || ''}</div>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-semibold text-slate-800">${escapeHtml(po.branch_name || 'Chi nhánh')}</div>
                            <div class="text-[11px] text-slate-500">${escapeHtml(po.warehouse_name || 'Kho chính')}</div>
                        </td>
                        <td class="py-3 px-4 text-center">${statusBadge}${returnedBadge}</td>
                        <td class="py-3 px-4 text-right font-semibold text-slate-900">${totalFormatted}</td>
                        <td class="py-3 px-4">
                            <div class="text-slate-800">${escapeHtml(po.creator_name || 'Hệ thống')}</div>
                            <div class="text-[10px] text-slate-400">${formatDate(po.created_at)}</div>
                        </td>
                        <td class="py-3 px-4 text-right space-x-1">${actionButtons}</td>
                    </tr>
                `;
            }).join('');
        }

        function getStatusBadge(status, label) {
            switch (status) {
                case 'draft':
                    return `<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>${label}</span>`;
                case 'pending_approval':
                    return `<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200"><span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>${label}</span>`;
                case 'approved':
                    return `<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200"><span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>${label}</span>`;
                case 'received':
                    return `<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>${label}</span>`;
                case 'cancelled':
                    return `<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-medium bg-rose-50 text-rose-700 border border-rose-200"><span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>${label}</span>`;
                default:
                    return `<span class="px-2 py-0.5 rounded text-[11px] bg-slate-100 text-slate-600">${label}</span>`;
            }
        }

        function updateStats(orders) {
            document.getElementById('stat-total-po').textContent = orders.length;
            document.getElementById('stat-pending-po').textContent = orders.filter(o => o.status === 'pending_approval').length;
            document.getElementById('stat-approved-po').textContent = orders.filter(o => o.status === 'approved').length;
            document.getElementById('stat-received-po').textContent = orders.filter(o => o.status === 'received').length;
        }

        function updatePagination(meta) {
            const info = document.getElementById('po-pagination-info');
            const btnPrev = document.getElementById('btn-po-prev');
            const btnNext = document.getElementById('btn-po-next');
            const pageDisplay = document.getElementById('po-page-display');

            const total = meta.total || 0;
            const from = meta.from || 0;
            const to = meta.to || 0;
            const lastPage = meta.last_page || 1;

            info.textContent = `Hiển thị ${from} - ${to} / ${total} đơn hàng`;
            pageDisplay.textContent = currentPoPage;
            btnPrev.disabled = currentPoPage <= 1;
            btnNext.disabled = currentPoPage >= lastPage;
        }

        function changePoPage(delta) {
            loadPurchaseOrders(currentPoPage + delta);
        }

        function applyPoFilter() {
            loadPurchaseOrders(1);
        }

        function resetPoFilter() {
            document.getElementById('filter-po-search').value = '';
            document.getElementById('filter-po-status').value = '';
            const bSelect = document.getElementById('filter-po-branch');
            if (bSelect) bSelect.value = '';
            onFilterBranchChange();
            const wSelect = document.getElementById('filter-po-warehouse');
            if (wSelect) wSelect.value = '';
            loadPurchaseOrders(1);
        }

        // 3. THAO TÁC MODAL CREATE PO
        function openCreatePoModal() {
            document.getElementById('form-create-po').reset();
            document.getElementById('po-items-table-body').innerHTML = '';
            document.getElementById('po-warehouse-id').innerHTML = '<option value="">-- Chọn kho nhận --</option>';
            if (serverBranches.length === 1) {
                document.getElementById('po-branch-id').value = serverBranches[0].id;
                onPoCreateBranchChange();
            }
            poContract = null;
            addPoItemRow(); // Thêm sẵn 1 dòng
            updateCreateTotalDisplay();
            document.getElementById('modal-create-po').classList.remove('hidden');
        }

        function closeCreatePoModal() {
            document.getElementById('modal-create-po').classList.add('hidden');
        }

        function addPoItemRow() {
            const tbody = document.getElementById('po-items-table-body');
            const rowIndex = tbody.children.length;

            const ingOptions = activeIngredientsList.map(ing => 
                `<option value="${ing.id}">${ing.sku} - ${ing.name} (${ing.base_uom})</option>`
            ).join('');

            const row = document.createElement('tr');
            row.className = 'hover:bg-slate-50/50';
            row.innerHTML = `
                <td class="py-2 px-3">
                    <select required onchange="applyContractPrice(this.closest('tr'))" class="po-item-ingredient w-full px-2 py-1.5 text-xs rounded border border-slate-300 focus:outline-none focus:border-indigo-600">
                        <option value="">-- Chọn nguyên liệu --</option>
                        ${ingOptions}
                    </select>
                </td>
                <td class="py-2 px-3">
                    <input type="number" step="0.01" min="0.01" required value="1" oninput="calculateRowTotal(this)" class="po-item-qty w-full px-2 py-1.5 text-xs text-right rounded border border-slate-300 focus:outline-none focus:border-indigo-600">
                </td>
                <td class="py-2 px-3">
                    <input type="number" step="1000" min="0" required value="0" oninput="calculateRowTotal(this)" class="po-item-price w-full px-2 py-1.5 text-xs text-right rounded border border-slate-300 focus:outline-none focus:border-indigo-600">
                </td>
                <td class="py-2 px-3 text-right font-medium text-slate-800 po-item-subtotal">
                    0 đ
                </td>
                <td class="py-2 px-2 text-center">
                    <button type="button" onclick="removePoItemRow(this)" class="text-slate-400 hover:text-rose-600 p-1">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                        </svg>
                    </button>
                </td>
            `;

            tbody.appendChild(row);
            updateCreateTotalDisplay();
        }

        let poContract = null; // hợp đồng NCC đang hiệu lực: {id, contract_no, items:[{ingredient_id, unit_price}]}

        async function refreshPoContract() {
            const supplierId = document.getElementById('po-supplier-id').value;
            const branchId = document.getElementById('po-branch-id').value;
            poContract = null;
            if (supplierId) {
                try {
                    const qs = branchId ? `?branch_id=${branchId}` : '';
                    const res = await fetch(`/api/v1/inventory/suppliers/${supplierId}/active-contract${qs}`);
                    if (res.ok) poContract = (await res.json()).data;
                } catch (e) { console.error(e); }
            }
            document.querySelectorAll('#po-items-table-body tr').forEach(applyContractPrice);
        }

        function applyContractPrice(tr) {
            const priceInput = tr.querySelector('.po-item-price');
            const ingId = parseInt(tr.querySelector('.po-item-ingredient').value);
            let hint = tr.querySelector('.po-contract-hint');
            if (!hint) {
                priceInput.parentElement.classList.add('relative');
                hint = document.createElement('span');
                hint.className = 'po-contract-hint absolute left-4 top-1/2 -translate-y-1/2 text-[10px] whitespace-nowrap pointer-events-none';
                priceInput.after(hint);
            }
            const item = poContract && ingId ? poContract.items.find(i => i.ingredient_id === ingId) : null;
            hint.classList.remove('text-emerald-700', 'text-slate-400');
            if (item) {
                priceInput.value = item.unit_price;
                hint.textContent = 'Giá HĐ';
                hint.classList.add('text-emerald-700');
                hint.title = `Hợp đồng ${poContract.contract_no}`;
            } else {
                hint.textContent = poContract && ingId ? 'Ngoài HĐ' : '';
                hint.classList.add('text-slate-400');
                hint.title = poContract && ingId ? `Không có trong hợp đồng ${poContract.contract_no}` : '';
            }
            calculateRowTotal(priceInput);
        }

        function removePoItemRow(btn) {
            const tbody = document.getElementById('po-items-table-body');
            if (tbody.children.length <= 1) {
                notifyToast('Đơn đặt hàng phải có ít nhất 1 mặt hàng', 'error');
                return;
            }
            btn.closest('tr').remove();
            updateCreateTotalDisplay();
        }

        function calculateRowTotal(input) {
            const tr = input.closest('tr');
            const qty = parseFloat(tr.querySelector('.po-item-qty').value) || 0;
            const price = parseFloat(tr.querySelector('.po-item-price').value) || 0;
            const subtotal = qty * price;

            tr.querySelector('.po-item-subtotal').textContent = new Intl.NumberFormat('vi-VN').format(subtotal) + ' đ';
            updateCreateTotalDisplay();
        }

        function updateCreateTotalDisplay() {
            let total = 0;
            document.querySelectorAll('#po-items-table-body tr').forEach(tr => {
                const qty = parseFloat(tr.querySelector('.po-item-qty')?.value) || 0;
                const price = parseFloat(tr.querySelector('.po-item-price')?.value) || 0;
                total += (qty * price);
            });
            document.getElementById('po-create-total-display').textContent = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(total);
        }

        async function submitCreatePo(event) {
            event.preventDefault();
            const btn = document.getElementById('btn-submit-create-po');
            btn.disabled = true;
            btn.textContent = 'Đang lưu đơn...';

            const supplierId = document.getElementById('po-supplier-id').value;
            const branchId = document.getElementById('po-branch-id').value;
            const warehouseId = document.getElementById('po-warehouse-id').value;
            const note = document.getElementById('po-note').value;

            if (!supplierId || !branchId || !warehouseId) {
                notifyToast('Vui lòng chọn nhà cung cấp, chi nhánh và kho nhận hàng!', 'warning');
                btn.disabled = false;
                btn.textContent = 'Lưu Bản Nháp';
                return;
            }

            const items = [];
            document.querySelectorAll('#po-items-table-body tr').forEach(tr => {
                const ingId = tr.querySelector('.po-item-ingredient').value;
                const qty = tr.querySelector('.po-item-qty').value;
                const price = tr.querySelector('.po-item-price').value;

                if (ingId) {
                    items.push({
                        ingredient_id: parseInt(ingId),
                        quantity: parseFloat(qty),
                        unit_price: parseFloat(price)
                    });
                }
            });

            if (items.length === 0) {
                notifyToast('Vui lòng chọn ít nhất 1 nguyên vật liệu', 'error');
                btn.disabled = false;
                btn.textContent = 'Lưu Bản Nháp';
                return;
            }

            try {
                const res = await fetch('/api/v1/inventory/purchase-orders', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        branch_id: parseInt(branchId),
                        warehouse_id: parseInt(warehouseId),
                        supplier_id: parseInt(supplierId),
                        supplier_contract_id: poContract ? poContract.id : null,
                        note: note,
                        items: items
                    })
                });

                if (res.ok) {
                    notifyToast('Tạo bản nháp đơn hàng thành công!', 'success');
                    closeCreatePoModal();
                    loadPurchaseOrders(1);
                } else {
                    const data = await res.json();
                    notifyToast(data.message || 'Lỗi kiểm tra dữ liệu đơn hàng', 'error');
                }
            } catch (err) {
                notifyToast('Lỗi kết nối máy chủ', 'error');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Lưu Bản Nháp';
            }
        }

        // 4. XEM CHI TIẾT ĐƠN HÀNG & QUÁ TRÌNH DUYỆT NHẬP HÀNG
        async function viewPoDetail(id) {
            try {
                const res = await fetch(`/api/v1/inventory/purchase-orders/${id}`);
                if (!res.ok) throw new Error('Không thể tải chi tiết PO');

                const data = await res.json();
                const po = data.data;
                renderPoDetailModal(po);
                document.getElementById('modal-detail-po').classList.remove('hidden');
            } catch (err) {
                console.error(err);
                notifyToast('Lỗi khi tải chi tiết đơn hàng', 'error');
            }
        }

        function renderPoDetailModal(po) {
            currentViewingPo = po;

            document.getElementById('detail-po-no').textContent = po.po_no;
            document.getElementById('detail-po-status-badge').innerHTML = getStatusBadge(po.status, po.status_label);

            const rejectedBadge = document.getElementById('detail-po-rejected-badge');
            if (po.status === 'draft' && po.approval_status === 'rejected') {
                rejectedBadge.innerHTML = `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">Bị trả lại chỉnh sửa</span>`;
                rejectedBadge.classList.remove('hidden');
            } else {
                rejectedBadge.innerHTML = '';
                rejectedBadge.classList.add('hidden');
            }

            document.getElementById('detail-po-created-at').textContent = po.created_at ? `Lập lúc ${formatDate(po.created_at)}` : '';

            document.getElementById('detail-po-supplier').textContent = po.supplier_name || 'Chưa chỉ định';
            const branchElem = document.getElementById('detail-po-branch');
            if (branchElem) branchElem.textContent = po.branch_name || 'Chưa chỉ định';
            document.getElementById('detail-po-warehouse').textContent = po.warehouse_name || 'Kho chính';

            document.getElementById('detail-po-creator').textContent = po.creator_name || 'Hệ thống';
            document.getElementById('detail-po-creator-time').textContent = formatDate(po.created_at);

            const approvalReq = po.approval_request || null;
            const approverDisplay = po.approver_name || approvalReq?.decided_by_name || (po.status === 'pending_approval' ? 'Đang chờ duyệt' : 'Chưa duyệt');
            document.getElementById('detail-po-approver').textContent = approverDisplay;
            document.getElementById('detail-po-approver-time').textContent = formatDate(po.approved_at || approvalReq?.decided_at);

            document.getElementById('detail-po-receiver').textContent = po.receiver_name || (po.status === 'approved' ? 'Chờ thủ kho nhận' : 'Chưa nhập kho');
            document.getElementById('detail-po-receiver-time').textContent = formatDate(po.received_at);

            renderProcessSteps(po);
            renderDetailNotes(po);
            renderProcessTimeline(po);
            renderDetailItems(po);
            renderDetailBatches(po.stock_batches || []);
            renderDetailActions(po);
        }

        function renderProcessSteps(po) {
            const steps = po.process_steps || [];
            const container = document.getElementById('detail-po-process-steps');
            const summaryEl = document.getElementById('detail-po-process-summary');
            const roundBadge = document.getElementById('detail-po-round-badge');
            const qcBanner = document.getElementById('detail-po-qc-banner');

            const doneCount = steps.filter(s => s.state === 'done' || s.state === 'skipped').length;
            summaryEl.textContent = steps.length > 0 ? `Hoàn tất ${doneCount}/${steps.length} giai đoạn` : '';

            if (roundBadge) {
                const round = Number(po.approval_round || 0);
                if (round > 1) {
                    roundBadge.textContent = `Vòng duyệt ${round}`;
                    roundBadge.classList.remove('hidden');
                } else {
                    roundBadge.classList.add('hidden');
                }
            }

            if (steps.length === 0) {
                container.innerHTML = `<div class="col-span-full text-xs text-slate-400 italic">Chưa có dữ liệu tiến trình.</div>`;
                if (qcBanner) qcBanner.classList.add('hidden');
                return;
            }

            const stateConfig = {
                done: {
                    card: 'bg-emerald-50/70 border-emerald-200',
                    iconWrap: 'bg-emerald-600 text-white',
                    icon: `<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>`,
                    title: 'text-emerald-950',
                },
                current: {
                    card: 'bg-amber-50/80 border-amber-300 ring-1 ring-amber-200',
                    iconWrap: 'bg-amber-500 text-white animate-pulse',
                    icon: `<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>`,
                    title: 'text-amber-950',
                },
                returned: {
                    card: 'bg-orange-50/80 border-orange-300 ring-1 ring-orange-200',
                    iconWrap: 'bg-orange-500 text-white',
                    icon: `<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" /></svg>`,
                    title: 'text-orange-950',
                },
                rejected: {
                    card: 'bg-rose-50/80 border-rose-300',
                    iconWrap: 'bg-rose-600 text-white',
                    icon: `<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" /></svg>`,
                    title: 'text-rose-950',
                },
                cancelled: {
                    card: 'bg-rose-50/60 border-rose-200',
                    iconWrap: 'bg-rose-500 text-white',
                    icon: `<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>`,
                    title: 'text-rose-900',
                },
                skipped: {
                    card: 'bg-slate-50 border-slate-200',
                    iconWrap: 'bg-slate-400 text-white',
                    icon: `<span class="text-[11px] font-bold">-</span>`,
                    title: 'text-slate-600',
                },
                pending: {
                    card: 'bg-white border-slate-200 opacity-80',
                    iconWrap: 'bg-slate-200 text-slate-500',
                    icon: `<span class="w-2 h-2 rounded-full bg-slate-400"></span>`,
                    title: 'text-slate-600',
                },
            };

            container.innerHTML = steps.map((step, idx) => {
                const cfg = stateConfig[step.state] || stateConfig.pending;
                const roleBadge = step.owner_role
                    ? `<div class="mt-2"><span class="inline-flex items-center px-1.5 py-0.5 rounded bg-white/80 border border-slate-200 text-[10px] font-medium text-slate-600">Vai trò: ${escapeHtml(step.owner_role)}</span></div>`
                    : '';
                const durationBadge = step.duration_text
                    ? `<div class="mt-1.5 text-[10px] font-semibold ${step.sla_warning ? 'text-rose-600' : 'text-slate-500'}">${step.sla_warning ? '⚠ ' : '⏱ '}${escapeHtml(step.duration_text)}</div>`
                    : '';
                const actorLine = step.actor_name ? `<div class="text-[11px] font-medium text-slate-700 mt-1.5 truncate" title="${escapeHtml(step.actor_name)}">${escapeHtml(step.actor_name)}</div>` : '';
                const timeLine = step.timestamp ? `<div class="text-[10px] text-slate-400">${formatDate(step.timestamp)}</div>` : '';

                return `
                    <div class="rounded-xl border p-3 ${cfg.card} flex flex-col justify-between">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="w-6 h-6 rounded-full flex items-center justify-center shrink-0 ${cfg.iconWrap}">
                                    ${cfg.icon}
                                </span>
                                <div class="min-w-0">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Bước ${idx + 1}</div>
                                    <div class="text-xs font-bold ${cfg.title} truncate">${escapeHtml(step.label)}</div>
                                </div>
                            </div>
                            ${roleBadge}
                            <p class="text-[11px] text-slate-600 mt-2 leading-relaxed">${escapeHtml(step.summary || '')}</p>
                        </div>
                        <div class="pt-1">
                            ${durationBadge}
                            ${actorLine}
                            ${timeLine}
                        </div>
                    </div>
                `;
            }).join('');

            if (qcBanner) {
                const qc = po.qc_alert || null;
                if (po.status === 'received' && qc && qc.level !== 'none') {
                    if (qc.required) {
                        const isCritical = qc.level === 'critical';
                        const wrapCls = isCritical
                            ? 'bg-rose-50 border-rose-200 text-rose-900'
                            : 'bg-amber-50 border-amber-200 text-amber-900';
                        const reasonsList = (qc.reasons || []).map(r => `<li>${escapeHtml(r)}</li>`).join('');
                        qcBanner.innerHTML = `
                            <div class="rounded-lg border px-3 py-2 text-xs ${wrapCls}">
                                <div class="font-bold">Cảnh báo QC theo ngưỡng (ngưỡng hao hụt ${qc.threshold_percent || 5}%):</div>
                                <ul class="list-disc list-inside mt-1 space-y-0.5 text-[11px]">${reasonsList}</ul>
                            </div>
                        `;
                    } else {
                        qcBanner.innerHTML = `
                            <div class="rounded-lg border px-3 py-2 text-xs bg-emerald-50 border-emerald-200 text-emerald-800 flex items-center gap-2">
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                                <span><strong>Đạt chuẩn QC:</strong> Giao đủ số lượng đặt và tỷ lệ hao hụt nằm trong ngưỡng cho phép (&le; ${qc.threshold_percent || 5}%).</span>
                            </div>
                        `;
                    }
                    qcBanner.classList.remove('hidden');
                } else {
                    qcBanner.innerHTML = '';
                    qcBanner.classList.add('hidden');
                }
            }
        }

        function renderDetailNotes(po) {
            const box = document.getElementById('detail-po-notes-box');
            const approvalReq = po.approval_request || null;
            const blocks = [];

            if (po.note) {
                blocks.push(`
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700">
                        <span class="font-semibold text-slate-800">Ghi chú lệnh nhập:</span> ${escapeHtml(po.note)}
                    </div>
                `);
            }

            if (approvalReq && approvalReq.note && approvalReq.note !== po.note) {
                const isRejected = approvalReq.status === 'rejected';
                const boxClass = isRejected
                    ? 'bg-rose-50 border-rose-200 text-rose-900'
                    : 'bg-blue-50 border-blue-200 text-blue-900';
                const label = isRejected ? 'Lý do từ chối / hủy:' : 'Ghi chú phê duyệt:';

                blocks.push(`
                    <div class="p-3 rounded-xl border text-xs ${boxClass}">
                        <span class="font-semibold">${label}</span> ${escapeHtml(approvalReq.note)}
                    </div>
                `);
            }

            if (blocks.length > 0) {
                box.innerHTML = blocks.join('');
                box.classList.remove('hidden');
            } else {
                box.innerHTML = '';
                box.classList.add('hidden');
            }
        }

        function renderProcessTimeline(po) {
            const timeline = po.process_timeline || [];
            const container = document.getElementById('detail-po-timeline');
            const countEl = document.getElementById('detail-po-timeline-count');

            countEl.textContent = `${timeline.length} mốc`;

            if (timeline.length === 0) {
                container.innerHTML = `<div class="text-xs text-slate-400 italic py-2">Chưa có nhật ký xử lý cho lệnh nhập này.</div>`;
                return;
            }

            const toneDot = {
                indigo: 'bg-indigo-600 ring-indigo-100',
                amber: 'bg-amber-500 ring-amber-100',
                blue: 'bg-blue-600 ring-blue-100',
                emerald: 'bg-emerald-600 ring-emerald-100',
                rose: 'bg-rose-600 ring-rose-100',
                slate: 'bg-slate-500 ring-slate-100',
            };

            const tonePill = {
                indigo: 'bg-indigo-50 text-indigo-700 border-indigo-200',
                amber: 'bg-amber-50 text-amber-700 border-amber-200',
                blue: 'bg-blue-50 text-blue-700 border-blue-200',
                emerald: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                rose: 'bg-rose-50 text-rose-700 border-rose-200',
                slate: 'bg-slate-100 text-slate-700 border-slate-200',
            };

            container.innerHTML = timeline.map((ev, index) => {
                const isLast = index === timeline.length - 1;
                const dotClass = toneDot[ev.tone] || toneDot.slate;
                const pillClass = tonePill[ev.tone] || tonePill.slate;
                const detailsHtml = (ev.details || []).length > 0
                    ? `<div class="flex flex-wrap gap-1.5 mt-2">${ev.details.map(d => `<span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px]">${escapeHtml(d)}</span>`).join('')}</div>`
                    : '';
                const noteHtml = ev.note
                    ? `<div class="mt-2 px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-700"><span class="font-semibold text-slate-800">Ghi chú:</span> ${escapeHtml(ev.note)}</div>`
                    : '';

                return `
                    <div class="relative flex gap-3.5">
                        ${!isLast ? '<div class="absolute left-[9px] top-5 bottom-[-14px] w-0.5 bg-slate-200"></div>' : ''}
                        <div class="relative z-10 mt-1 w-5 h-5 rounded-full ring-4 flex items-center justify-center shrink-0 ${dotClass}">
                            <span class="w-1.5 h-1.5 rounded-full bg-white"></span>
                        </div>
                        <div class="flex-1 pb-1 min-w-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-bold text-slate-900">${escapeHtml(ev.title)}</span>
                                    ${ev.status_transition ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border ${pillClass}">${escapeHtml(ev.status_transition)}</span>` : ''}
                                </div>
                                <span class="text-[11px] text-slate-400 font-mono">${formatDate(ev.timestamp) || '-'}</span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                Người thực hiện: <strong class="text-slate-700 font-semibold">${escapeHtml(ev.actor_name || 'Hệ thống')}</strong>
                            </div>
                            ${noteHtml}
                            ${detailsHtml}
                        </div>
                    </div>
                `;
            }).join('');
        }

        function renderDetailItems(po) {
            const tbody = document.getElementById('detail-po-items-body');
            const isReceived = po.status === 'received';
            let hasAnyLoss = false;
            let totalLossQty = 0;
            let totalNetQty = 0;
            let totalLossValue = 0;

            tbody.innerHTML = (po.items || []).map(item => {
                const ordered = parseFloat(item.quantity) || 0;
                const received = parseFloat(item.received_qty) || 0;
                const lossQty = parseFloat(item.loss_qty) || 0;
                const netQty = item.net_received_qty !== undefined && item.net_received_qty !== null
                    ? parseFloat(item.net_received_qty)
                    : Math.max(0, received - lossQty);
                const lossRate = parseFloat(item.loss_rate) || (received > 0 ? (lossQty / received) * 100 : 0);
                const unitPrice = parseFloat(item.unit_price) || 0;
                const effectiveUnitCost = parseFloat(item.effective_unit_cost) || (netQty > 0 ? (received * unitPrice) / netQty : unitPrice);

                if (lossQty > 0) {
                    hasAnyLoss = true;
                    totalLossQty += lossQty;
                    totalLossValue += (lossQty * unitPrice);
                }
                if (isReceived || received > 0) {
                    totalNetQty += netQty;
                }

                let receivedCell = `<span class="font-semibold text-slate-400">-</span>`;
                let lossCell = `<span class="text-slate-400">-</span>`;
                let netCell = `<span class="font-semibold text-slate-400">-</span>`;

                if (isReceived) {
                    const diff = received - ordered;
                    if (Math.abs(diff) < 0.0001) {
                        receivedCell = `<span class="font-semibold text-emerald-600">${formatQty(received)}</span> <span class="text-[10px] text-emerald-600">(Đủ)</span>`;
                    } else if (diff < 0) {
                        receivedCell = `<span class="font-semibold text-amber-600">${formatQty(received)}</span> <span class="text-[10px] text-amber-600">(Thiếu ${formatQty(Math.abs(diff))})</span>`;
                    } else {
                        receivedCell = `<span class="font-semibold text-blue-600">${formatQty(received)}</span> <span class="text-[10px] text-blue-600">(Dư +${formatQty(diff)})</span>`;
                    }

                    if (lossQty > 0) {
                        lossCell = `
                            <div class="font-semibold text-amber-700">${formatQty(lossQty)}</div>
                            <div class="text-[10px] text-amber-600">-${lossRate.toFixed(1)}%</div>
                            ${item.loss_note ? `<div class="text-[10px] text-slate-500 italic truncate max-w-[120px] ml-auto" title="${escapeHtml(item.loss_note)}">${escapeHtml(item.loss_note)}</div>` : ''}
                        `;
                        netCell = `<span class="font-bold text-emerald-700">${formatQty(netQty)}</span>`;
                    } else {
                        lossCell = `<span class="text-slate-400">0</span>`;
                        netCell = `<span class="font-semibold text-emerald-700">${formatQty(netQty)}</span>`;
                    }
                } else if (received > 0) {
                    receivedCell = `<span class="font-semibold text-emerald-600">${formatQty(received)}</span>`;
                    netCell = `<span class="font-semibold text-emerald-600">${formatQty(netQty)}</span>`;
                }

                const priceHtml = (isReceived && lossQty > 0 && Math.abs(effectiveUnitCost - unitPrice) > 0.01)
                    ? `<div>${new Intl.NumberFormat('vi-VN').format(unitPrice)} đ</div><div class="text-[10px] text-amber-700 font-medium" title="Giá vốn thực tế sau khi tính hao hụt">Thực: ${new Intl.NumberFormat('vi-VN').format(Math.round(effectiveUnitCost))} đ</div>`
                    : `${new Intl.NumberFormat('vi-VN').format(unitPrice)} đ`;

                const batchInfo = (item.batch_no || item.expiry_date)
                    ? `<div class="text-[11px] text-slate-700 font-mono">${escapeHtml(item.batch_no || 'Tự sinh')}</div><div class="text-[10px] text-slate-400">HSD: ${escapeHtml(item.expiry_date || '-')}</div>`
                    : `<span class="text-slate-400 text-[11px]">-</span>`;

                return `
                    <tr>
                        <td class="py-2.5 px-3">
                            <span class="font-bold text-slate-800">${escapeHtml(item.ingredient_sku || '')}</span> - ${escapeHtml(item.ingredient_name || '')}
                        </td>
                        <td class="py-2.5 px-3 text-right text-slate-500">${escapeHtml(item.base_uom || '')}</td>
                        <td class="py-2.5 px-3 text-right font-medium">${formatQty(ordered)}</td>
                        <td class="py-2.5 px-3 text-right">${receivedCell}</td>
                        <td class="py-2.5 px-3 text-right">${lossCell}</td>
                        <td class="py-2.5 px-3 text-right">${netCell}</td>
                        <td class="py-2.5 px-3 text-right">${priceHtml}</td>
                        <td class="py-2.5 px-3 text-right font-semibold text-slate-900">${new Intl.NumberFormat('vi-VN').format(item.subtotal || 0)} đ</td>
                        <td class="py-2.5 px-3">${batchInfo}</td>
                    </tr>
                `;
            }).join('');

            const lossSummaryRow = document.getElementById('detail-po-loss-summary-row');
            if (isReceived && hasAnyLoss) {
                document.getElementById('detail-po-total-loss').textContent = formatQty(totalLossQty);
                document.getElementById('detail-po-total-net').textContent = formatQty(totalNetQty);
                document.getElementById('detail-po-total-loss-value').textContent = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(Math.round(totalLossValue));
                lossSummaryRow.classList.remove('hidden');
            } else {
                lossSummaryRow.classList.add('hidden');
            }

            const totalFormatted = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(po.total_amount || 0);
            document.getElementById('detail-po-total').textContent = totalFormatted;
        }

        function formatQty(val) {
            const num = parseFloat(val);
            if (Number.isNaN(num)) return '0';
            return Number(num.toFixed(3)).toString();
        }

        function renderDetailBatches(batches) {
            const section = document.getElementById('detail-po-batches-section');
            const tbody = document.getElementById('detail-po-batches-body');

            if (!batches || batches.length === 0) {
                section.classList.add('hidden');
                tbody.innerHTML = '';
                return;
            }

            tbody.innerHTML = batches.map(b => `
                <tr>
                    <td class="py-2 px-3 font-mono font-semibold text-emerald-800">${escapeHtml(b.batch_code)}</td>
                    <td class="py-2 px-3">
                        <span class="font-semibold text-slate-800">${escapeHtml(b.ingredient_sku || '')}</span> - ${escapeHtml(b.ingredient_name || '')}
                    </td>
                    <td class="py-2 px-3 text-right font-medium">${b.initial_quantity} ${escapeHtml(b.base_uom || '')}</td>
                    <td class="py-2 px-3 text-right font-semibold text-slate-900">${b.current_quantity} ${escapeHtml(b.base_uom || '')}</td>
                    <td class="py-2 px-3 font-mono text-slate-700">${escapeHtml(b.expiry_date || '-')}</td>
                    <td class="py-2 px-3 text-center">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">${escapeHtml(b.quality_status || 'Tốt')}</span>
                    </td>
                </tr>
            `).join('');

            section.classList.remove('hidden');
        }

        function renderDetailActions(po) {
            const container = document.getElementById('detail-po-actions');
            const poNo = escapeHtml(po.po_no || '');
            const buttons = [];

            if (po.status === 'draft') {
                if (PO_AUTH.canCreate) {
                    buttons.push(`<button type="button" onclick="submitPo(${po.id}, true, '${poNo}')" class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold shadow-2xs">Gửi phê duyệt</button>`);
                    buttons.push(`<button type="button" onclick="cancelPo(${po.id}, true, '${poNo}')" class="px-3.5 py-2 border border-rose-300 text-rose-700 hover:bg-rose-50 rounded-lg text-xs font-semibold">Hủy đơn</button>`);
                } else {
                    buttons.push(`<span class="text-xs text-slate-400 italic">Bạn chỉ có quyền xem đơn nháp này.</span>`);
                }
            } else if (po.status === 'pending_approval') {
                if (PO_AUTH.canApprove) {
                    buttons.push(`<input type="text" id="detail-approval-note" placeholder="Ghi chú duyệt hoặc lý do từ chối..." class="w-56 sm:w-64 px-3 py-1.5 text-xs rounded-lg border border-slate-300 bg-white focus:outline-none focus:border-indigo-600">`);
                    if (canUserApprovePo(po)) {
                        buttons.push(`<button type="button" onclick="approvePoFromDetail(${po.id})" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-2xs">Phê duyệt</button>`);
                    } else {
                        buttons.push(`<button type="button" disabled class="px-3.5 py-2 bg-slate-200 text-slate-500 rounded-lg text-xs font-semibold cursor-not-allowed" title="Nguyên tắc Maker–Checker: người lập đơn không tự duyệt đơn mình">Chờ quản lý khác duyệt</button>`);
                    }
                    buttons.push(`<button type="button" onclick="rejectPoFromDetail(${po.id})" class="px-3.5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-xs font-semibold shadow-2xs">Trả lại sửa</button>`);
                }
                if (PO_AUTH.canCreate) {
                    buttons.push(`<button type="button" onclick="cancelPo(${po.id}, true, '${poNo}')" class="px-3 py-2 border border-rose-300 text-rose-700 hover:bg-rose-50 rounded-lg text-xs font-semibold">Hủy</button>`);
                }
                if (!PO_AUTH.canApprove && !PO_AUTH.canCreate) {
                    buttons.push(`<span class="text-xs text-slate-400 italic">Đang chờ Quản lý chi nhánh / Admin phê duyệt.</span>`);
                }
            } else if (po.status === 'approved') {
                if (PO_AUTH.canReceive) {
                    buttons.push(`<button type="button" onclick="openReceivePoModal(${po.id})" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-2xs">Kiểm nhận &amp; Nhập kho</button>`);
                }
                if (PO_AUTH.canCreate) {
                    buttons.push(`<button type="button" onclick="cancelPo(${po.id}, true, '${poNo}')" class="px-3 py-2 border border-rose-300 text-rose-700 hover:bg-rose-50 rounded-lg text-xs font-semibold">Hủy đơn</button>`);
                }
            }

            container.innerHTML = buttons.join('');
        }

        function closeDetailPoModal() {
            document.getElementById('modal-detail-po').classList.add('hidden');
            currentViewingPo = null;
        }

        function isDetailModalOpenFor(id) {
            const modal = document.getElementById('modal-detail-po');
            return modal && !modal.classList.contains('hidden') && currentViewingPo && Number(currentViewingPo.id) === Number(id);
        }

        // 5. MODAL & HÀNH ĐỘNG DUYỆT / HỦY / GỬI DUYỆT (THAY THẾ confirm()/prompt())
        function openPoActionModal(config) {
            pendingPoAction = config;
            document.getElementById('po-action-modal-title').textContent = config.title;
            document.getElementById('po-action-modal-subtitle').textContent = config.poNo ? `Đơn nhập hàng: ${config.poNo}` : '';
            document.getElementById('po-action-modal-desc').textContent = config.desc || '';

            const noteGroup = document.getElementById('po-action-note-group');
            const noteInput = document.getElementById('po-action-note-input');
            const noteLabel = document.getElementById('po-action-note-label');
            const noteReq = document.getElementById('po-action-note-required');
            const noteErr = document.getElementById('po-action-note-error');

            noteErr.classList.add('hidden');
            noteErr.textContent = '';
            noteInput.value = config.initialNote || '';

            if (config.showNote) {
                noteGroup.classList.remove('hidden');
                noteLabel.textContent = config.noteLabel || 'Ghi chú / Lý do';
                noteInput.placeholder = config.notePlaceholder || 'Nhập lý do chi tiết...';
                noteReq.classList.toggle('hidden', !config.requireNote);
            } else {
                noteGroup.classList.add('hidden');
            }

            const btn = document.getElementById('po-action-confirm-btn');
            btn.textContent = config.confirmText || 'Xác nhận';
            btn.disabled = false;
            const toneMap = {
                indigo: 'bg-indigo-600 hover:bg-indigo-700',
                emerald: 'bg-emerald-600 hover:bg-emerald-700',
                amber: 'bg-amber-500 hover:bg-amber-600',
                rose: 'bg-rose-600 hover:bg-rose-700',
            };
            btn.className = `px-4 py-2 rounded-lg text-xs font-semibold text-white shadow-2xs ${toneMap[config.tone] || toneMap.indigo}`;

            document.getElementById('modal-po-action-confirm').classList.remove('hidden');
            if (config.showNote) {
                setTimeout(() => noteInput.focus(), 50);
            }
        }

        function closePoActionModal() {
            document.getElementById('modal-po-action-confirm').classList.add('hidden');
            pendingPoAction = null;
        }

        async function handlePoActionConfirmSubmit(event) {
            event.preventDefault();
            if (!pendingPoAction) return;

            const noteInput = document.getElementById('po-action-note-input');
            const noteErr = document.getElementById('po-action-note-error');
            const note = pendingPoAction.showNote ? noteInput.value.trim() : null;

            if (pendingPoAction.requireNote && (!note || note.length < 5)) {
                noteErr.textContent = 'Vui lòng nhập lý do tối thiểu 5 ký tự.';
                noteErr.classList.remove('hidden');
                noteInput.focus();
                return;
            }

            const action = pendingPoAction;
            const btn = document.getElementById('po-action-confirm-btn');
            btn.disabled = true;

            try {
                await executePoActionRequest(action.url, action.id, action.fromDetail, action.showNote ? { note: note || null } : null, action.successMessage, action.toastType);
                closePoActionModal();
            } finally {
                btn.disabled = false;
            }
        }

        async function executePoActionRequest(url, id, fromDetail, bodyPayload, successMessage, toastType = 'success') {
            try {
                const options = {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                };
                if (bodyPayload !== null) {
                    options.headers['Content-Type'] = 'application/json';
                    options.body = JSON.stringify(bodyPayload);
                }

                const res = await fetch(url, options);
                const data = await res.json();
                if (res.ok) {
                    notifyToast(successMessage, toastType);
                    loadPurchaseOrders(currentPoPage);
                    if ((fromDetail || isDetailModalOpenFor(id)) && data.data) {
                        renderPoDetailModal(data.data);
                    }
                } else {
                    const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
                    notifyToast(firstErr || data.message || 'Thao tác không thành công', 'error');
                }
            } catch (e) {
                notifyToast('Lỗi kết nối máy chủ', 'error');
            }
        }

        function submitPo(id, fromDetail = false, poNo = '') {
            openPoActionModal({
                id,
                poNo: poNo || currentViewingPo?.po_no || `#${id}`,
                fromDetail,
                url: `/api/v1/inventory/purchase-orders/${id}/submit`,
                title: 'Gửi đơn nhập hàng đi phê duyệt',
                desc: 'Sau khi gửi, đơn sẽ chuyển sang trạng thái Chờ duyệt và thông tin sẽ tạm khóa chỉnh sửa cho tới khi quản lý xử lý.',
                showNote: false,
                requireNote: false,
                confirmText: 'Gửi phê duyệt',
                tone: 'indigo',
                successMessage: 'Đã gửi phê duyệt đơn hàng thành công',
                toastType: 'success',
            });
        }

        function approvePo(id, note = null, fromDetail = false, poNo = '') {
            if (fromDetail) {
                executePoActionRequest(
                    `/api/v1/inventory/purchase-orders/${id}/approve`,
                    id,
                    true,
                    { note: note || null },
                    'Đã phê duyệt đơn hàng thành công!',
                    'success'
                );
                return;
            }
            openPoActionModal({
                id,
                poNo: poNo || currentViewingPo?.po_no || `#${id}`,
                fromDetail: false,
                url: `/api/v1/inventory/purchase-orders/${id}/approve`,
                title: 'Phê duyệt đơn nhập hàng',
                desc: 'Xác nhận phê duyệt ngân sách để bộ phận kho có thể tiếp nhận và nhập kho hàng hóa.',
                showNote: true,
                requireNote: false,
                noteLabel: 'Ghi chú phê duyệt (không bắt buộc)',
                notePlaceholder: 'Ví dụ: Đã duyệt theo hạn mức tuần...',
                confirmText: 'Xác nhận phê duyệt',
                tone: 'emerald',
                successMessage: 'Đã phê duyệt đơn hàng thành công!',
                toastType: 'success',
            });
        }

        function approvePoFromDetail(id) {
            const noteInput = document.getElementById('detail-approval-note');
            const note = noteInput ? noteInput.value.trim() : '';
            approvePo(id, note || null, true);
        }

        function rejectPo(id, providedNote = null, fromDetail = false, poNo = '') {
            if (fromDetail) {
                if (!providedNote || providedNote.length < 5) {
                    notifyToast('Vui lòng nhập lý do từ chối tối thiểu 5 ký tự vào ô ghi chú.', 'warning');
                    document.getElementById('detail-approval-note')?.focus();
                    return;
                }
                executePoActionRequest(
                    `/api/v1/inventory/purchase-orders/${id}/reject`,
                    id,
                    true,
                    { note: providedNote },
                    'Đã từ chối đơn hàng và chuyển về bản nháp',
                    'info'
                );
                return;
            }
            openPoActionModal({
                id,
                poNo: poNo || currentViewingPo?.po_no || `#${id}`,
                fromDetail: false,
                url: `/api/v1/inventory/purchase-orders/${id}/reject`,
                title: 'Từ chối / Trả lại đơn chỉnh sửa',
                desc: 'Đơn hàng sẽ quay về trạng thái Bản nháp kèm lý do để người lập chỉnh sửa và gửi duyệt lại.',
                showNote: true,
                requireNote: true,
                noteLabel: 'Lý do từ chối / yêu cầu chỉnh sửa',
                notePlaceholder: 'Nhập rõ nội dung cần chỉnh sửa (tối thiểu 5 ký tự)...',
                confirmText: 'Trả lại chỉnh sửa',
                tone: 'amber',
                successMessage: 'Đã từ chối đơn hàng và chuyển về bản nháp',
                toastType: 'info',
            });
        }

        function rejectPoFromDetail(id) {
            const noteInput = document.getElementById('detail-approval-note');
            const note = noteInput ? noteInput.value.trim() : '';
            rejectPo(id, note, true);
        }

        function cancelPo(id, fromDetail = false, poNo = '') {
            openPoActionModal({
                id,
                poNo: poNo || currentViewingPo?.po_no || `#${id}`,
                fromDetail,
                url: `/api/v1/inventory/purchase-orders/${id}/cancel`,
                title: 'Hủy đơn nhập hàng',
                desc: 'Đơn hàng bị hủy sẽ dừng toàn bộ quy trình duyệt và không thể nhập kho. Lý do hủy sẽ được lưu vào nhật ký kiểm soát.',
                showNote: true,
                requireNote: true,
                noteLabel: 'Lý do hủy đơn',
                notePlaceholder: 'Ví dụ: NCC hết hàng đột xuất, lập nhầm chi nhánh...',
                confirmText: 'Xác nhận hủy đơn',
                tone: 'rose',
                successMessage: 'Đã hủy đơn hàng',
                toastType: 'info',
            });
        }

        // 6. NHẬN HÀNG VÀO KHO (GOODS RECEIPT)
        async function openReceivePoModal(id) {
            try {
                const res = await fetch(`/api/v1/inventory/purchase-orders/${id}`);
                if (!res.ok) throw new Error('Lỗi tải PO');

                const data = await res.json();
                const po = data.data;

                document.getElementById('receive-po-id').value = po.id;
                document.getElementById('receive-po-subheading').textContent = `Đơn số: ${po.po_no} - Nhà cung cấp: ${po.supplier_name}`;

                const tbody = document.getElementById('receive-po-items-body');
                const defaultExp = new Date();
                defaultExp.setDate(defaultExp.getDate() + 30);
                const defaultExpStr = defaultExp.toISOString().split('T')[0];

                tbody.innerHTML = (po.items || []).map(item => `
                    <tr data-ingredient-id="${item.ingredient_id}" data-uom="${escapeHtml(item.base_uom || '')}">
                        <td class="py-2.5 px-3 align-top">
                            <span class="font-bold text-slate-800">${escapeHtml(item.ingredient_sku || '')}</span> - ${escapeHtml(item.ingredient_name || '')}
                            <div class="text-[10px] text-slate-400">ĐVT: ${escapeHtml(item.base_uom || '')}</div>
                            <input type="text" placeholder="Ghi chú hao hụt (tùy chọn)..." class="recv-item-loss-note hidden mt-1.5 w-full px-2 py-1 text-[11px] rounded border border-amber-300 bg-amber-50/40 focus:outline-none focus:ring-1 focus:ring-amber-500">
                        </td>
                        <td class="py-2.5 px-3 text-right font-medium text-slate-700 align-top pt-4">${formatQty(item.quantity)}</td>
                        <td class="py-2.5 px-3 align-top">
                            <input type="number" step="0.001" min="0" value="${item.quantity}" required oninput="recalculateReceiveRow(this)" class="recv-item-qty w-full px-2 py-1.5 text-xs text-right rounded border border-emerald-300 focus:outline-none focus:ring-1 focus:ring-emerald-500 font-mono">
                        </td>
                        <td class="py-2.5 px-3 align-top">
                            <input type="number" step="0.001" min="0" value="0" oninput="recalculateReceiveRow(this)" class="recv-item-loss w-full px-2 py-1.5 text-xs text-right rounded border border-amber-300 focus:outline-none focus:ring-1 focus:ring-amber-500 font-mono" title="Ví dụ: nhập 5kg, hao hụt 0.5kg">
                            <div class="recv-loss-rate text-[10px] text-right text-slate-400 mt-1">0%</div>
                        </td>
                        <td class="py-2.5 px-3 text-right align-top pt-3.5">
                            <div class="recv-net-qty font-bold text-emerald-700 font-mono">${formatQty(item.quantity)}</div>
                            <div class="text-[10px] text-slate-400">${escapeHtml(item.base_uom || '')}</div>
                        </td>
                        <td class="py-2.5 px-3 align-top">
                            <input type="number" step="100" min="0" value="${item.unit_price}" required oninput="recalculateReceiveRow(this)" class="recv-item-price w-full px-2 py-1.5 text-xs text-right rounded border border-slate-300 focus:outline-none focus:ring-1 focus:ring-emerald-500 font-mono">
                            <div class="recv-effective-cost text-[10px] text-right text-amber-700 mt-1 hidden"></div>
                        </td>
                        <td class="py-2.5 px-3 align-top">
                            <input type="text" placeholder="Tự sinh nếu trống" value="${escapeHtml(item.batch_no || '')}" class="recv-item-batch w-full px-2 py-1.5 text-xs rounded border border-slate-300 focus:outline-none focus:ring-1 focus:ring-emerald-500 font-mono">
                        </td>
                        <td class="py-2.5 px-3 align-top">
                            <input type="date" value="${item.expiry_date || defaultExpStr}" required class="recv-item-expiry w-full px-2 py-1.5 text-xs rounded border border-emerald-300 focus:outline-none focus:ring-1 focus:ring-emerald-500 font-mono">
                        </td>
                    </tr>
                `).join('');

                document.getElementById('modal-receive-po').classList.remove('hidden');
            } catch (e) {
                notifyToast('Lỗi khi mở modal nhận hàng', 'error');
            }
        }

        function recalculateReceiveRow(input) {
            const tr = input.closest('tr');
            const receivedQty = parseFloat(tr.querySelector('.recv-item-qty').value) || 0;
            const lossInput = tr.querySelector('.recv-item-loss');
            const lossQty = parseFloat(lossInput.value) || 0;
            const unitPrice = parseFloat(tr.querySelector('.recv-item-price').value) || 0;
            const netEl = tr.querySelector('.recv-net-qty');
            const rateEl = tr.querySelector('.recv-loss-rate');
            const effectiveEl = tr.querySelector('.recv-effective-cost');
            const noteInput = tr.querySelector('.recv-item-loss-note');

            if (lossQty > receivedQty + 0.0001) {
                lossInput.classList.add('border-rose-500', 'bg-rose-50');
                lossInput.classList.remove('border-amber-300');
                netEl.textContent = 'Lỗi!';
                netEl.classList.remove('text-emerald-700');
                netEl.classList.add('text-rose-600');
                rateEl.textContent = 'Vượt SL nhận';
                rateEl.classList.add('text-rose-600');
                effectiveEl.classList.add('hidden');
                noteInput.classList.remove('hidden');
                return;
            }

            lossInput.classList.remove('border-rose-500', 'bg-rose-50');
            lossInput.classList.add('border-amber-300');
            netEl.classList.remove('text-rose-600');
            netEl.classList.add('text-emerald-700');
            rateEl.classList.remove('text-rose-600');

            const netQty = Math.max(0, receivedQty - lossQty);
            const lossRate = receivedQty > 0 ? (lossQty / receivedQty) * 100 : 0;

            netEl.textContent = formatQty(netQty);
            rateEl.textContent = lossQty > 0 ? `-${lossRate.toFixed(1)}%` : '0%';
            rateEl.classList.toggle('text-amber-700', lossQty > 0);
            rateEl.classList.toggle('text-slate-400', lossQty <= 0);

            if (lossQty > 0) {
                noteInput.classList.remove('hidden');
                if (netQty > 0 && unitPrice > 0) {
                    const effectiveCost = Math.round((receivedQty * unitPrice) / netQty);
                    effectiveEl.textContent = `Thực: ${new Intl.NumberFormat('vi-VN').format(effectiveCost)} đ`;
                    effectiveEl.classList.remove('hidden');
                } else {
                    effectiveEl.classList.add('hidden');
                }
            } else {
                noteInput.classList.add('hidden');
                effectiveEl.classList.add('hidden');
            }
        }

        function closeReceivePoModal() {
            document.getElementById('modal-receive-po').classList.add('hidden');
        }

        async function submitReceivePo(event) {
            event.preventDefault();
            const btn = document.getElementById('btn-submit-receive-po');

            const poId = document.getElementById('receive-po-id').value;
            const items = [];
            let validationError = null;

            document.querySelectorAll('#receive-po-items-body tr').forEach(tr => {
                const ingId = tr.dataset.ingredientId;
                const qty = parseFloat(tr.querySelector('.recv-item-qty').value) || 0;
                const lossQty = parseFloat(tr.querySelector('.recv-item-loss')?.value) || 0;
                const lossNote = tr.querySelector('.recv-item-loss-note')?.value?.trim() || null;
                const price = parseFloat(tr.querySelector('.recv-item-price').value) || 0;
                const batch = tr.querySelector('.recv-item-batch')?.value;
                const expiry = tr.querySelector('.recv-item-expiry')?.value;

                if (lossQty < 0) {
                    validationError = 'Số lượng hao hụt không được âm.';
                    return;
                }
                if (lossQty > qty + 0.0001) {
                    validationError = 'Số lượng hao hụt không được lớn hơn số lượng nhận từ NCC.';
                    return;
                }

                items.push({
                    ingredient_id: parseInt(ingId),
                    received_qty: qty,
                    loss_qty: lossQty,
                    loss_note: lossQty > 0 ? lossNote : null,
                    unit_price: price,
                    batch_no: batch ? batch.trim() : null,
                    expiry_date: expiry || null
                });
            });

            if (validationError) {
                notifyToast(validationError, 'error');
                return;
            }

            btn.disabled = true;
            btn.textContent = 'Đang ghi sổ kho...';

            try {
                const res = await fetch(`/api/v1/inventory/purchase-orders/${poId}/receive`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ items: items })
                });

                const data = await res.json();
                if (res.ok) {
                    notifyToast('Đã nhập hàng vào kho và tính lại giá vốn thành công!', 'success');
                    closeReceivePoModal();
                    loadPurchaseOrders(currentPoPage);
                    if (isDetailModalOpenFor(poId) && data.data) {
                        renderPoDetailModal(data.data);
                    }
                } else {
                    notifyToast(data.message || 'Lỗi khi nhận hàng', 'error');
                }
            } catch (e) {
                notifyToast('Lỗi kết nối máy chủ', 'error');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Xác Nhận Nhập Kho';
            }
        }

        function escapeHtml(value) {
            if (value === null || value === undefined) return '';
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function formatDate(dateStr) {
            if (!dateStr) return '';
            const d = new Date(dateStr);
            if (Number.isNaN(d.getTime())) return '';
            return d.toLocaleDateString('vi-VN') + ' ' + d.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
        }

        function notifyToast(msg, type = 'info') {
            if (window.toast) {
                window.toast(msg, type);
            } else {
                alert(msg);
            }
        }
    </script>
@endsection
