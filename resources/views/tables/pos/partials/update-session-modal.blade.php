<div data-modal="update-session" class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto bg-slate-950/40 p-4 backdrop-blur-sm" role="dialog" aria-modal="true">
    <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-700 bg-slate-900 px-5 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-emerald-300">Cập nhật thông tin</p>
                <h2 data-update-title class="mt-1 text-lg font-semibold text-white">Cập nhật phiên</h2>
            </div>
            <button type="button" data-modal-close class="rounded-lg p-2 text-slate-300 hover:bg-slate-800 hover:text-white" aria-label="Đóng">×</button>
        </div>
        <form data-update-session-form class="space-y-4 px-5 py-5">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-slate-900">Số lượng khách</span>
                    <span data-update-capacity class="text-xs font-medium text-slate-500">Tiêu chuẩn: 4 ghế</span>
                </div>
                <div class="mt-2 grid grid-cols-[44px_minmax(0,1fr)_44px] items-stretch gap-2">
                    <button type="button" data-update-guest-minus class="flex h-12 items-center justify-center rounded-xl border border-slate-200 bg-white text-xl font-medium text-slate-700 hover:bg-slate-50" aria-label="Giảm số khách">−</button>
                    <input name="guest_count" type="number" min="1" max="32767" required class="h-12 w-full rounded-xl border-2 border-blue-500 text-center text-lg font-bold text-slate-950 outline-none" aria-label="Số lượng khách">
                    <button type="button" data-update-guest-plus class="flex h-12 items-center justify-center rounded-xl border border-slate-200 bg-white text-xl font-medium text-slate-700 hover:bg-slate-50" aria-label="Tăng số khách">+</button>
                </div>
                <div class="mt-2 grid grid-cols-5 gap-1.5">
                    @foreach ([1, 2, 4, 6, 8] as $guestCount)
                        <button type="button" data-update-guest-preset="{{ $guestCount }}" class="rounded-lg border border-slate-200 bg-white px-1 py-2 text-xs font-semibold text-slate-700 transition hover:border-blue-400 hover:bg-blue-50">{{ $guestCount }} khách</button>
                    @endforeach
                </div>
                <p data-update-overcapacity class="mt-2 hidden rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium leading-5 text-amber-800"></p>
            </div>
            <label class="block text-sm font-medium text-slate-700">Nhân viên phụ trách
                <select name="opened_by" data-update-employee required class="mt-1.5 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5"></select>
            </label>
            <div>
                <label class="block text-sm font-medium text-slate-700" for="update-session-note">Ghi chú phiên</label>
                <textarea id="update-session-note" name="note" rows="2" maxlength="255" class="mt-1.5 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5" placeholder="Khách quen, ưu tiên ra món…"></textarea>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach (['Ghế trẻ em', 'Sinh nhật', 'Ít cay', 'Ưu tiên ra món'] as $note)
                        <button type="button" data-update-note-chip="{{ $note }}" class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">+ {{ $note }}</button>
                    @endforeach
                </div>
            </div>
            <p data-update-error class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm text-rose-700"></p>
            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700">Hủy</button>
                <button type="submit" data-update-submit class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:bg-slate-300">Lưu phiên</button>
            </div>
        </form>
    </div>
</div>
