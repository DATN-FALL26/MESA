@php
    $money = static fn ($amount): string => number_format((int) $amount, 0, ',', '.').'đ';
    $isPaid = $summary['total'] > 0 && $summary['remaining'] === 0;
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu khách mang về #{{ $number }} | MESA</title>
    {{-- Phiếu đưa khách giữ khi chờ món: khổ 80mm như máy in hóa đơn, số gọi in thật to để đối chiếu khi giao món. --}}
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; }
        .page { display: flex; flex-direction: column; align-items: center; gap: 12px; padding: 24px 12px; }
        .slip { width: 80mm; max-width: 100%; background: #fff; padding: 14px 14px 12px; box-shadow: 0 1px 3px rgb(0 0 0 / .12); }
        .center { text-align: center; }
        .brand { margin: 0; font-size: 15px; font-weight: 700; letter-spacing: .18em; }
        .branch { margin: 2px 0 0; font-size: 11px; color: #475569; }
        .label { margin: 12px 0 0; font-size: 12px; font-weight: 700; letter-spacing: .12em; }
        .number { margin: 0; font-size: 64px; font-weight: 800; line-height: 1; letter-spacing: .02em; }
        .customer { margin: 6px 0 0; font-size: 15px; font-weight: 600; }
        .muted { color: #475569; font-size: 11px; }
        hr { border: 0; border-top: 1px dashed #64748b; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        td { padding: 3px 0; vertical-align: top; }
        td.qty { width: 28px; font-weight: 700; }
        td.price { text-align: right; white-space: nowrap; padding-left: 6px; }
        .total { display: flex; justify-content: space-between; font-size: 15px; font-weight: 700; }
        .status { margin-top: 8px; padding: 6px; border: 2px solid #0f172a; text-align: center; font-size: 14px; font-weight: 800; letter-spacing: .08em; }
        .status.unpaid { border-style: dashed; }
        .note { margin: 8px 0 0; font-size: 12px; }
        .hint { margin: 10px 0 0; font-size: 12px; text-align: center; font-style: italic; }
        .actions { width: 80mm; max-width: 100%; display: flex; flex-wrap: wrap; gap: 8px; }
        .actions a, .actions button { flex: 1 1 auto; min-height: 42px; padding: 0 12px; border-radius: 10px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
        .actions .primary { background: #ea580c; border-color: #ea580c; color: #fff; }
        .flash { width: 80mm; max-width: 100%; padding: 10px 12px; border-radius: 10px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 13px; font-weight: 600; }
        @media print {
            @page { size: 80mm auto; margin: 0; }
            body { background: #fff; }
            .page { padding: 0; }
            .slip { box-shadow: none; }
            .actions, .flash { display: none; }
        }
    </style>
</head>
<body>
<div class="page">
    @if (session('success'))
        <div class="flash">{{ session('success') }}</div>
    @endif

    <div class="slip" data-takeaway-slip>
        <div class="center">
            <p class="brand">MESA</p>
            @if ($order->branch?->name)
                <p class="branch">{{ $order->branch->name }}</p>
            @endif
            <p class="label">PHIẾU MANG VỀ · SỐ GỌI</p>
            <p class="number" data-slip-number>#{{ $number }}</p>
            @if ($order->customer_name || $maskedPhone)
                <p class="customer">{{ collect([$order->customer_name, $maskedPhone])->filter()->join(' · ') }}</p>
            @endif
            <p class="muted">{{ $order->order_no }} · {{ $order->created_at?->format('d/m/Y H:i') }}</p>
        </div>

        <hr>
        @if ($items->isEmpty())
            <p class="muted center">Đơn chưa có món đã gửi bếp.</p>
        @else
            <table>
                @foreach ($items as $item)
                    <tr>
                        <td class="qty">{{ (int) $item->payable_quantity }}x</td>
                        <td>
                            {{ $item->item_name_snapshot }}@if ($item->variant_name_snapshot) ({{ $item->variant_name_snapshot }})@endif
                            @if ($item->note)<br><span class="muted">{{ $item->note }}</span>@endif
                        </td>
                        <td class="price">{{ $money($item->payable_total) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
        <hr>

        <div class="total"><span>Tổng cộng</span><span>{{ $money($summary['total']) }}</span></div>
        <div class="status {{ $isPaid ? '' : 'unpaid' }}" data-slip-status>
            {{ $isPaid ? 'ĐÃ THANH TOÁN' : 'CHƯA THANH TOÁN · CÒN '.$money($summary['remaining']) }}
        </div>
        @if ($order->note)
            <p class="note"><strong>Ghi chú:</strong> {{ $order->note }}</p>
        @endif
        <p class="hint">Vui lòng giữ phiếu. Nhân viên sẽ gọi số <strong>#{{ $number }}</strong> khi món xong.</p>
    </div>

    <div class="actions">
        <button type="button" class="primary" onclick="window.print()">In phiếu</button>
        <a href="{{ route('orders.takeaway.show', $order->id) }}">Về đơn mang về</a>
        <a href="{{ route('tables.index') }}">Danh sách bàn</a>
    </div>
</div>

@if ($autoPrint)
    {{-- Vừa thu đủ tiền: tự bật hộp in để thu ngân chỉ cần bấm "In". --}}
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
@endif
</body>
</html>
