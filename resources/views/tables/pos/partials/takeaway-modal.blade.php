{{-- Tạo đơn mang về: thông tin khách đều không bắt buộc, chỉ để gọi đúng người khi món xong. --}}
<div data-modal="takeaway" class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto bg-slate-950/40 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="takeaway-title">
    <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-900/20">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-orange-700">Khách mua mang đi</p>
                <h2 id="takeaway-title" class="mt-1 text-lg font-semibold text-slate-900">Tạo đơn mang về</h2>
            </div>
            <button type="button" data-modal-close class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Đóng hộp thoại">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 6 12 12M18 6 6 18" /></svg>
            </button>
        </div>

        <form data-takeaway-form class="space-y-4 px-5 py-5">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium text-slate-700" for="takeaway-name">Tên khách</label>
                    <input id="takeaway-name" name="customer_name" type="text" maxlength="150" autocomplete="off" placeholder="VD: Anh Nam" class="mt-1.5 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-orange-500 focus:ring-4 focus:ring-orange-500/10">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700" for="takeaway-phone">Số điện thoại</label>
                    <input id="takeaway-phone" name="customer_phone" type="tel" maxlength="20" autocomplete="off" inputmode="tel" placeholder="VD: 0912 345 678" class="mt-1.5 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-orange-500 focus:ring-4 focus:ring-orange-500/10">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700" for="takeaway-note">Ghi chú (tùy chọn)</label>
                <input id="takeaway-note" name="note" type="text" maxlength="255" autocomplete="off" placeholder="VD: Lấy lúc 12h, không hành…" class="mt-1.5 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-orange-500 focus:ring-4 focus:ring-orange-500/10">
            </div>
            <p class="rounded-lg bg-slate-50 px-3 py-2 text-xs leading-5 text-slate-500">Có thể bỏ trống: hệ thống tự cấp <strong>số gọi khách</strong> cho đơn (001, 002…) để gọi khi món xong.</p>

            <p data-takeaway-error class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm text-rose-700" role="alert"></p>

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Để sau</button>
                <button type="submit" data-takeaway-submit class="rounded-xl bg-orange-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-orange-700 disabled:cursor-wait disabled:opacity-60">Tạo đơn & chọn món</button>
            </div>
        </form>
    </div>
</div>
