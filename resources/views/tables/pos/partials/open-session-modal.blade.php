<div data-modal="open-session" class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto bg-slate-950/40 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="open-session-title">
    <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-900/20">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Bắt đầu phục vụ</p>
                <h2 id="open-session-title" data-open-title class="mt-1 text-lg font-semibold text-slate-900">Mở bàn</h2>
            </div>
            <button type="button" data-modal-close class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Đóng hộp thoại">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 6 12 12M18 6 6 18" /></svg>
            </button>
        </div>

        <form data-open-session-form class="space-y-4 px-5 py-5">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-slate-900">Số lượng khách</span>
                    <span data-open-capacity class="text-xs font-medium text-slate-500">Tiêu chuẩn: 4 ghế</span>
                </div>
                <div class="mt-2 grid grid-cols-[44px_minmax(0,1fr)_44px] items-stretch gap-2">
                    <button type="button" data-open-guest-minus class="flex h-12 items-center justify-center rounded-xl border border-slate-200 bg-white text-xl font-medium text-slate-700 transition hover:bg-slate-50" aria-label="Giảm số khách">−</button>
                    <input name="guest_count" type="number" min="1" max="32767" value="2" required class="h-12 w-full rounded-xl border-2 border-emerald-500 text-center text-lg font-bold text-slate-950 outline-none" aria-label="Số lượng khách">
                    <button type="button" data-open-guest-plus class="flex h-12 items-center justify-center rounded-xl border border-slate-200 bg-white text-xl font-medium text-slate-700 transition hover:bg-slate-50" aria-label="Tăng số khách">+</button>
                </div>
                <div data-open-presets class="mt-2 grid grid-cols-5 gap-1.5">
                    @foreach ([1, 2, 4, 6, 8] as $guestCount)
                        <button type="button" data-open-guest-preset="{{ $guestCount }}" class="rounded-lg border border-slate-200 bg-white px-1 py-2 text-xs font-semibold text-slate-700 transition hover:border-emerald-400 hover:bg-emerald-50">{{ $guestCount }} khách</button>
                    @endforeach
                </div>
                <p data-open-overcapacity class="mt-2 hidden rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium leading-5 text-amber-800" role="alert"></p>
            </div>

            {{-- Người mở phiên luôn là tài khoản đang đăng nhập, chỉ hiển thị để nhân viên biết. --}}
            <div>
                <span class="block text-sm font-medium text-slate-700">Nhân viên phục vụ</span>
                <div class="mt-1.5 flex items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-800" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) auth()->user()?->full_name) ?: '?', 0, 1)) }}</span>
                    <div class="min-w-0">
                        <p data-open-employee-name class="truncate text-sm font-semibold text-slate-900">{{ auth()->user()?->full_name ?? '—' }}</p>
                        <p class="text-xs text-slate-500">Tài khoản đang đăng nhập</p>
                    </div>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700" for="open-session-note">Ghi chú nhanh (tùy chọn)</label>
                <textarea id="open-session-note" name="note" rows="2" maxlength="255" placeholder="VD: Ghế trẻ em, ngồi gần điều hòa…" class="mt-1.5 block w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10"></textarea>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach (['Ghế trẻ em', 'Sinh nhật', 'Khách quen'] as $note)
                        <button type="button" data-open-note-chip="{{ $note }}" class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:border-emerald-300 hover:bg-emerald-50">+ {{ $note }}</button>
                    @endforeach
                </div>
            </div>

            <p data-open-error class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm text-rose-700" role="alert"></p>

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Để sau</button>
                <button type="submit" data-open-submit class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800 disabled:cursor-wait disabled:opacity-60">Xác nhận mở bàn</button>
            </div>
        </form>
    </div>
</div>
